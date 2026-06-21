<?php
// =============================================================
//  BANCO-SOLANA — public/transferir.php
//  Transferência Interna (PIX) e Externa (Solana Blockchain)
// =============================================================
session_name('banco_solana_sess');
session_start();
require_once '../config/config.php';
requireLogin();

$db     = getDB();
$userId = $_SESSION['user_id'];
$username = $_SESSION['username'];
$isAdmin = $_SESSION['is_admin'] ?? 0;

// Busca dados do usuário (saldo interno e endereço)
$stmt = $db->prepare("SELECT saldo_banco, solana_address FROM usuarios WHERE id = ?");
$stmt->execute([$userId]);
$user = $stmt->fetch();
$saldoBanco = (float)$user['saldo_banco'];
$userAddress = $user['solana_address'];

// Saldo SOL Real Devnet
$saldoSOL = 0.0;
if ($userAddress) {
    $result = solanaExec('solana balance ' . escapeshellarg($userAddress) . ' --url devnet');
    if ($result['code'] === 0) {
        $saldoSOL = (float)trim(str_replace('SOL', '', $result['output']));
    }
}

$errors  = [];
$success = '';
$tab = $_POST['tipo_transferencia'] ?? 'interna';

// POST: Realizar Transferência
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $tipo = $_POST['tipo_transferencia'] ?? 'interna';
    $valor = (float)str_replace(',', '.', $_POST['valor'] ?? '0');
    
    if ($valor <= 0) {
        $errors[] = 'Valor inválido. O valor deve ser maior que zero.';
    } else {
        // === TRANSFERÊNCIA EXTERNA (SOLANA) ===
        if ($tipo === 'externa') {
            $destinatarioAddress = trim($_POST['destinatario_address'] ?? '');

            if ($valor > $saldoSOL) {
                $errors[] = sprintf('Saldo da carteira Devnet insuficiente. Você tem %.4f SOL.', $saldoSOL);
            } elseif (empty($destinatarioAddress) || strlen($destinatarioAddress) < 30) {
                $errors[] = 'Endereço da carteira Solana inválido.';
            } elseif ($destinatarioAddress === $userAddress) {
                $errors[] = 'Você não pode transferir para seu próprio endereço.';
            } else {
                // Prepara chamada da CLI
                $safeUsername = preg_replace('/[^a-zA-Z0-9_-]/', '_', $username);
                $walletFile = WALLETS_CONTAINER . '/' . $safeUsername . '_wallet.json';
                
                // solana transfer <DEST> <AMOUNT> --allow-unfunded-recipient --url devnet --keypair <PATH>
                $cmd = sprintf(
                    'solana transfer %s %f --allow-unfunded-recipient --url devnet --keypair %s',
                    escapeshellarg($destinatarioAddress),
                    $valor,
                    escapeshellarg($walletFile)
                );

                $result = solanaExec($cmd);
                
                if ($result['code'] === 0) {
                    // Sucesso!
                    $success = sprintf('✅ Transferência Blockchain de %.4f SOL enviada para %s!', $valor, htmlspecialchars(substr($destinatarioAddress,0,8).'...'));
                    
                    // Registra no banco (log)
                    $db->prepare("INSERT INTO transacoes (usuario_id, tipo, valor, descricao) VALUES (?, 'saque', ?, ?)")
                       ->execute([$userId, $valor, "Saque Devnet para " . $destinatarioAddress]);
                    
                    // Atualiza saldo local
                    $saldoSOL -= $valor;
                } else {
                    $errors[] = 'Erro na transação da Blockchain. Verifique o endereço ou o valor da taxa (fee). Detalhes: ' . htmlspecialchars(substr($result['output'], 0, 150));
                }
            }
        }
    }
}

$pageTitle = 'Transferências';
$navActive = 'transferir';
require_once 'layout.php';
?>

<?php if ($success): ?>
<div class="alert alert-success" style="animation: fadeUp 0.4s ease;">
    <span>✅</span> <?php echo htmlspecialchars($success); ?>
