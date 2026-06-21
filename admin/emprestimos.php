<?php
// =============================================================
//  BANCO-SOLANA — admin/emprestimos.php
//  Ver e gerenciar todos os empréstimos
// =============================================================
session_name('banco_solana_sess');
session_start();
require_once '../config/config.php';
requireAdmin();

$db  = getDB();
$msg = '';
$msgType = 'success';

// Ação: marcar como vencido / cancelar
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $eid    = (int)($_POST['eid'] ?? 0);

    if ($action === 'marcar_vencido' && $eid) {
        $db->prepare("UPDATE emprestimos SET status = 'vencido' WHERE id = ?")->execute([$eid]);
        $msg = "Empréstimo #{$eid} marcado como vencido.";
        $msgType = 'warning';
    }
    if ($action === 'marcar_pago' && $eid) {
        $db->prepare("UPDATE emprestimos SET status = 'pago', valor_pago = valor_total, pago_em = NOW() WHERE id = ?")->execute([$eid]);
        $msg = "Empréstimo #{$eid} marcado como pago.";
    }
}

// Filtro
$filtroStatus = $_GET['status'] ?? '';
$where  = '';
$params = [];
if ($filtroStatus && in_array($filtroStatus, ['ativo','pago','vencido'])) {
    $where   = 'WHERE e.status = ?';
    $params[] = $filtroStatus;
}

