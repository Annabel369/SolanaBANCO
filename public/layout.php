<?php
// =============================================================
//  BANCO-SOLANA — Template de Sidebar/Layout
//  Incluir com: require_once 'layout.php';
//  Antes: definir $pageTitle e $navActive
// =============================================================
if (!defined('BANCO_LAYOUT')) define('BANCO_LAYOUT', true);
$pageTitle  = $pageTitle  ?? 'Banco Solana';
$navActive  = $navActive  ?? '';
$isAdmin    = $_SESSION['is_admin'] ?? 0;
$username   = $_SESSION['username'] ?? 'Usuário';
$avatarLetter = strtoupper(substr($username, 0, 1));
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Banco Solana Devnet — Plataforma bancária educacional na blockchain Solana.">
    <title><?php echo htmlspecialchars($pageTitle); ?> — Banco Solana</title>
    <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>🏦</text></svg>">
    <link rel="stylesheet" href="css/style.css">
</head>
<body>
<div class="layout">

<!-- Sidebar -->
<aside class="sidebar">
    <div class="sidebar-logo">
        <span class="logo-icon">🏦</span>
        <h2>Banco Solana</h2>
        <p>Devnet • Educacional</p>
    </div>

    <div class="sidebar-user">
        <div class="avatar"><?php echo $avatarLetter; ?></div>
        <div class="user-info">
            <div class="user-name"><?php echo htmlspecialchars($username); ?></div>
            <div class="user-role"><?php echo $isAdmin ? '👑 Admin' : '👤 Usuário'; ?></div>
        </div>
    </div>

    <nav class="sidebar-nav">
        <?php if (!$isAdmin): ?>
        <div class="nav-section-title">Menu Principal</div>
        <a href="dashboard.php"  class="nav-item <?php echo $navActive==='dashboard'  ? 'active':'' ?>">
            <span class="nav-icon">🏠</span><span>Dashboard</span>
        </a>
        <a href="carteira.php"   class="nav-item <?php echo $navActive==='carteira'   ? 'active':'' ?>">
            <span class="nav-icon">🔑</span><span>Minha Carteira</span>
        </a>
        
        <div class="nav-section-title">Empréstimos</div>
        <a href="emprestimo.php" class="nav-item <?php echo $navActive==='emprestimo' ? 'active':'' ?>">
            <span class="nav-icon">🤝</span><span>Solicitar Empréstimo</span>
        </a>
        <a href="pagar.php"      class="nav-item <?php echo $navActive==='pagar'      ? 'active':'' ?>">
            <span class="nav-icon">💳</span><span>Pagar Empréstimo</span>
        </a>

        <div class="nav-section-title">Transferências</div>
        <a href="transferir.php" class="nav-item <?php echo $navActive==='transferir' ? 'active':'' ?>">
            <span class="nav-icon">💸</span><span>Transferir SOL</span>
        </a>

        <div class="nav-section-title">Histórico</div>
        <a href="historico.php"  class="nav-item <?php echo $navActive==='historico'  ? 'active':'' ?>">
            <span class="nav-icon">📜</span><span>Extrato</span>
        </a>
        <?php else: ?>
        <div class="nav-section-title">Operações Admin</div>
        <a href="transferir.php" class="nav-item <?php echo $navActive==='transferir' ? 'active':'' ?>">
            <span class="nav-icon">💸</span><span>Transferir SOL</span>
        </a>
        <?php endif; ?>

        <?php if ($isAdmin): ?>
        <div class="nav-section-title">Administração</div>
        <a href="../admin/index.php"       class="nav-item <?php echo $navActive==='admin'        ? 'active':'' ?>">
            <span class="nav-icon">👑</span><span>Painel Admin</span>
        </a>
        <a href="../admin/usuarios.php"    class="nav-item <?php echo $navActive==='admin-users'  ? 'active':'' ?>">
            <span class="nav-icon">👥</span><span>Usuários</span>
        </a>
        <a href="../admin/emprestimos.php" class="nav-item <?php echo $navActive==='admin-loans'  ? 'active':'' ?>">
            <span class="nav-icon">📋</span><span>Empréstimos</span>
        </a>
        <?php endif; ?>

        <div class="nav-section-title">Solana</div>
        <a href="https://faucet.solana.com/" target="_blank" class="nav-item">
            <span class="nav-icon">🚰</span><span>Faucet Devnet</span>
        </a>
        <a href="https://explorer.solana.com/?cluster=devnet" target="_blank" class="nav-item">
            <span class="nav-icon">🔍</span><span>Explorer</span>
        </a>
    </nav>

    <div class="sidebar-footer">
        <a href="logout.php" class="btn btn-danger btn-full">
            🚪 Sair
        </a>
    </div>
</aside>

<!-- Main -->
<main class="main">
<div class="topbar">
    <span class="topbar-title"><?php echo htmlspecialchars($pageTitle); ?></span>
    <div class="topbar-right">
        <span class="badge badge-info">Devnet</span>
        <span class="text-muted text-sm"><?php echo date('d/m/Y H:i'); ?></span>
    </div>
</div>
<div class="content">