</div>
<?php endif; ?>

<?php if (!empty($errors)): ?>
<div class="alert alert-danger">
    <span>❌</span>
    <div><?php echo implode('<br>', array_map('htmlspecialchars', $errors)); ?></div>
</div>
<?php endif; ?>

<!-- Apenas uma aba agora -->
<div class="auth-tabs" style="margin-bottom: 20px;">
    <div class="auth-tab active">
        ⛓️ Transferência Solana (Devnet)
    </div>
</div>

<div class="grid-2">
    <!-- Formulários -->
    <div class="card">

        <!-- FORM: EXTERNA SOLANA -->
        <form method="POST" id="form-externa" class="loading-form" style="display:block;" onsubmit="return confirm('ATENÇÃO: Transferências na blockchain não podem ser revertidas.\nConfirma o envio?')">
            <input type="hidden" name="tipo_transferencia" value="externa">
            <div class="card-header">
                <span class="card-title">⛓️ Transferência Blockchain</span>
                <span class="badge badge-success">Devnet</span>
            </div>

            <div class="form-group">
                <label class="form-label" for="destinatario_address">Endereço da Carteira Solana</label>
                <input type="text" name="destinatario_address" id="destinatario_address" class="form-control" placeholder="Endereço público do recebedor (ex: 8V...xyz)">
                <p class="form-hint text-warning">Certifique-se de que é um endereço Solana válido.</p>
            </div>

            <div class="form-group">
                <label class="form-label">Valor (SOL)</label>
                <input type="number" name="valor" class="form-control" min="0.000001" max="<?php echo $saldoSOL; ?>" step="0.000001" placeholder="Ex: 0.100000">
                <p class="form-hint">Máximo: ~<?php echo number_format($saldoSOL, 4); ?> SOL (desconte uma pequena taxa da rede).</p>
            </div>

            <button type="submit" class="btn btn-success btn-full btn-lg" <?php echo $saldoSOL <= 0 ? 'disabled' : ''; ?>>
                🚀 Enviar para Blockchain
            </button>
            <?php if ($saldoSOL <= 0): ?>
                <p class="text-muted text-xs text-center mt-1">Você não tem saldo Devnet na sua carteira.</p>
            <?php endif; ?>
        </form>
    </div>

    <!-- Informações de Saldos -->
    <div>
        <div class="card mb-3">
            <div class="card-header"><span class="card-title">📊 Saldos Disponíveis</span></div>
            
            <?php if (!$isAdmin): ?>
            <div style="padding-bottom: 16px; border-bottom: 1px solid var(--border);">
                <div class="form-label">🏦 Seu Saldo Interno</div>
                <div style="font-size: 2rem; font-weight: 800; color: var(--sol-purple);">
                    <?php echo number_format($saldoBanco, 4); ?> <span style="font-size: 1rem;">SOL</span>
                </div>
                <p class="text-xs text-muted mt-1">Seu crédito para fazer PIX interno e pagar empréstimos.</p>
            </div>
            
            <div style="padding-top: 16px;">
                <div class="form-label">⛓️ Sua Carteira (Devnet)</div>
                <div style="font-size: 2rem; font-weight: 800; color: var(--sol-green);">
                    <?php echo number_format($saldoSOL, 4); ?> <span style="font-size: 1rem;">SOL</span>
                </div>
                <p class="text-xs text-muted mt-1">Seu saldo real na rede Solana de testes.</p>
            </div>
            <?php endif; ?>

            <?php if ($isAdmin): ?>
            <div>
                <div class="form-label">⛓️ Saldo Blockchain (Devnet)</div>
                <div style="font-size: 2rem; font-weight: 800; color: var(--sol-green);">
                    <?php echo number_format($saldoSOL, 4); ?> <span style="font-size: 1rem;">SOL</span>
                </div>
                <p class="text-xs text-muted mt-1">Carteira master do banco na rede Solana de testes.</p>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
// Tab script removed since there's only one form now
</script>

<?php require_once 'layout_end.php'; ?>
