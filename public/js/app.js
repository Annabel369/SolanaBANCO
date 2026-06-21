// =============================================================
//  BANCO-SOLANA — app.js
//  Lógica do frontend: campos secretos, cópia, calculadora
// =============================================================

// ---- Inicialização ----
document.addEventListener('DOMContentLoaded', () => {
    initSecretFields();
    initCopyButtons();
    initLoanCalculator();
    initToasts();
    initNavHighlight();
    initAlertDismiss();
});

// ---- Campos Secretos (frase/chave privada) ----
function initSecretFields() {
    const overlays = document.querySelectorAll('.secret-overlay');
    overlays.forEach(overlay => {
        overlay.addEventListener('click', () => {
            const container = overlay.closest('.secret-wrapper');
            if (!container) return;
            const blurEl = container.querySelector('.secret-blur');
            if (!blurEl) return;

            const isHidden = blurEl.style.filter !== 'blur(0px)' && !blurEl.classList.contains('secret-visible');
            
            if (isHidden || blurEl.classList.contains('secret-blur-active')) {
                blurEl.style.filter = 'blur(0px)';
                blurEl.classList.add('secret-visible');
                blurEl.classList.remove('secret-blur-active');
                overlay.classList.add('hidden');
                // Esconde novamente após 30 segundos por segurança
                setTimeout(() => {
                    blurEl.style.filter = 'blur(6px)';
                    blurEl.classList.remove('secret-visible');
                    blurEl.classList.add('secret-blur-active');
                    overlay.classList.remove('hidden');
                }, 30000);
            }
        });
    });

    // Inicializa todos os campos com blur
    document.querySelectorAll('.secret-blur').forEach(el => {
        el.style.filter = 'blur(6px)';
        el.classList.add('secret-blur-active');
    });
}

// ---- Botões de Copiar ----
function initCopyButtons() {
    document.querySelectorAll('[data-copy]').forEach(btn => {
        btn.addEventListener('click', () => {
            const target = btn.dataset.copy;
            const el = document.getElementById(target) || document.querySelector(target);
            const text = el ? (el.value || el.textContent.trim()) : btn.dataset.copyText;
            if (!text) return;

            navigator.clipboard.writeText(text).then(() => {
                const original = btn.innerHTML;
                btn.innerHTML = '✅ Copiado!';
                btn.classList.add('copied');
                setTimeout(() => {
                    btn.innerHTML = original;
                    btn.classList.remove('copied');
                }, 2000);
            }).catch(() => {
                // Fallback para navegadores sem clipboard API
                const ta = document.createElement('textarea');
                ta.value = text;
                ta.style.position = 'fixed';
                ta.style.opacity = '0';
                document.body.appendChild(ta);
                ta.select();
                document.execCommand('copy');
                document.body.removeChild(ta);
                showToast('Copiado!', 'success');
            });
        });
    });
}

// ---- Calculadora de Empréstimo ----
function initLoanCalculator() {
    const valorInput  = document.getElementById('valor_solicitado');
    const mesesInput  = document.getElementById('meses');
    const jurosInput  = document.getElementById('taxa_juros');
    const totalEl     = document.getElementById('calc_total');
    const jurosValEl  = document.getElementById('calc_juros_valor');
    const parcelaEl   = document.getElementById('calc_parcela');
    const vencEl      = document.getElementById('data_vencimento');

    if (!valorInput || !mesesInput) return;

    function calcular() {
        const valor  = parseFloat(valorInput.value) || 0;
        const meses  = parseInt(mesesInput.value)   || 1;
        const taxa   = parseFloat(jurosInput ? jurosInput.value : 2) || 2;

        const jurosTotal  = valor * (taxa / 100) * meses;
        const total       = valor + jurosTotal;
        const parcela     = total / meses;

        if (totalEl)    totalEl.textContent    = total.toFixed(6) + ' SOL';
        if (jurosValEl) jurosValEl.textContent = jurosTotal.toFixed(6) + ' SOL';
        if (parcelaEl)  parcelaEl.textContent  = parcela.toFixed(6) + ' SOL';

        // Calcula data de vencimento automaticamente
        if (vencEl) {
            const hoje = new Date();
            hoje.setMonth(hoje.getMonth() + meses);
            vencEl.value = hoje.toISOString().split('T')[0];
        }
    }

    [valorInput, mesesInput, jurosInput].forEach(el => {
        if (el) {
            el.addEventListener('input', calcular);
            el.addEventListener('change', calcular);
        }
    });

    calcular(); // Calcula valor inicial
}

