<?php
// =============================================================
//  BANCO-SOLANA — public/emprestimo.php
//  Solicitar empréstimo com data e juros calculados
// =============================================================
session_name('banco_solana_sess');
session_start();
require_once '../config/config.php';
requireLogin();

$db     = getDB();
$userId = $_SESSION['user_id'];

$stmt = $db->prepare("SELECT saldo_banco FROM usuarios WHERE id = ?");
$stmt->execute([$userId]);
$user = $stmt->fetch();

$errors  = [];
$success = '';
$taxaAdmin = JUROS_PADRAO; // 2% a.m. (padrão)

// POST: Solicitar empréstimo
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $valor    = (float)str_replace(',', '.', $_POST['valor_solicitado'] ?? '0');
    $meses    = (int)($_POST['meses'] ?? 1);
    $taxa     = (float)str_replace(',', '.', $_POST['taxa_juros'] ?? $taxaAdmin);
    $obs      = trim(strip_tags($_POST['observacao'] ?? ''));

    // Validações
    if ($valor < EMPRESTIMO_MIN || $valor > EMPRESTIMO_MAX) {
        $errors[] = sprintf('O valor deve estar entre %.2f e %.2f SOL.', EMPRESTIMO_MIN, EMPRESTIMO_MAX);
    }
    if ($meses < 1 || $meses > 24) {
        $errors[] = 'O prazo deve ser entre 1 e 24 meses.';
    }
    if ($taxa < 0 || $taxa > 20) {
        $errors[] = 'Taxa de juros inválida.';
    }

    // Verifica quantos empréstimos ativos o usuário tem
    $stmtCount = $db->prepare("SELECT COUNT(*) FROM emprestimos WHERE usuario_id = ? AND status = 'ativo'");
    $stmtCount->execute([$userId]);
    $ativos = (int)$stmtCount->fetchColumn();

    if ($ativos >= 3) {
        $errors[] = 'Você já possui 3 empréstimos ativos. Quite um antes de solicitar novo.';
    }

    if (empty($errors)) {
        $jurosTotal  = $valor * ($taxa / 100) * $meses;
        $valorTotal  = $valor + $jurosTotal;
        $dataVenc    = (new DateTime())->modify("+{$meses} months")->format('Y-m-d');

        // Insere empréstimo
        $db->prepare("
            INSERT INTO emprestimos (usuario_id, valor_solicitado, taxa_juros, data_vencimento, meses, valor_total, observacao)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ")->execute([$userId, $valor, $taxa, $dataVenc, $meses, $valorTotal, $obs ?: null]);

        $empId = $db->lastInsertId();

        // Credita saldo no banco
        $db->prepare("UPDATE usuarios SET saldo_banco = saldo_banco + ? WHERE id = ?")
           ->execute([$valor, $userId]);

        // Registra transação
        $db->prepare("INSERT INTO transacoes (usuario_id, tipo, valor, descricao, referencia) VALUES (?, 'emprestimo', ?, ?, ?)")
           ->execute([$userId, $valor, "Empréstimo #$empId aprovado ({$meses}m a {$taxa}%)", $empId]);

        $success = sprintf(
            'Empréstimo de %.6f SOL aprovado! Total a pagar: %.6f SOL até %s.',
            $valor,
            $valorTotal,
            (new DateTime($dataVenc))->format('d/m/Y')
        );
    }
}

$pageTitle = 'Solicitar Empréstimo';
$navActive = 'emprestimo';
require_once 'layout.php';
?>

<?php if ($success): ?>
<div class="alert alert-success" style="animation: fadeUp 0.4s ease;">
    <span>✅</span> <?php echo htmlspecialchars($success); ?>
    <a href="dashboard.php" style="margin-left:auto;" class="btn btn-success btn-sm">Ir ao Dashboard</a>
</div>
<?php endif; ?>

<?php if (!empty($errors)): ?>
<div class="alert alert-danger">
    <span>❌</span>
    <div><?php echo implode('<br>', array_map('htmlspecialchars', $errors)); ?></div>
</div>
<?php endif; ?>

