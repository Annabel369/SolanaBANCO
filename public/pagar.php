<?php
// =============================================================
//  BANCO-SOLANA — public/pagar.php
//  Pagar empréstimos (total ou parcial)
// =============================================================
session_name('banco_solana_sess');
session_start();
require_once '../config/config.php';
requireLogin();

$db     = getDB();
$userId = $_SESSION['user_id'];

$errors  = [];
$success = '';

// POST: Pagamento
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $empId  = (int)($_POST['emprestimo_id'] ?? 0);
    $tipo   = $_POST['tipo_pagamento'] ?? 'total'; // total | parcial
    $valorParcial = (float)str_replace(',', '.', $_POST['valor_parcial'] ?? '0');

    // Busca empréstimo do usuário
    $stmt = $db->prepare("
        SELECT * FROM emprestimos
        WHERE id = ? AND usuario_id = ? AND status = 'ativo'
    ");
    $stmt->execute([$empId, $userId]);
    $loan = $stmt->fetch();

    if (!$loan) {
        $errors[] = 'Empréstimo não encontrado ou já quitado.';
    } else {
        $restante = $loan['valor_total'] - $loan['valor_pago'];

        // Saldo do usuário
        $stmtSaldo = $db->prepare("SELECT saldo_banco FROM usuarios WHERE id = ?");
        $stmtSaldo->execute([$userId]);
        $saldoAtual = (float)$stmtSaldo->fetchColumn();

        $valorPagar = ($tipo === 'total') ? $restante : min($valorParcial, $restante);

        if ($valorPagar <= 0) {
            $errors[] = 'Valor de pagamento inválido.';
        } elseif ($saldoAtual < $valorPagar) {
            $errors[] = sprintf(
                'Saldo insuficiente. Seu saldo: %.6f SOL | Necessário: %.6f SOL.',
                $saldoAtual, $valorPagar
            );
        } else {
            // Debita saldo
            $db->prepare("UPDATE usuarios SET saldo_banco = saldo_banco - ? WHERE id = ?")
               ->execute([$valorPagar, $userId]);

            // Atualiza empréstimo
            $novoPago = $loan['valor_pago'] + $valorPagar;
            $novoRestante = $restante - $valorPagar;

            if ($novoRestante <= 0.000001) {
                // Quitado!
                $db->prepare("UPDATE emprestimos SET valor_pago = ?, status = 'pago', pago_em = NOW() WHERE id = ?")
                   ->execute([$loan['valor_total'], $empId]);
                $success = "🎉 Empréstimo #{$empId} quitado com sucesso!";
            } else {
                $db->prepare("UPDATE emprestimos SET valor_pago = ? WHERE id = ?")
                   ->execute([$novoPago, $empId]);
                $success = sprintf(
                    '✅ Pagamento de %.6f SOL realizado. Restante: %.6f SOL.',
                    $valorPagar, $novoRestante
                );
            }

            // Registra transação
            $db->prepare("INSERT INTO transacoes (usuario_id, tipo, valor, descricao, referencia) VALUES (?, 'pagamento', ?, ?, ?)")
               ->execute([$userId, $valorPagar, "Pagamento empréstimo #{$empId}", $empId]);
        }
    }
}