// ---- Sistema de Toasts ----
let toastContainer;

function initToasts() {
    toastContainer = document.createElement('div');
    toastContainer.id = 'toast-container';
    toastContainer.style.cssText = `
        position: fixed; bottom: 24px; right: 24px;
        display: flex; flex-direction: column; gap: 10px;
        z-index: 9999; pointer-events: none;
    `;
    document.body.appendChild(toastContainer);
}

function showToast(message, type = 'info', duration = 3000) {
    const colors = {
        success: '#14F195', danger: '#EF4444',
        warning: '#F59E0B', info: '#00C2FF'
    };
    const icons = { success: '✅', danger: '❌', warning: '⚠️', info: 'ℹ️' };

    const toast = document.createElement('div');
    toast.style.cssText = `
        background: #161B27; border: 1px solid ${colors[type] || colors.info}33;
        color: ${colors[type] || colors.info}; padding: 12px 18px;
        border-radius: 8px; font-size: 0.875rem; font-weight: 500;
        box-shadow: 0 4px 24px rgba(0,0,0,0.4); pointer-events: auto;
        display: flex; align-items: center; gap: 8px;
        transform: translateX(110%); transition: transform 0.3s ease;
        max-width: 300px;
    `;
    toast.innerHTML = `${icons[type] || icons.info} ${message}`;
    toastContainer.appendChild(toast);

    requestAnimationFrame(() => {
        toast.style.transform = 'translateX(0)';
        setTimeout(() => {
            toast.style.transform = 'translateX(110%)';
            setTimeout(() => toast.remove(), 300);
        }, duration);
    });
}

// ---- Dismiss Alerts ----
function initAlertDismiss() {
    document.querySelectorAll('.alert-close').forEach(btn => {
        btn.addEventListener('click', () => {
            btn.closest('.alert')?.remove();
        });
    });
}

// ---- Highlight Nav Ativo ----
function initNavHighlight() {
    const path = window.location.pathname;
    document.querySelectorAll('.nav-item').forEach(item => {
        const href = item.getAttribute('href');
        if (href && path.endsWith(href.replace(/^\.\.\/public\//, ''))) {
            item.classList.add('active');
        }
    });
}

// ---- Confirmação de Pagamento ----
function confirmarPagamento(form, valor) {
    const confirmado = confirm(
        `Confirmar pagamento de ${parseFloat(valor).toFixed(6)} SOL?\n\n` +
        `Este valor será debitado do seu saldo interno.`
    );
    if (confirmado) form.submit();
    return false;
}

// ---- Loading nos Botões ----
document.querySelectorAll('form.loading-form').forEach(form => {
    form.addEventListener('submit', () => {
        const btn = form.querySelector('button[type="submit"]');
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '⏳ Processando...';
        }
    });
});

// ---- Formatar endereço Solana ----
function formatAddress(addr, chars = 8) {
    if (!addr || addr.length < chars * 2) return addr;
    return `${addr.slice(0, chars)}...${addr.slice(-chars)}`;
}

// ---- Aplica formatação nos elementos de endereço ----
document.querySelectorAll('.format-address').forEach(el => {
    const full = el.textContent.trim();
    el.title = full;
    el.textContent = formatAddress(full);
});