<div class="grid-2">
    <!-- Formulário -->
    <div class="card">
        <div class="card-header">
            <span class="card-title">💰 Solicitar Empréstimo</span>
            <span class="badge badge-info">Devnet</span>
        </div>

        <form method="POST" action="emprestimo.php" class="loading-form">
            <div class="form-group">
                <label class="form-label" for="valor_solicitado">Valor (SOL)</label>
                <input type="number"
                       id="valor_solicitado"
                       name="valor_solicitado"
                       class="form-control"
                       min="<?php echo EMPRESTIMO_MIN; ?>"
                       max="<?php echo EMPRESTIMO_MAX; ?>"
                       step="0.0001"
                       placeholder="Ex: 1.5000"
                       required
                       value="<?php echo $_POST['valor_solicitado'] ?? ''; ?>">
                <p class="form-hint">Mín: <?php echo EMPRESTIMO_MIN; ?> SOL | Máx: <?php echo EMPRESTIMO_MAX; ?> SOL</p>
            </div>

            <div class="form-group">
                <label class="form-label" for="meses">Prazo (meses)</label>
                <select id="meses" name="meses" class="form-control">
                    <?php foreach ([1,2,3,6,12,24] as $m): ?>
                    <option value="<?php echo $m; ?>" <?php echo ($_POST['meses'] ?? 1) == $m ? 'selected' : ''; ?>>
                        <?php echo $m; ?> <?php echo $m == 1 ? 'mês' : 'meses'; ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label class="form-label" for="taxa_juros">Taxa de Juros (% a.m.)</label>
                <input type="number"
                       id="taxa_juros"
                       name="taxa_juros"
                       class="form-control"
                       min="0.1"
                       max="20"
                       step="0.1"
                       value="<?php echo $_POST['taxa_juros'] ?? $taxaAdmin; ?>"
                       required>
                <p class="form-hint">Taxa padrão: <?php echo $taxaAdmin; ?>% ao mês</p>
            </div>

            <div class="form-group">
                <label class="form-label" for="data_vencimento">Vencimento (calculado)</label>
                <input type="date"
                       id="data_vencimento"
                       name="data_vencimento"
                       class="form-control"
                       readonly
                       style="cursor:default; opacity:0.7;">
                <p class="form-hint">Calculado automaticamente pelo prazo.</p>
            </div>

            <div class="form-group">
                <label class="form-label" for="observacao">Observação <span class="text-muted">(opcional)</span></label>
                <input type="text" id="observacao" name="observacao" class="form-control"
                       placeholder="Motivo do empréstimo..." maxlength="200"
                       value="<?php echo htmlspecialchars($_POST['observacao'] ?? ''); ?>">
            </div>

            <button type="submit" class="btn btn-primary btn-full btn-lg">
                💰 Solicitar Empréstimo
            </button>
        </form>
    </div>

    <!-- Calculadora -->
    <div>
        <div class="card mb-2">
            <div class="card-header">
                <span class="card-title">🧮 Calculadora</span>
            </div>
            <div class="loan-calculator">
                <div class="calc-row">
                    <span class="label">💰 Valor solicitado</span>
                    <span class="value" id="calc_principal">—</span>
                </div>
                <div class="calc-row">
                    <span class="label">📅 Prazo</span>
                    <span class="value" id="calc_prazo">—</span>
                </div>
                <div class="calc-row">
                    <span class="label">📈 Taxa de juros</span>
                    <span class="value" id="calc_taxa">—</span>
                </div>
                <div class="calc-row">
                    <span class="label">💸 Total de juros</span>
                    <span class="value text-warning" id="calc_juros_valor">—</span>
                </div>
                <div class="calc-row total">
                    <span class="label">✅ Total a pagar</span>
                    <span class="value" id="calc_total">—</span>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <span class="card-title">📊 Seu Saldo</span>
            </div>
            <div>
                <div class="form-label">Saldo no banco</div>
                <div style="font-size: 1.8rem; font-weight: 800; color: var(--sol-green);">
                    <?php echo number_format($user['saldo_banco'], 6); ?> SOL
                </div>
                <p class="text-xs text-muted mt-1">Empréstimo será creditado aqui</p>
            </div>
        </div>
    </div>
</div>

<script>
// Extensão da calculadora para mostrar mais info
document.addEventListener('DOMContentLoaded', () => {
    const valorInput = document.getElementById('valor_solicitado');
    const mesesInput = document.getElementById('meses');
    const taxaInput  = document.getElementById('taxa_juros');
    const calcPrincipal = document.getElementById('calc_principal');
    const calcPrazo     = document.getElementById('calc_prazo');
    const calcTaxa      = document.getElementById('calc_taxa');

    function update() {
        if (calcPrincipal) calcPrincipal.textContent = (parseFloat(valorInput.value)||0).toFixed(4) + ' SOL';
        if (calcPrazo)     calcPrazo.textContent     = mesesInput.options[mesesInput.selectedIndex]?.text || '—';
        if (calcTaxa)      calcTaxa.textContent      = (parseFloat(taxaInput.value)||0).toFixed(2) + '% a.m.';
    }

    [valorInput, mesesInput, taxaInput].forEach(el => {
        el?.addEventListener('input', update);
        el?.addEventListener('change', update);
    });
    update();
});
</script>

<?php require_once 'layout_end.php'; ?>