// Busca todos empréstimos ativos
$stmtLoans = $db->prepare("
    SELECT * FROM emprestimos
    WHERE usuario_id = ? AND status IN ('ativo','vencido')
    ORDER BY data_vencimento ASC
");
$stmtLoans->execute([$userId]);
$loans = $stmtLoans->fetchAll();

// Atualiza status de vencidos
foreach ($loans as &$loan) {
    if ($loan['status'] === 'ativo' && $loan['data_vencimento'] < date('Y-m-d')) {
        $db->prepare("UPDATE emprestimos SET status = 'vencido' WHERE id = ?")
           ->execute([$loan['id']]);
        $loan['status'] = 'vencido';
    }
}
unset($loan);

// Saldo do usuário
$stmtSaldo = $db->prepare("SELECT saldo_banco FROM usuarios WHERE id = ?");
$stmtSaldo->execute([$userId]);
$saldoBanco = (float)$stmtSaldo->fetchColumn();

$pageTitle = 'Pagar Empréstimo';
$navActive = 'pagar';
require_once 'layout.php';
?>

<?php if ($success): ?>
<div class="alert alert-success"><span>✅</span> <?php echo htmlspecialchars($success); ?></div>
<?php endif; ?>

<?php if (!empty($errors)): ?>
<div class="alert alert-danger">
    <span>❌</span>
    <div><?php echo implode('<br>', array_map('htmlspecialchars', $errors)); ?></div>
</div>
<?php endif; ?>

<!-- Saldo disponível -->
<div class="stat-grid mb-3" style="grid-template-columns: repeat(auto-fit, minmax(200px,1fr));">
    <div class="stat-card green">
        <div class="stat-icon">🏦</div>
        <div class="stat-label">Saldo no Banco</div>
        <div class="stat-value"><?php echo number_format($saldoBanco, 4); ?></div>
        <div class="stat-sub">SOL disponível para pagamento</div>
    </div>
    <div class="stat-card warning">
        <div class="stat-icon">💸</div>
        <div class="stat-label">Total de Dívidas</div>
        <?php $totalDividas = array_sum(array_map(fn($l) => $l['valor_total'] - $l['valor_pago'], $loans)); ?>
        <div class="stat-value"><?php echo number_format($totalDividas, 4); ?></div>
        <div class="stat-sub">SOL a pagar</div>
    </div>
    <div class="stat-card blue">
        <div class="stat-icon">📋</div>
        <div class="stat-label">Empréstimos Ativos</div>
        <div class="stat-value"><?php echo count($loans); ?></div>
        <div class="stat-sub">pendentes de pagamento</div>
    </div>
</div>

<?php if (empty($loans)): ?>
<div class="card" style="text-align:center; padding: 48px;">
    <div style="font-size: 3rem; margin-bottom: 16px;">🎉</div>
    <h2>Você não tem empréstimos ativos!</h2>
    <p class="text-muted mt-1">Quer solicitar um novo empréstimo?</p>
    <a href="emprestimo.php" class="btn btn-primary mt-3">💰 Solicitar Empréstimo</a>
</div>
<?php else: ?>

<?php foreach ($loans as $loan):
    $restante = $loan['valor_total'] - $loan['valor_pago'];
    $pctPago  = $loan['valor_total'] > 0 ? ($loan['valor_pago'] / $loan['valor_total'] * 100) : 0;
    $venc     = new DateTime($loan['data_vencimento']);
    $hoje     = new DateTime();
    $vencido  = $venc < $hoje;
    $diff     = $hoje->diff($venc);
?>
<div class="card mb-2">
    <div class="card-header">
        <div>
            <span class="card-title">Empréstimo #<?php echo $loan['id']; ?></span>
            <span class="badge <?php echo $vencido ? 'badge-danger' : 'badge-warning'; ?>" style="margin-left:8px;">
                <?php echo $vencido ? '⚠️ Vencido' : ($diff->days . 'd restantes'); ?>
            </span>
        </div>
        <span class="badge <?php echo $loan['status'] === 'vencido' ? 'badge-danger' : 'badge-info'; ?>">
            <?php echo strtoupper($loan['status']); ?>
        </span>
    </div>

    <div class="grid-2 mb-2">
        <div>
            <div class="form-label">Valor Solicitado</div>
            <div class="fw-bold"><?php echo number_format($loan['valor_solicitado'], 6); ?> SOL</div>
        </div>
        <div>
            <div class="form-label">Taxa de Juros</div>
            <div class="fw-bold"><?php echo number_format($loan['taxa_juros'], 2); ?>% a.m.</div>
        </div>
        <div>
            <div class="form-label">Valor Total</div>
            <div class="fw-bold text-warning"><?php echo number_format($loan['valor_total'], 6); ?> SOL</div>
        </div>
        <div>
            <div class="form-label">Já Pago</div>
            <div class="fw-bold text-success"><?php echo number_format($loan['valor_pago'], 6); ?> SOL</div>
        </div>
        <div>
            <div class="form-label">Restante a Pagar</div>
            <div class="fw-bold text-danger" style="font-size:1.2rem;"><?php echo number_format($restante, 6); ?> SOL</div>
        </div>
        <div>
            <div class="form-label">Vencimento</div>
            <div class="fw-bold <?php echo $vencido ? 'text-danger' : ''; ?>">
                <?php echo $venc->format('d/m/Y'); ?>
            </div>
        </div>
    </div>

    <!-- Barra de progresso -->
    <div class="mb-2">
        <div style="display:flex; justify-content:space-between; margin-bottom:4px;">
            <span class="text-xs text-muted">Progresso</span>
            <span class="text-xs text-muted"><?php echo number_format($pctPago, 1); ?>% pago</span>
        </div>
        <div class="progress-bar">
            <div class="progress-fill" style="width:<?php echo min($pctPago,100); ?>%"></div>
        </div>
    </div>

    <?php if ($loan['observacao']): ?>
    <p class="text-xs text-muted mb-2">📝 <?php echo htmlspecialchars($loan['observacao']); ?></p>
    <?php endif; ?>

    <!-- Ações de Pagamento -->
    <div style="display:flex; gap:10px; flex-wrap:wrap; align-items:flex-end;">
        <!-- Pagar Total -->
        <form method="POST" onsubmit="return confirmarPagamento(this, '<?php echo $restante; ?>')">
            <input type="hidden" name="emprestimo_id" value="<?php echo $loan['id']; ?>">
            <input type="hidden" name="tipo_pagamento" value="total">
            <button type="submit" class="btn btn-success"
                    <?php echo $saldoBanco < $restante ? 'disabled title="Saldo insuficiente"' : ''; ?>>
                ✅ Quitar Total (<?php echo number_format($restante, 4); ?> SOL)
            </button>
        </form>

        <!-- Pagar Parcial -->
        <form method="POST" style="display:flex; gap:8px; align-items:flex-end;">
            <input type="hidden" name="emprestimo_id" value="<?php echo $loan['id']; ?>">
            <input type="hidden" name="tipo_pagamento" value="parcial">
            <div>
                <label class="form-label" style="display:block; margin-bottom:4px;">Valor Parcial (SOL)</label>
                <input type="number" name="valor_parcial" class="form-control"
                       min="0.000001" max="<?php echo $restante; ?>" step="0.0001"
                       placeholder="0.0000" style="width:140px;">
            </div>
            <button type="submit" class="btn btn-outline"
                    <?php echo $saldoBanco <= 0 ? 'disabled' : ''; ?>>
                💸 Pagar Parcial
            </button>
        </form>
    </div>
</div>
<?php endforeach; ?>

<?php endif; ?>

<?php require_once 'layout_end.php'; ?>
