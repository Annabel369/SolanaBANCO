<?php
// =============================================================
//  BANCO-SOLANA — admin/index.php
//  Painel de administração
// =============================================================
session_name('banco_solana_sess');
session_start();
require_once '../config/config.php';
requireAdmin();

$db = getDB();

// Estatísticas gerais
$stats = [];
$stats['total_usuarios'] = (int)$db->query("SELECT COUNT(*) FROM usuarios WHERE is_admin=0")->fetchColumn();
$stats['total_emprestimos'] = (int)$db->query("SELECT COUNT(*) FROM emprestimos")->fetchColumn();
$stats['emprestimos_ativos'] = (int)$db->query("SELECT COUNT(*) FROM emprestimos WHERE status='ativo'")->fetchColumn();
$stats['divida_total'] = (float)$db->query("SELECT COALESCE(SUM(valor_total-valor_pago),0) FROM emprestimos WHERE status='ativo'")->fetchColumn();
$stats['emprestimos_vencidos'] = (int)$db->query("SELECT COUNT(*) FROM emprestimos WHERE status='vencido' OR (status='ativo' AND data_vencimento < CURDATE())")->fetchColumn();
$stats['total_pago'] = (float)$db->query("SELECT COALESCE(SUM(valor_pago),0) FROM emprestimos")->fetchColumn();

