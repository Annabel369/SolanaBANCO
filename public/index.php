<?php
// =============================================================
//  BANCO-SOLANA — public/index.php
//  Página de Login + Cadastro (autenticação por usuário+senha)
// =============================================================
session_name('banco_solana_sess');
session_start();

require_once '../config/config.php';

// Se já logado, vai para dashboard
if (!empty($_SESSION['user_id'])) {
    header('Location: dashboard.php');
    exit;
}

$errors  = [];
$success = '';
$tab     = 'login';

// ---- IP BAN e Brute Force ----
$ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';

function checkIPBan(PDO $db, string $ip): bool {
    $s = $db->prepare("SELECT id FROM ban_ip WHERE ip = ?");
    $s->execute([$ip]);
    return (bool)$s->fetchColumn();
}

function incrementAttempts(PDO $db, string $ip): int {
    $db->prepare("INSERT INTO tentativas_acesso (ip, tentativas) VALUES (?, 1)
                  ON DUPLICATE KEY UPDATE tentativas = tentativas + 1")
       ->execute([$ip]);
    return (int)$db->prepare("SELECT tentativas FROM tentativas_acesso WHERE ip = ?")->execute([$ip]) ?: 0;
}

// ---- POST: Login ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $db = getDB();

    if (checkIPBan($db, $ip)) {
        $errors[] = 'Seu IP está temporariamente bloqueado por tentativas excessivas.';
    } else {

        // === CADASTRO ===
        if ($_POST['action'] === 'cadastro') {
            $tab      = 'cadastro';
            $username = trim($_POST['username'] ?? '');
            $email    = trim($_POST['email'] ?? '');
            $senha    = $_POST['senha'] ?? '';
            $confirma = $_POST['confirma_senha'] ?? '';

            // Validações
            if (strlen($username) < 3 || strlen($username) > 30) {
                $errors[] = 'Username deve ter entre 3 e 30 caracteres.';
            }
            if (!preg_match('/^[a-zA-Z0-9_-]+$/', $username)) {
                $errors[] = 'Username só pode conter letras, números, _ e -.';
            }
            if ($senha !== $confirma) {
                $errors[] = 'As senhas não coincidem.';
            }
            if (strlen($senha) < 6) {
                $errors[] = 'A senha deve ter pelo menos 6 caracteres.';
            }

            // Verifica se username já existe
            if (empty($errors)) {
                $stmt = $db->prepare("SELECT id FROM usuarios WHERE username = ?");
                $stmt->execute([$username]);
                if ($stmt->fetchColumn()) {
                    $errors[] = 'Esse username já está em uso.';
                }
            }

            if (empty($errors)) {
                // Gera carteira Solana
                $carteira = gerarCarteiraSolana($username);

                $senhaHash = password_hash($senha, PASSWORD_BCRYPT, ['cost' => 12]);
                $address   = $carteira ? $carteira['address']    : null;
                $privkey   = $carteira ? $carteira['privkey']    : null;
                $seed      = $carteira ? $carteira['seedphrase'] : null;

                $stmt = $db->prepare("
                    INSERT INTO usuarios (username, email, senha_hash, solana_address, solana_privkey, solana_seedphrase)
                    VALUES (?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([$username, $email ?: null, $senhaHash, $address, $privkey, $seed]);

                $userId = $db->lastInsertId();

                // Log de registro
                $db->prepare("INSERT INTO transacoes (usuario_id, tipo, valor, descricao) VALUES (?, 'deposito', 0, 'Conta criada')")
                   ->execute([$userId]);

                // Login automático após cadastro
                $_SESSION['user_id']   = $userId;
                $_SESSION['username']  = $username;
                $_SESSION['is_admin']  = 0;

                header('Location: dashboard.php?novo=1');
                exit;
            }

        // === LOGIN ===
        } elseif ($_POST['action'] === 'login') {
            $username = trim($_POST['username'] ?? '');
            $senha    = $_POST['senha'] ?? '';

            if (empty($username) || empty($senha)) {
                $errors[] = 'Preencha usuário e senha.';
            } else {
                $stmt = $db->prepare("SELECT id, senha_hash, is_admin, ativo FROM usuarios WHERE username = ?");
                $stmt->execute([$username]);
                $user = $stmt->fetch();

                if ($user && $user['ativo'] && password_verify($senha, $user['senha_hash'])) {
                    // Sucesso
                    $db->prepare("DELETE FROM tentativas_acesso WHERE ip = ?")->execute([$ip]);
                    $db->prepare("UPDATE usuarios SET ultimo_acesso = NOW() WHERE id = ?")->execute([$user['id']]);

                    session_regenerate_id(true);
                    $_SESSION['user_id']  = $user['id'];
                    $_SESSION['username'] = $username;
                    $_SESSION['is_admin'] = $user['is_admin'];

                    header('Location: ' . ($user['is_admin'] ? '../admin/index.php' : 'dashboard.php'));
                    exit;
                } else {
                    // Falha: conta brute force
                    $stmt2 = $db->prepare("INSERT INTO tentativas_acesso (ip, tentativas) VALUES (?, 1)
                                           ON DUPLICATE KEY UPDATE tentativas = tentativas + 1");
                    $stmt2->execute([$ip]);

                    $stmt3 = $db->prepare("SELECT tentativas FROM tentativas_acesso WHERE ip = ?");
                    $stmt3->execute([$ip]);
                    $tentativas = (int)$stmt3->fetchColumn();

                    if ($tentativas >= 5) {
                        $db->prepare("INSERT IGNORE INTO ban_ip (ip, motivo) VALUES (?, 'Tentativas excessivas de login')")
                           ->execute([$ip]);
                        $errors[] = 'Seu IP foi bloqueado por tentativas excessivas. Tente novamente em 24 horas.';
                    } else {
                        $remaining = 5 - $tentativas;
                        $errors[] = "Usuário ou senha incorretos. ($remaining tentativas restantes)";
                    }
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Banco Solana Devnet — Banco educacional na blockchain Solana para aprendizado. Sem valor fiscal real.">
    <title>Banco Solana — Login</title>
    <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>🏦</text></svg>">
    <link rel="stylesheet" href="css/style.css">
</head>
<body>
<div class="auth-page">
    <div class="auth-box">
        <div class="auth-logo">
            <span class="logo-emoji">🏦</span>
            <h1>Banco Solana</h1>
            <p>Plataforma educacional — Solana Devnet</p>
        </div>

        <?php if (!empty($errors)): ?>
            <div class="alert alert-danger">
                <span>❌</span>
                <div><?php echo implode('<br>', array_map('htmlspecialchars', $errors)); ?></div>
            </div>
        <?php endif; ?>

        <div class="auth-tabs">
            <div class="auth-tab <?php echo $tab === 'login'   ? 'active' : ''; ?>" onclick="switchTab('login')">🔑 Entrar</div>
            <div class="auth-tab <?php echo $tab === 'cadastro' ? 'active' : ''; ?>" onclick="switchTab('cadastro')">✨ Criar Conta</div>
        </div>

        <!-- LOGIN -->
        <form class="auth-form <?php echo $tab === 'login' ? 'active' : ''; ?>" id="tab-login" method="POST" action="index.php">
            <input type="hidden" name="action" value="login">
            <div class="form-group">
                <label class="form-label">Usuário</label>
                <input type="text" name="username" class="form-control" id="login-username"
                       placeholder="Seu username" required autocomplete="username"
                       value="<?php echo $tab === 'login' ? htmlspecialchars($_POST['username'] ?? '') : ''; ?>">
            </div>
            <div class="form-group">
                <label class="form-label">Senha</label>
                <input type="password" name="senha" class="form-control" id="login-senha"
                       placeholder="Sua senha" required autocomplete="current-password">
            </div>
            <button type="submit" class="btn btn-primary btn-full btn-lg" id="btn-login">
                🔑 Entrar no Banco
            </button>
        </form>

        <!-- CADASTRO -->
        <form class="auth-form <?php echo $tab === 'cadastro' ? 'active' : ''; ?>" id="tab-cadastro" method="POST" action="index.php">
            <input type="hidden" name="action" value="cadastro">
            <div class="form-group">
                <label class="form-label">Username</label>
                <input type="text" name="username" class="form-control" id="reg-username"
                       placeholder="Escolha um username" required minlength="3" maxlength="30"
                       pattern="[a-zA-Z0-9_-]+"
                       value="<?php echo $tab === 'cadastro' ? htmlspecialchars($_POST['username'] ?? '') : ''; ?>">
                <p class="form-hint">Apenas letras, números, _ e - (3-30 chars)</p>
            </div>
            <div class="form-group">
                <label class="form-label">E-mail <span class="text-muted">(opcional)</span></label>
                <input type="email" name="email" class="form-control" id="reg-email"
                       placeholder="seu@email.com" autocomplete="email">
            </div>
            <div class="form-group">
                <label class="form-label">Senha</label>
                <input type="password" name="senha" class="form-control" id="reg-senha"
                       placeholder="Mínimo 6 caracteres" required minlength="6" autocomplete="new-password">
            </div>
            <div class="form-group">
                <label class="form-label">Confirmar Senha</label>
                <input type="password" name="confirma_senha" class="form-control" id="reg-confirma"
                       placeholder="Repita a senha" required minlength="6" autocomplete="new-password">
            </div>
            <div class="alert alert-info" style="margin-bottom: 16px;">
                <span>🔑</span>
                <span>Ao criar sua conta, uma <strong>carteira Solana Devnet</strong> será gerada automaticamente para você!</span>
            </div>
            <button type="submit" class="btn btn-success btn-full btn-lg" id="btn-cadastro">
                ✨ Criar Conta &amp; Carteira
            </button>
        </form>

        <p style="text-align:center; margin-top: 24px; font-size: 0.75rem;">
            ⚠️ Apenas para aprendizado. Sem valor fiscal real. Use somente na Solana <strong>Devnet</strong>.
        </p>
    </div>
</div>

<script>
function switchTab(tab) {
    document.querySelectorAll('.auth-tab').forEach(t => t.classList.remove('active'));
    document.querySelectorAll('.auth-form').forEach(f => f.classList.remove('active'));
    document.querySelector(`#tab-${tab}`).classList.add('active');
    document.querySelectorAll('.auth-tab')[tab === 'login' ? 0 : 1].classList.add('active');
}

// Validação de senha em tempo real
document.getElementById('reg-confirma')?.addEventListener('input', function() {
    const senha = document.getElementById('reg-senha').value;
    this.setCustomValidity(this.value !== senha ? 'As senhas não coincidem' : '');
});

// Loading no cadastro (gera carteira pode demorar)
document.getElementById('tab-cadastro')?.addEventListener('submit', function() {
    const btn = document.getElementById('btn-cadastro');
    btn.disabled = true;
    btn.innerHTML = '⏳ Gerando carteira Solana... aguarde';
});
</script>
<script src="js/app.js"></script>
</body>
</html>
