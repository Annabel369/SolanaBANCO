<?php
// =============================================================
//  BANCO-SOLANA — admin/usuarios.php
//  Gerenciar usuários (bloquear, ver carteira, reset senha)
// =============================================================
session_name('banco_solana_sess');
session_start();
require_once '../config/config.php';
requireAdmin();

$db = getDB();
$msg = '';
$msgType = 'success';

// Ações
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $uid    = (int)($_POST['uid'] ?? 0);

    if ($action === 'toggle_ativo' && $uid) {
        $stmt = $db->prepare("SELECT ativo FROM usuarios WHERE id = ? AND is_admin = 0");
        $stmt->execute([$uid]);
        $atual = $stmt->fetchColumn();
        $db->prepare("UPDATE usuarios SET ativo = ? WHERE id = ? AND is_admin = 0")
           ->execute([$atual ? 0 : 1, $uid]);
        $msg = $atual ? "Usuário bloqueado." : "Usuário desbloqueado.";
    }

    if ($action === 'add_saldo' && $uid) {
        $valor = (float)($_POST['valor'] ?? 0);
        if ($valor > 0 && $valor <= 100) {
            $db->prepare("UPDATE usuarios SET saldo_banco = saldo_banco + ? WHERE id = ?")->execute([$valor, $uid]);
            $db->prepare("INSERT INTO transacoes (usuario_id, tipo, valor, descricao) VALUES (?, 'deposito', ?, 'Crédito admin')")
               ->execute([$uid, $valor]);
            $msg = "Saldo adicionado: {$valor} SOL.";
        }
    }

    if ($action === 'reset_senha' && $uid) {
        $nova = bin2hex(random_bytes(4)); // senha aleatória
        $hash = password_hash($nova, PASSWORD_BCRYPT);
        $db->prepare("UPDATE usuarios SET senha_hash = ? WHERE id = ? AND is_admin = 0")->execute([$hash, $uid]);
        $msg = "Senha resetada para: <strong>{$nova}</strong> (anote e passe ao usuário!)";
        $msgType = 'warning';
    }
}

// Busca usuários
$search = trim($_GET['q'] ?? '');
$where  = "WHERE is_admin = 0";
$params = [];
if ($search) {
    $where .= " AND (username LIKE ? OR email LIKE ? OR solana_address LIKE ?)";
    $params = ["%$search%", "%$search%", "%$search%"];
}

$stmtU = $db->prepare("
    SELECT u.*,
           COUNT(e.id) as total_emp,
           COALESCE(SUM(CASE WHEN e.status='ativo' THEN e.valor_total - e.valor_pago END), 0) as divida
    FROM usuarios u
    LEFT JOIN emprestimos e ON e.usuario_id = u.id
    $where
    GROUP BY u.id
    ORDER BY u.criado_em DESC
");
$stmtU->execute($params);
$usuarios = $stmtU->fetchAll();

$username_admin = $_SESSION['username'];
$avatarLetter = strtoupper(substr($username_admin, 0, 1));
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Usuários — Admin Banco Solana</title>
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
        <a href="usuarios.php"    class="nav-item active"><span class="nav-icon">👥</span><span>Usuários</span></a>
        <a href="emprestimos.php" class="nav-item"><span class="nav-icon">💰</span><span>Empréstimos</span></a>
        <div class="nav-section-title">Sistema</div>
        <a href="../public/logout.php"    class="nav-item"><span class="nav-icon">🚪</span><span>Sair</span></a>
    </nav>
</aside>
<main class="main">
<div class="topbar">
    <span class="topbar-title">👥 Gerenciar Usuários</span>
    <div class="topbar-right"><span class="badge badge-danger">Admin</span></div>
</div>
<div class="content">

<?php if ($msg): ?>
<div class="alert alert-<?php echo $msgType; ?>"><?php echo $msg; ?></div>
<?php endif; ?>

<!-- Busca -->
<div class="card mb-3">
    <form method="GET" style="display:flex; gap:10px; align-items:center;">
        <input type="text" name="q" class="form-control" placeholder="🔍 Buscar por username, email ou endereço..." value="<?php echo htmlspecialchars($search); ?>" style="flex:1;">
        <button class="btn btn-primary">Buscar</button>
        <?php if ($search): ?>
        <a href="usuarios.php" class="btn btn-outline">✕ Limpar</a>
        <?php endif; ?>
    </form>
</div>

<div class="card">
    <div class="card-header">
        <span class="card-title">👥 <?php echo count($usuarios); ?> usuário(s)</span>
    </div>
    <div class="table-wrapper">
        <table>
            <thead>
                <tr><th>Username</th><th>Email</th><th>Carteira Solana</th><th>Saldo</th><th>Dívida</th><th>Emp.</th><th>Status</th><th>Ações</th></tr>
            </thead>
            <tbody>
            <?php foreach ($usuarios as $u): ?>
            <tr>
                <td class="fw-bold"><?php echo htmlspecialchars($u['username']); ?></td>
                <td class="text-muted text-sm"><?php echo htmlspecialchars($u['email'] ?? '—'); ?></td>
                <td>
                    <?php if ($u['solana_address']): ?>
                    <code style="font-size:0.7rem; color: var(--sol-green);">
                        <?php echo substr($u['solana_address'], 0, 12); ?>...
                    </code>
                    <?php else: ?><span class="text-muted">—</span><?php endif; ?>
                </td>
                <td class="text-success"><?php echo number_format($u['saldo_banco'], 4); ?></td>
                <td class="<?php echo $u['divida'] > 0 ? 'text-danger' : 'text-muted'; ?>">
                    <?php echo number_format($u['divida'], 4); ?>
                </td>
                <td class="text-muted"><?php echo $u['total_emp']; ?></td>
                <td>
                    <span class="badge <?php echo $u['ativo'] ? 'badge-success' : 'badge-danger'; ?>">
                        <?php echo $u['ativo'] ? '✓ Ativo' : '✕ Bloqueado'; ?>
                    </span>
                </td>
                <td>
                    <div style="display:flex; gap:4px; flex-wrap:wrap;">
                        <!-- Toggle ativo -->
                        <form method="POST" style="display:inline;">
                            <input type="hidden" name="action" value="toggle_ativo">
                            <input type="hidden" name="uid" value="<?php echo $u['id']; ?>">
                            <button class="btn btn-sm <?php echo $u['ativo'] ? 'btn-danger' : 'btn-success'; ?>">
                                <?php echo $u['ativo'] ? '🔒' : '🔓'; ?>
                            </button>
                        </form>
                        <!-- Add Saldo -->
                        <form method="POST" style="display:inline; display:flex; gap:4px;">
                            <input type="hidden" name="action" value="add_saldo">
                            <input type="hidden" name="uid" value="<?php echo $u['id']; ?>">
                            <input type="number" name="valor" class="form-control" step="0.01" min="0.01" max="100" placeholder="SOL" style="width:70px; padding:4px 8px; font-size:0.75rem;">
                            <button class="btn btn-sm btn-primary" title="Adicionar saldo">➕</button>
                        </form>
                        <!-- Reset Senha -->
                        <form method="POST" style="display:inline;" onsubmit="return confirm('Resetar senha deste usuário?')">
                            <input type="hidden" name="action" value="reset_senha">
                            <input type="hidden" name="uid" value="<?php echo $u['id']; ?>">
                            <button class="btn btn-sm btn-outline" title="Reset senha">🔑</button>
                        </form>
                    </div>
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
