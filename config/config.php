<?php
// =============================================================
//  BANCO-SOLANA — Configurações Centrais
//  ⚠️  Não commitar este arquivo no Git! (está no .gitignore)
// =============================================================

// ---- Banco de Dados ----
define('DB_HOST', 'localhost');
define('DB_NAME', 'banco_solana');
define('DB_USER', 'root');
define('DB_PASS', '0073007');
define('DB_CHARSET', 'utf8mb4');

// ---- API Key (mesma lógica da consulta.php existente) ----
// Frase secreta da API interna
define('API_SECRET_PHRASE', 'banana');
// Gera a chave: SHA256 binário → primeiros 8 bytes → hex
$_apiHash = hash('sha256', API_SECRET_PHRASE, true);
$_apiHash8 = substr($_apiHash, 0, 8);
define('API_KEY', bin2hex($_apiHash8));

// ---- Docker / Solana ----
// Imagem Docker com Solana CLI
define('DOCKER_IMAGE', 'heysolana');
// Volume da carteira principal (admin/banco)
define('DOCKER_WALLET_VOL', '/home/astral/astralcoin:/solana-token');
// Volume de configuração Solana
define('DOCKER_CONFIG_VOL', '/home/astral/astralcoin/solana-data:/root/.config/solana');
// Pasta local onde ficam as carteiras dos usuários
define('WALLETS_DIR', '/home/astral/astralcoin/wallets/banco-solana');
// Caminho dentro do container
define('WALLETS_CONTAINER', '/solana-token/wallets/banco-solana');

// Comando base Docker
define('DOCKER_BASE', 'sudo -u www-data docker run --rm'
    . ' -v ' . DOCKER_WALLET_VOL
    . ' -v ' . DOCKER_CONFIG_VOL
    . ' -v ' . WALLETS_DIR . ':' . WALLETS_CONTAINER
    . ' ' . DOCKER_IMAGE
);

// ---- Configurações do Banco (financeiro) ----
define('JUROS_PADRAO', 2.00);      // % ao mês
define('EMPRESTIMO_MAX', 10.0);    // SOL devnet máximo por empréstimo
define('EMPRESTIMO_MIN', 0.1);     // SOL devnet mínimo

// ---- Sessão ----
define('SESSION_NAME', 'banco_solana_sess');

// ---- Admin ----
define('ADMIN_USER', 'admin');     // username do admin padrão

// ---- Funções Utilitárias ----

/**
 * Conecta ao banco de dados via PDO
 */
function getDB(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        try {
            $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;
            $pdo = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
        } catch (PDOException $e) {
            http_response_code(500);
            die(json_encode(['status' => 'error', 'message' => 'Falha na conexão com o banco de dados.']));
        }
    }
    return $pdo;
}

/**
 * Verifica se o usuário está logado, redireciona se não
 */
function requireLogin(string $redirect = '../public/index.php'): array {
    if (session_status() === PHP_SESSION_NONE) {
        session_name(SESSION_NAME);
        session_start();
    }
    if (!isset($_SESSION['user_id'])) {
        header('Location: ' . $redirect);
        exit;
    }
    return $_SESSION;
}

/**
 * Verifica se é admin
 */
function requireAdmin(): void {
    $session = requireLogin('../public/index.php');
    if (empty($session['is_admin'])) {
        header('Location: ../public/dashboard.php');
        exit;
    }
}

/**
 * Executa comando Solana via Docker e retorna saída
 */
function solanaExec(string $cmd): array {
    $fullCmd = DOCKER_BASE . ' ' . escapeshellcmd($cmd) . ' 2>&1';
    exec($fullCmd, $output, $code);
    return ['output' => implode("\n", $output), 'code' => $code];
}

/**
 * Gera carteira Solana para novo usuário
 * Retorna ['address'=>..., 'privkey'=>..., 'seedphrase'=>...]
 */
function gerarCarteiraSolana(string $username): array|false {
    // Cria pasta de wallets se não existir
    if (!is_dir(WALLETS_DIR)) {
        mkdir(WALLETS_DIR, 0750, true);
    }

    $safeUsername = preg_replace('/[^a-zA-Z0-9_-]/', '_', $username);
    $walletFile = WALLETS_CONTAINER . '/' . $safeUsername . '_wallet.json';
    $walletLocal = WALLETS_DIR . '/' . $safeUsername . '_wallet.json';

    // Cria carteira
    $createCmd = DOCKER_BASE . ' solana-keygen new --no-passphrase --outfile ' . $walletFile . ' --force 2>&1';
    exec($createCmd, $createOut, $createCode);
    $createStr = implode("\n", $createOut);

    if ($createCode !== 0) {
        error_log("Erro ao criar carteira para $username: $createStr");
        return false;
    }

    // Extrai endereço público (pubkey)
    $address = null;
    foreach ($createOut as $line) {
        if (strpos($line, 'pubkey:') !== false) {
            $address = trim(explode(':', $line, 2)[1]);
            break;
        }
    }

    // Extrai seed phrase (12 palavras após "Save this seed phrase")
    $seedPhrase = null;
    $seedIdx = array_search('Save this seed phrase and your BIP39 passphrase to recover your new keypair:', $createOut);
    if ($seedIdx === false) {
        // Tenta variação do texto
        foreach ($createOut as $i => $line) {
            if (strpos($line, 'seed phrase') !== false) {
                $seedIdx = $i;
                break;
            }
        }
    }
    if ($seedIdx !== false) {
        // A frase vem nas próximas linhas (1-2 linhas)
        $words = [];
        for ($i = $seedIdx + 1; $i <= $seedIdx + 3 && isset($createOut[$i]); $i++) {
            $line = trim($createOut[$i]);
            if (!empty($line) && !str_starts_with($line, '=')) {
                $words[] = $line;
            }
        }
        $seedPhrase = implode(' ', $words);
    }

    // Lê arquivo JSON da carteira para extrair chave privada
    $readCmd = DOCKER_BASE . ' cat ' . $walletFile . ' 2>&1';
    exec($readCmd, $jsonOut, $jsonCode);
    $privateKeyHex = null;
    if ($jsonCode === 0) {
        $keyArray = json_decode(implode('', $jsonOut), true);
        if (is_array($keyArray)) {
            $privateKeyHex = implode('', array_map(fn($b) => str_pad(dechex($b), 2, '0', STR_PAD_LEFT), $keyArray));
        }
    }

    if (!$address) {
        error_log("Não foi possível extrair endereço da carteira para $username. Saída: $createStr");
        // Tenta via `solana-keygen pubkey`
        $pubkeyCmd = DOCKER_BASE . ' solana-keygen pubkey ' . $walletFile . ' 2>&1';
        exec($pubkeyCmd, $pubOut, $pubCode);
        if ($pubCode === 0 && !empty($pubOut[0])) {
            $address = trim($pubOut[0]);
        }
    }

    return [
        'address'    => $address ?? 'ERRO_ENDERECO',
        'privkey'    => $privateKeyHex ?? 'ERRO_PRIVKEY',
        'seedphrase' => $seedPhrase ?? 'ERRO_SEEDPHRASE',
    ];
}
?>
