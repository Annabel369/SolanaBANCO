<?php
// =============================================================
//  BANCO-SOLANA — public/historico.php
//  Extrato completo de transações do usuário
// =============================================================
session_name('banco_solana_sess');
session_start();
require_once '../config/config.php';
requireLogin();

$db     = getDB();
$userId = $_SESSION['user_id'];

// Filtros
$filtroTipo = $_GET['tipo'] ?? '';
$page       = max(1, (int)($_GET['page'] ?? 1));
$perPage    = 20;
$offset     = ($page - 1) * $perPage;

$where  = "WHERE t.usuario_id = ?";
$params = [$userId];

if ($filtroTipo && in_array($filtroTipo, ['emprestimo','pagamento','deposito','saque','transferencia','juros'])) {
    $where   .= " AND t.tipo = ?";
    $params[] = $filtroTipo;
}

// Contar total
$stmtCount = $db->prepare("SELECT COUNT(*) FROM transacoes t $where");
$stmtCount->execute($params);
$totalTx = (int)$stmtCount->fetchColumn();
$totalPages = (int)ceil($totalTx / $perPage);

// Busca transações paginadas
$stmtTx = $db->prepare("
    SELECT t.*, e.valor_solicitado, e.taxa_juros, e.data_vencimento
    FROM transacoes t
    LEFT JOIN emprestimos e ON e.id = t.referencia AND t.referencia IS NOT NULL
    $where
    ORDER BY t.criado_em DESC
    LIMIT ? OFFSET ?
");
$params[] = $perPage;
$params[] = $offset;
$stmtTx->execute($params);
$transacoes = $stmtTx->fetchAll();

// Resumo
$stmtRes = $db->prepare("
    SELECT tipo, COALESCE(SUM(valor),0) as total, COUNT(*) as qtd
    FROM transacoes WHERE usuario_id = ?
    GROUP BY tipo
");
$stmtRes->execute([$userId]);
$resumo = [];
foreach ($stmtRes->fetchAll() as $r) {
    $resumo[$r['tipo']] = $r;
}

$pageTitle = 'Extrato';
$navActive = 'historico';
require_once 'layout.php';
?>

<!-- Resumo geral -->
<div class="stat-grid mb-3">
    <?php
    $tipoMap = [
        'emprestimo'    => ['💰', 'purple', 'Empréstimos'],
        'pagamento'     => ['💸', 'green',  'Pagamentos'],
        'deposito'      => ['📥', 'blue',   'Depósitos'],
        'saque'         => ['📤', 'warning','Saques'],
    ];
    foreach ($tipoMap as $tipo => [$icon, $color, $label]):
        $data = $resumo[$tipo] ?? ['total' => 0, 'qtd' => 0];
    ?>
    <div class="stat-card <?php echo $color; ?>">
        <div class="stat-icon"><?php echo $icon; ?></div>
        <div class="stat-label"><?php echo $label; ?></div>
        <div class="stat-value"><?php echo number_format($data['total'], 4); ?></div>
        <div class="stat-sub"><?php echo $data['qtd']; ?> transações</div>
    </div>
    <?php endforeach; ?>
</div>

<!-- Filtros -->
<div class="card mb-2">
    <form method="GET" style="display:flex; align-items:center; gap:12px; flex-wrap:wrap;">
        <span class="fw-bold text-sm">🔍 Filtrar por tipo:</span>
        <?php
        $tipos = ['' => 'Todos', 'emprestimo' => '💰 Empréstimo', 'pagamento' => '💸 Pagamento',
                  'deposito' => '📥 Depósito', 'saque' => '📤 Saque', 'juros' => '⚠️ Juros'];
        foreach ($tipos as $val => $label):
        ?>
        <a href="?tipo=<?php echo $val; ?>"
           class="btn btn-sm <?php echo $filtroTipo === $val ? 'btn-primary' : 'btn-outline'; ?>">
            <?php echo $label; ?>
        </a>
        <?php endforeach; ?>
    </form>
</div>

<!-- Tabela de transações -->
<div class="card">
    <div class="card-header">
        <span class="card-title">📋 Extrato — <?php echo $totalTx; ?> transações</span>
        <span class="text-muted text-sm">Pág. <?php echo $page; ?> / <?php echo max(1,$totalPages); ?></span>
    </div>

    <?php if (empty($transacoes)): ?>
        <p class="text-muted" style="text-align:center; padding:32px;">Nenhuma transação encontrada.</p>
    <?php else: ?>
    <div class="table-wrapper">
        <table>
            <thead>
                <tr>
                    <th>#</th>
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
                    $dtTx = new DateTime($tx['criado_em']);
                ?>
                <tr>
                    <td class="text-muted text-xs">#<?php echo $tx['id']; ?></td>
                    <td><span class="badge <?php echo $badge; ?>"><?php echo $icon . ' ' . $label; ?></span></td>
                    <td class="fw-bold"><?php echo number_format($tx['valor'], 6); ?> SOL</td>
                    <td class="text-muted text-sm"><?php echo htmlspecialchars($tx['descricao'] ?? '—'); ?></td>
                    <td class="text-muted text-sm"><?php echo $dtTx->format('d/m/Y H:i:s'); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <!-- Paginação -->
    <?php if ($totalPages > 1): ?>
    <div style="display:flex; justify-content:center; gap:8px; padding-top:20px; flex-wrap:wrap;">
        <?php for ($p = 1; $p <= $totalPages; $p++): ?>
        <a href="?page=<?php echo $p; ?>&tipo=<?php echo urlencode($filtroTipo); ?>"
           class="btn btn-sm <?php echo $p === $page ? 'btn-primary' : 'btn-outline'; ?>">
            <?php echo $p; ?>
        </a>
        <?php endfor; ?>
    </div>
    <?php endif; ?>
    <?php endif; ?>
</div>

<?php require_once 'layout_end.php'; ?>
