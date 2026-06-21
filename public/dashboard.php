<?php
// =============================================================
//  BANCO-SOLANA — public/dashboard.php
//  Painel principal do usuário
// =============================================================
session_name('banco_solana_sess');
session_start();
require_once '../config/config.php';
requireLogin();

if (!empty($_SESSION['is_admin'])) {
    header('Location: ../admin/index.php');
    exit;
}

$db         = getDB();
$userId     = $_SESSION['user_id'];
$username   = $_SESSION['username'];

// Dados do usuário
$stmt = $db->prepare("SELECT * FROM usuarios WHERE id = ?");
$stmt->execute([$userId]);
$user = $stmt->fetch();

// Empréstimos ativos
$stmtLoans = $db->prepare("
    SELECT * FROM emprestimos
    WHERE usuario_id = ? AND status = 'ativo'
    ORDER BY data_vencimento ASC
    LIMIT 5
");
$stmtLoans->execute([$userId]);
$loansAtivos = $stmtLoans->fetchAll();

// Total de dívida
$stmtDivida = $db->prepare("
    SELECT COALESCE(SUM(valor_total - valor_pago), 0) as divida
    FROM emprestimos WHERE usuario_id = ? AND status = 'ativo'
");
$stmtDivida->execute([$userId]);
$totalDivida = (float)$stmtDivida->fetchColumn();

// Últimas transações
$stmtTx = $db->prepare("
    SELECT * FROM transacoes WHERE usuario_id = ?
    ORDER BY criado_em DESC LIMIT 8
");
$stmtTx->execute([$userId]);
$transacoes = $stmtTx->fetchAll();

// Conta empréstimos totais do usuário
$stmtTotal = $db->prepare("SELECT COUNT(*) FROM emprestimos WHERE usuario_id = ?");
$stmtTotal->execute([$userId]);
$totalEmprestimos = (int)$stmtTotal->fetchColumn();

// Saldo SOL devnet (consulta Docker)
$saldoSOL = '—';
if (!empty($user['solana_address'])) {
    $result = solanaExec('solana balance ' . escapeshellarg($user['solana_address']));
    if ($result['code'] === 0) {
        $saldoSOL = trim($result['output']);
    }
}

$novoCadastro = isset($_GET['novo']) && $_GET['novo'] === '1';

$pageTitle = 'Dashboard';
$navActive = 'dashboard';
require_once 'layout.php';
?>

<?php if ($novoCadastro): ?>
<div class="alert alert-success" style="animation: fadeUp 0.5s ease;">
    <span>🎉</span>
    <div>
        <strong>Bem-vindo ao Banco Solana, <?php echo htmlspecialchars($username); ?>!</strong><br>
        Sua conta e carteira Solana foram criadas. Vá em <a href="carteira.php">Minha Carteira</a> para ver sua frase secreta.
    </div>
</div>
<?php endif; ?>

<!-- Stats -->
<div class="stat-grid">
    <div class="stat-card purple">
        <div class="stat-icon">💳</div>
        <div class="stat-label">Sua Carteira Solana</div>
        <div class="stat-value"><?php echo htmlspecialchars($saldoSOL); ?></div>
        <div class="stat-sub">Saldo real na Devnet</div>
    </div>

    <div class="stat-card green">
        <div class="stat-icon">🏦</div>
        <div class="stat-label">Saldo no Banco</div>
        <div class="stat-value"><?php echo number_format($user['saldo_banco'], 4); ?></div>
        <div class="stat-sub">SOL (crédito interno)</div>
    </div>

    <div class="stat-card warning">
        <div class="stat-icon">💸</div>
        <div class="stat-label">Dívida Total</div>
        <div class="stat-value"><?php echo number_format($totalDivida, 4); ?></div>
        <div class="stat-sub">SOL a pagar</div>
    </div>

    <div class="stat-card blue">
        <div class="stat-icon">📋</div>
        <div class="stat-label">Empréstimos</div>
        <div class="stat-value"><?php echo $totalEmprestimos; ?></div>
        <div class="stat-sub"><?php echo count($loansAtivos); ?> ativo(s)</div>
    </div>
</div>

<!-- Carteira + Empréstimos Ativos -->
<div class="grid-2 mb-3">

    <!-- Carteira -->
    <div class="card">
        <div class="card-header">
            <span class="card-title">💳 Minha Carteira</span>
            <a href="carteira.php" class="btn btn-outline btn-sm">Ver detalhes</a>
        </div>
        <?php if (!empty($user['solana_address'])): ?>
        <div class="mb-2">
            <div class="form-label">Endereço Público</div>
            <div class="address-chip">
                <span id="sol-addr" class="format-address"><?php echo htmlspecialchars($user['solana_address']); ?></span>
                <button class="copy-btn" data-copy="sol-addr" data-copy-text="<?php echo htmlspecialchars($user['solana_address']); ?>">📋</button>
            </div>
        </div>
        <div style="display:flex; gap:8px; flex-wrap:wrap; margin-top:12px;">
            <a href="https://explorer.solana.com/address/<?php echo urlencode($user['solana_address']); ?>?cluster=devnet"
               target="_blank" class="btn btn-outline btn-sm">🔍 Explorer</a>
            <a href="https://faucet.solana.com/" target="_blank" class="btn btn-success btn-sm">🚰 Faucet</a>
        </div>
        <?php else: ?>
        <p class="text-muted">Carteira não gerada ainda. <a href="carteira.php">Clique aqui</a>.</p>
        <?php endif; ?>
    </div>

    <!-- Empréstimos Ativos -->
    <div class="card">
        <div class="card-header">
            <span class="card-title">💰 Empréstimos Ativos</span>
            <a href="emprestimo.php" class="btn btn-primary btn-sm">+ Novo</a>
        </div>
        <?php if (empty($loansAtivos)): ?>
            <p class="text-muted">Nenhum empréstimo ativo. Clique em <strong>+ Novo</strong> para solicitar.</p>
        <?php else: ?>
            <?php foreach ($loansAtivos as $loan):
                $restante   = $loan['valor_total'] - $loan['valor_pago'];
                $pctPago    = $loan['valor_total'] > 0 ? ($loan['valor_pago'] / $loan['valor_total'] * 100) : 0;
                $vencimento = new DateTime($loan['data_vencimento']);
                $hoje       = new DateTime();
                $diff       = $hoje->diff($vencimento);
                $vencido    = $vencimento < $hoje;
            ?>
            <div style="margin-bottom: 16px; padding-bottom: 16px; border-bottom: 1px solid var(--border);">
                <div style="display:flex; justify-content:space-between; margin-bottom:6px;">
                    <span class="fw-bold"><?php echo number_format($loan['valor_solicitado'], 4); ?> SOL</span>
                    <span class="badge <?php echo $vencido ? 'badge-danger' : 'badge-warning'; ?>">
                        <?php echo $vencido ? '⚠️ Vencido' : '📅 ' . $diff->days . 'd restante'; ?>
                    </span>
                </div>
                <div class="text-sm text-muted mb-1">
                    Total: <?php echo number_format($loan['valor_total'], 4); ?> SOL
                    | Pago: <?php echo number_format($loan['valor_pago'], 4); ?> SOL
                </div>
                <div class="loan-progress">
                    <div class="progress-bar">
                        <div class="progress-fill" style="width:<?php echo $pctPago; ?>%"></div>
                    </div>
                </div>
                <div class="mt-1 text-xs text-muted">
                    Vencimento: <?php echo $vencimento->format('d/m/Y'); ?>
                    | <?php echo number_format($loan['taxa_juros'], 1); ?>% a.m.
                </div>
            </div>
            <?php endforeach; ?>
            <a href="pagar.php" class="btn btn-success btn-sm btn-full">💸 Pagar Agora</a>
        <?php endif; ?>
    </div>
</div>

<!-- Últimas Transações -->
<div class="card">
    <div class="card-header">
        <span class="card-title">📋 Últimas Transações</span>
        <a href="historico.php" class="btn btn-outline btn-sm">Ver todas</a>
    </div>

    <?php if (empty($transacoes)): ?>
        <p class="text-muted">Nenhuma transação ainda.</p>
    <?php else: ?>
    <div class="table-wrapper">
        <table>
            <thead>
                <tr>
                    <th>Tipo</th>
                    <th>Valor</th>
                    <th>Descrição</th>
                    <th>Data</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($transacoes as $tx):
                    $tipoInfo = [
                        'emprestimo'    => ['💰', 'badge-info',    'Empréstimo'],
                        'pagamento'     => ['💸', 'badge-success', 'Pagamento'],
                        'deposito'      => ['📥', 'badge-success', 'Depósito'],
                        'saque'         => ['📤', 'badge-warning', 'Saque'],
                        'transferencia' => ['🔄', 'badge-info',    'Transferência'],
                        'juros'         => ['⚠️', 'badge-danger',  'Juros'],
                    ];
                    [$icon, $badge, $label] = $tipoInfo[$tx['tipo']] ?? ['❓', 'badge-muted', $tx['tipo']];
                ?>
                <tr>
                    <td><span class="badge <?php echo $badge; ?>"><?php echo $icon . ' ' . $label; ?></span></td>
                    <td class="fw-bold"><?php echo number_format($tx['valor'], 6); ?> SOL</td>
                    <td class="text-muted text-sm"><?php echo htmlspecialchars($tx['descricao'] ?? '—'); ?></td>
                    <td class="text-muted text-sm"><?php echo (new DateTime($tx['criado_em']))->format('d/m H:i'); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<?php require_once 'layout_end.php'; ?>