// Últimos usuários
$ultimosUsuarios = $db->query("
    SELECT u.*, 
           COUNT(e.id) as total_emp,
           COALESCE(SUM(CASE WHEN e.status='ativo' THEN e.valor_total-e.valor_pago END),0) as divida
    FROM usuarios u
    LEFT JOIN emprestimos e ON e.usuario_id = u.id
    WHERE u.is_admin = 0
    GROUP BY u.id
    ORDER BY u.criado_em DESC
    LIMIT 10
")->fetchAll();

// Empréstimos vencidos
$vencidos = $db->query("
    SELECT e.*, u.username
    FROM emprestimos e
    JOIN usuarios u ON u.id = e.usuario_id
    WHERE e.status = 'ativo' AND e.data_vencimento < CURDATE()
    ORDER BY e.data_vencimento ASC
    LIMIT 5
")->fetchAll();

// Última atividade
$ultimasTx = $db->query("
    SELECT t.*, u.username
    FROM transacoes t
    JOIN usuarios u ON u.id = t.usuario_id
    ORDER BY t.criado_em DESC
    LIMIT 10
")->fetchAll();

// Saldo da Carteira Master do Banco (Admin)
$adminWallet = $db->query("SELECT solana_address FROM usuarios WHERE is_admin = 1 LIMIT 1")->fetchColumn();
$saldoBancoDevnet = '0.0000';
if ($adminWallet) {
    $result = solanaExec('solana balance ' . escapeshellarg($adminWallet) . ' --url devnet');
    if ($result['code'] === 0) {
        $saldoBancoDevnet = trim(str_replace('SOL', '', $result['output']));
    }
}

$pageTitle = 'Admin — Painel';
$navActive = 'admin';

// Layout admin (usa o mesmo mas com flag admin)
$isAdmin = 1;
$username = $_SESSION['username'];
$avatarLetter = strtoupper(substr($username, 0, 1));
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin — Banco Solana</title>
    <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>👑</text></svg>">
    <link rel="stylesheet" href="../public/css/style.css">
</head>
<body>
<div class="layout">

<aside class="sidebar">
    <div class="sidebar-logo">
        <span class="logo-icon">👑</span>
        <h2>Admin Panel</h2>
        <p>Banco Solana — Devnet</p>
    </div>
    <div class="sidebar-user">
        <div class="avatar"><?php echo $avatarLetter; ?></div>
        <div class="user-info">
            <div class="user-name"><?php echo htmlspecialchars($username); ?></div>
            <div class="user-role">👑 Admin</div>
        </div>
    </div>
    <nav class="sidebar-nav">
        <div class="nav-section-title">Administração</div>
        <a href="index.php"        class="nav-item active"><span class="nav-icon">📊</span><span>Dashboard</span></a>
        <a href="usuarios.php"     class="nav-item"><span class="nav-icon">👥</span><span>Usuários</span></a>
        <a href="emprestimos.php"  class="nav-item"><span class="nav-icon">💰</span><span>Empréstimos</span></a>
        <div class="nav-section-title">Sistema</div>
        <a href="../public/logout.php"    class="nav-item"><span class="nav-icon">🚪</span><span>Sair</span></a>
    </nav>
</aside>

<main class="main">
<div class="topbar">
    <span class="topbar-title">📊 Painel de Administração</span>
    <div class="topbar-right">
        <span class="badge badge-success">Banco SOL: <?php echo htmlspecialchars($saldoBancoDevnet); ?></span>
        <span class="badge badge-danger">Admin</span>
        <span class="text-muted text-sm"><?php echo date('d/m/Y H:i'); ?></span>
    </div>
</div>
<div class="content">

<!-- Saldo Mestre -->
<div class="card mb-3 gradient-border" style="display:flex; justify-content:space-between; align-items:center;">
    <div>
        <div class="form-label">🏦 Saldo Master do Banco (Devnet)</div>
        <div style="font-size: 2.5rem; font-weight: 800; color: var(--sol-green);">
            <?php echo htmlspecialchars($saldoBancoDevnet); ?> <span style="font-size: 1.2rem;">SOL</span>
        </div>
        <p class="text-xs text-muted">Endereço: <?php echo htmlspecialchars($adminWallet ?? 'Não configurado'); ?></p>
    </div>
    <a href="../public/transferir.php" class="btn btn-primary">💸 Enviar/Sacar SOL</a>
</div>

<!-- Stats gerais -->
<div class="stat-grid mb-3">
    <div class="stat-card blue">
        <div class="stat-icon">👥</div>
        <div class="stat-label">Usuários</div>
        <div class="stat-value"><?php echo $stats['total_usuarios']; ?></div>
        <div class="stat-sub">cadastrados</div>
    </div>
    <div class="stat-card purple">
        <div class="stat-icon">💰</div>
        <div class="stat-label">Empréstimos Ativos</div>
        <div class="stat-value"><?php echo $stats['emprestimos_ativos']; ?></div>
        <div class="stat-sub">de <?php echo $stats['total_emprestimos']; ?> totais</div>
    </div>
    <div class="stat-card warning">
        <div class="stat-icon">⚠️</div>
        <div class="stat-label">Vencidos</div>
        <div class="stat-value"><?php echo $stats['emprestimos_vencidos']; ?></div>
        <div class="stat-sub">a cobrar</div>
    </div>
    <div class="stat-card green">
        <div class="stat-icon">💸</div>
        <div class="stat-label">Total Pago</div>
        <div class="stat-value"><?php echo number_format($stats['total_pago'], 2); ?></div>
        <div class="stat-sub">SOL recuperados</div>
    </div>
</div>

<?php if ($stats['emprestimos_vencidos'] > 0): ?>
<div class="alert alert-warning mb-3">
    ⚠️ <strong><?php echo $stats['emprestimos_vencidos']; ?> empréstimo(s) vencido(s)</strong>
    — <a href="emprestimos.php?status=vencido">Ver agora →</a>
</div>
<?php endif; ?>

<div class="grid-2">
    <!-- Usuários Recentes -->
    <div class="card">
        <div class="card-header">
            <span class="card-title">👥 Usuários Recentes</span>
            <a href="usuarios.php" class="btn btn-outline btn-sm">Ver todos</a>
        </div>
        <div class="table-wrapper">
            <table>
                <thead>
                    <tr><th>Usuário</th><th>Saldo</th><th>Dívida</th><th>Criado</th></tr>
                </thead>
                <tbody>
                <?php foreach ($ultimosUsuarios as $u): ?>
                <tr>
                    <td>
                        <span class="fw-bold"><?php echo htmlspecialchars($u['username']); ?></span>
                        <?php if ($u['ativo'] == 0): ?>
                        <span class="badge badge-danger" style="margin-left:4px;">Bloqueado</span>
                        <?php endif; ?>
                    </td>
                    <td class="text-success"><?php echo number_format($u['saldo_banco'], 4); ?></td>
                    <td class="<?php echo $u['divida'] > 0 ? 'text-danger' : 'text-muted'; ?>">
                        <?php echo number_format($u['divida'], 4); ?>
                    </td>
                    <td class="text-muted text-xs"><?php echo (new DateTime($u['criado_em']))->format('d/m/Y'); ?></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Última Atividade -->
    <div class="card">
        <div class="card-header">
            <span class="card-title">🔔 Última Atividade</span>
        </div>
        <div class="table-wrapper">
            <table>
                <thead>
                    <tr><th>Usuário</th><th>Tipo</th><th>Valor</th><th>Hora</th></tr>
                </thead>
                <tbody>
                <?php foreach ($ultimasTx as $tx):
                    $tipoInfo = [
                        'emprestimo' => ['💰','badge-info'],
                        'pagamento'  => ['💸','badge-success'],
                        'deposito'   => ['📥','badge-success'],
                        'saque'      => ['📤','badge-warning'],
                        'juros'      => ['⚠️','badge-danger'],
                    ];
                    [$icon, $badge] = $tipoInfo[$tx['tipo']] ?? ['❓','badge-muted'];
                ?>
                <tr>
                    <td class="fw-bold"><?php echo htmlspecialchars($tx['username']); ?></td>
                    <td><span class="badge <?php echo $badge; ?>"><?php echo $icon; ?></span></td>
                    <td><?php echo number_format($tx['valor'], 4); ?></td>
                    <td class="text-muted text-xs"><?php echo (new DateTime($tx['criado_em']))->format('H:i:s'); ?></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

</div>
</main>
</div>
<script src="../public/js/app.js"></script>
</body>
</html>