$stmtE = $db->prepare("
    SELECT e.*, u.username, u.solana_address
    FROM emprestimos e
    JOIN usuarios u ON u.id = e.usuario_id
    $where
    ORDER BY e.criado_em DESC
");
$stmtE->execute($params);
$emprestimos = $stmtE->fetchAll();

// Resumo
$stats = $db->query("
    SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN status='ativo'   THEN 1 ELSE 0 END) as ativos,
        SUM(CASE WHEN status='pago'    THEN 1 ELSE 0 END) as pagos,
        SUM(CASE WHEN status='vencido' THEN 1 ELSE 0 END) as vencidos,
        SUM(CASE WHEN status='ativo' THEN valor_total-valor_pago ELSE 0 END) as divida_ativa,
        SUM(valor_pago) as total_pago
    FROM emprestimos
")->fetch();

$username_admin = $_SESSION['username'];
$avatarLetter = strtoupper(substr($username_admin, 0, 1));
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Empréstimos — Admin Banco Solana</title>
    <link rel="stylesheet" href="../public/css/style.css">
</head>
<body>
<div class="layout">
<aside class="sidebar">
    <div class="sidebar-logo"><span class="logo-icon">👑</span><h2>Admin Panel</h2><p>Banco Solana</p></div>
    <div class="sidebar-user">
        <div class="avatar"><?php echo $avatarLetter; ?></div>
        <div class="user-info"><div class="user-name"><?php echo htmlspecialchars($username_admin); ?></div><div class="user-role">👑 Admin</div></div>
    </div>
    <nav class="sidebar-nav">
        <div class="nav-section-title">Administração</div>
        <a href="index.php"       class="nav-item"><span class="nav-icon">📊</span><span>Dashboard</span></a>
        <a href="usuarios.php"    class="nav-item"><span class="nav-icon">👥</span><span>Usuários</span></a>
        <a href="emprestimos.php" class="nav-item active"><span class="nav-icon">💰</span><span>Empréstimos</span></a>
        <div class="nav-section-title">Sistema</div>
        <a href="../public/logout.php"    class="nav-item"><span class="nav-icon">🚪</span><span>Sair</span></a>
    </nav>
</aside>
<main class="main">
<div class="topbar">
    <span class="topbar-title">💰 Empréstimos</span>
    <div class="topbar-right"><span class="badge badge-danger">Admin</span></div>
</div>
<div class="content">

<?php if ($msg): ?>
<div class="alert alert-<?php echo $msgType; ?>"><?php echo $msg; ?></div>
<?php endif; ?>

<!-- Stats -->
<div class="stat-grid mb-3">
    <div class="stat-card purple"><div class="stat-icon">📋</div><div class="stat-label">Total</div><div class="stat-value"><?php echo $stats['total']; ?></div></div>
    <div class="stat-card blue"><div class="stat-icon">💰</div><div class="stat-label">Ativos</div><div class="stat-value"><?php echo $stats['ativos']; ?></div></div>
    <div class="stat-card green"><div class="stat-icon">✅</div><div class="stat-label">Pagos</div><div class="stat-value"><?php echo $stats['pagos']; ?></div></div>
    <div class="stat-card warning"><div class="stat-icon">⚠️</div><div class="stat-label">Vencidos</div><div class="stat-value"><?php echo $stats['vencidos']; ?></div></div>
</div>

<!-- Filtros -->
<div class="card mb-2">
    <div style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
        <span class="fw-bold text-sm">🔍 Status:</span>
        <?php foreach (['' => 'Todos', 'ativo' => '💰 Ativos', 'pago' => '✅ Pagos', 'vencido' => '⚠️ Vencidos'] as $s => $l): ?>
        <a href="?status=<?php echo $s; ?>" class="btn btn-sm <?php echo $filtroStatus === $s ? 'btn-primary' : 'btn-outline'; ?>">
            <?php echo $l; ?>
        </a>
        <?php endforeach; ?>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <span class="card-title">📊 <?php echo count($emprestimos); ?> empréstimo(s)</span>
        <span class="text-muted text-sm">Dívida ativa: <?php echo number_format($stats['divida_ativa'] ?? 0, 4); ?> SOL</span>
    </div>
    <div class="table-wrapper">
        <table>
            <thead>
                <tr><th>#</th><th>Usuário</th><th>Valor</th><th>Total</th><th>Pago</th><th>Taxa</th><th>Vencimento</th><th>Status</th><th>Ações</th></tr>
            </thead>
            <tbody>
            <?php foreach ($emprestimos as $e):
                $restante = $e['valor_total'] - $e['valor_pago'];
                $vencido  = $e['data_vencimento'] < date('Y-m-d') && $e['status'] === 'ativo';
                $badgeMap = ['ativo'=>'badge-info','pago'=>'badge-success','vencido'=>'badge-danger'];
            ?>
            <tr <?php echo $vencido ? 'style="background:rgba(239,68,68,0.05)"' : ''; ?>>
                <td class="text-muted text-xs">#<?php echo $e['id']; ?></td>
                <td class="fw-bold"><?php echo htmlspecialchars($e['username']); ?></td>
                <td><?php echo number_format($e['valor_solicitado'], 4); ?></td>
                <td class="text-warning"><?php echo number_format($e['valor_total'], 4); ?></td>
                <td class="text-success"><?php echo number_format($e['valor_pago'], 4); ?></td>
                <td class="text-muted"><?php echo number_format($e['taxa_juros'], 1); ?>%</td>
                <td class="<?php echo $vencido ? 'text-danger fw-bold' : 'text-muted'; ?>">
                    <?php echo (new DateTime($e['data_vencimento']))->format('d/m/Y'); ?>
                </td>
                <td>
                    <span class="badge <?php echo $badgeMap[$e['status']] ?? 'badge-muted'; ?>">
                        <?php echo strtoupper($e['status']); ?>
                    </span>
                </td>
                <td>
                    <?php if ($e['status'] === 'ativo'): ?>
                    <div style="display:flex; gap:4px;">
                        <form method="POST" onsubmit="return confirm('Marcar como PAGO?')">
                            <input type="hidden" name="action" value="marcar_pago">
                            <input type="hidden" name="eid" value="<?php echo $e['id']; ?>">
                            <button class="btn btn-sm btn-success" title="Marcar pago">✅</button>
                        </form>
                        <form method="POST" onsubmit="return confirm('Marcar como VENCIDO?')">
                            <input type="hidden" name="action" value="marcar_vencido">
                            <input type="hidden" name="eid" value="<?php echo $e['id']; ?>">
                            <button class="btn btn-sm btn-danger" title="Marcar vencido">⚠️</button>
                        </form>
                    </div>
                    <?php else: ?>
                    <span class="text-muted text-xs">—</span>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

</div></main></div>
<script src="../public/js/app.js"></script>
</body></html>
