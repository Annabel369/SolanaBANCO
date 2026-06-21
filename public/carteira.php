<?php
// =============================================================
//  BANCO-SOLANA — public/carteira.php
//  Exibe carteira Solana do usuário (endereço, frase, chave)
// =============================================================
session_name('banco_solana_sess');
session_start();
require_once '../config/config.php';
requireLogin();

$db     = getDB();
$userId = $_SESSION['user_id'];

$stmt = $db->prepare("SELECT * FROM usuarios WHERE id = ?");
$stmt->execute([$userId]);
$user = $stmt->fetch();

// Saldo SOL em tempo real
$saldoSOL = null;
$saldoErr = false;
if (!empty($user['solana_address'])) {
    $result = solanaExec('solana balance ' . escapeshellarg($user['solana_address']));
    if ($result['code'] === 0) {
        $saldoSOL = trim($result['output']);
    } else {
        $saldoErr = true;
    }
}

$pageTitle = 'Minha Carteira';
$navActive = 'carteira';
require_once 'layout.php';
?>

<div class="grid-2 mb-3">
    <!-- Card: Carteira Principal -->
    <div class="card gradient-border">
        <div class="card-header">
            <span class="card-title">💳 Endereço Solana (Devnet)</span>
            <span class="badge badge-success">✓ Devnet</span>
        </div>

        <?php if (!empty($user['solana_address'])): ?>
        <div class="mb-2">
            <div class="form-label">Chave Pública (Endereço)</div>
            <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
                <code id="sol-address" style="
                    background: var(--bg-secondary);
                    padding: 12px 16px;
                    border-radius: 8px;
                    font-size: 0.8rem;
                    word-break: break-all;
                    color: var(--sol-green);
                    border: 1px solid var(--border);
                    flex: 1;
                "><?php echo htmlspecialchars($user['solana_address']); ?></code>
                <button class="copy-btn" data-copy="sol-address">📋 Copiar</button>
            </div>
        </div>

        <div style="display:flex; gap:10px; flex-wrap:wrap; margin-top:16px;">
            <a href="https://explorer.solana.com/address/<?php echo urlencode($user['solana_address']); ?>?cluster=devnet"
               target="_blank" class="btn btn-outline btn-sm">🔍 Ver no Explorer</a>
            <a href="https://faucet.solana.com/" target="_blank" class="btn btn-success btn-sm">🚰 Pegar SOL Grátis</a>
        </div>
        <?php else: ?>
        <div class="alert alert-warning">
            ⚠️ Carteira não foi gerada. Faça logout e crie sua conta novamente.
        </div>
        <?php endif; ?>
    </div>

    <!-- Card: Saldo -->
    <div class="card">
        <div class="card-header">
            <span class="card-title">💰 Saldo</span>
            <button onclick="location.reload()" class="btn btn-outline btn-sm">🔄 Atualizar</button>
        </div>

        <div style="text-align: center; padding: 20px 0;">
            <?php if ($saldoErr): ?>
                <div class="alert alert-warning">⚠️ Não foi possível consultar o saldo. Docker pode estar offline.</div>
            <?php elseif ($saldoSOL !== null): ?>
                <div style="font-size: 2.5rem; font-weight: 800; color: var(--sol-green);">
                    <?php echo htmlspecialchars($saldoSOL); ?>
                </div>
                <p class="text-muted mt-1">Saldo na Solana Devnet</p>
            <?php else: ?>
                <p class="text-muted">Carteira não encontrada.</p>
            <?php endif; ?>
        </div>

        <div style="padding-top: 16px; border-top: 1px solid var(--border);">
            <div class="form-label">Saldo Interno do Banco</div>
            <div style="font-size: 1.5rem; font-weight: 700; color: var(--sol-purple);">
                <?php echo number_format($user['saldo_banco'], 6); ?> SOL
            </div>
            <p class="text-xs text-muted mt-1">Crédito utilizado para empréstimos</p>
        </div>
    </div>
</div>

<!-- Dados Secretos -->
<div class="card mb-3">
    <div class="card-header">
        <span class="card-title">🔐 Dados de Recuperação</span>
        <span class="badge badge-danger">⚠️ Confidencial</span>
    </div>

    <div class="alert alert-warning mb-3">
        <span>⚠️</span>
        <span>
            <strong>ATENÇÃO:</strong> Nunca compartilhe sua frase secreta ou chave privada com ninguém!
            Elas dão acesso total à sua carteira. Este banco é educacional — use apenas na <strong>Devnet</strong>.
        </span>
    </div>

    <?php if (!empty($user['solana_seedphrase'])): ?>
    <!-- Frase Secreta -->
    <div class="mb-3">
        <div class="form-label">🌱 Frase Secreta (Seed Phrase — 12 palavras)</div>
        <div style="position: relative;" class="secret-wrapper">
            <code id="seedphrase-text" class="secret-field secret-blur"><?php echo htmlspecialchars($user['solana_seedphrase']); ?></code>
            <div class="secret-overlay">
                <span>👁️</span> Clique para revelar (visível por 30s)
            </div>
        </div>
        <button class="copy-btn mt-1" data-copy="seedphrase-text">📋 Copiar Frase</button>
        <p class="form-hint">Use estas 12 palavras para recuperar sua carteira em qualquer wallet Solana.</p>
    </div>
    <?php endif; ?>

    <?php if (!empty($user['solana_privkey'])): ?>
    <!-- Chave Privada -->
    <div>
        <div class="form-label">🔑 Chave Privada (formato Hex)</div>
        <div style="position: relative;" class="secret-wrapper">
            <code id="privkey-text" class="secret-field secret-blur" style="font-size: 0.7rem;"><?php echo htmlspecialchars($user['solana_privkey']); ?></code>
            <div class="secret-overlay">
                <span>🔑</span> Clique para revelar (visível por 30s)
            </div>
        </div>
        <button class="copy-btn mt-1" data-copy="privkey-text">📋 Copiar Chave</button>
        <p class="form-hint">Chave privada em formato hexadecimal. Use para importar em wallets compatíveis.</p>
    </div>
    <?php endif; ?>
</div>

<!-- Informações da Rede -->
<div class="card">
    <div class="card-header">
        <span class="card-title">🌐 Informações da Rede</span>
    </div>
    <div class="grid-2">
        <div>
            <div class="form-label">Rede</div>
            <div class="fw-bold">Solana Devnet</div>
            <p class="text-xs text-muted">Rede de testes — sem valor real</p>
        </div>
        <div>
            <div class="form-label">RPC Endpoint</div>
            <div class="fw-bold text-sm">https://api.devnet.solana.com</div>
        </div>
        <div>
            <div class="form-label">Conta criada em</div>
            <div class="fw-bold"><?php echo (new DateTime($user['criado_em']))->format('d/m/Y H:i'); ?></div>
        </div>
        <div>
            <div class="form-label">Último acesso</div>
            <div class="fw-bold">
                <?php echo $user['ultimo_acesso']
                    ? (new DateTime($user['ultimo_acesso']))->format('d/m/Y H:i')
                    : 'Agora'; ?>
            </div>
        </div>
    </div>
</div>

<?php require_once 'layout_end.php'; ?>
