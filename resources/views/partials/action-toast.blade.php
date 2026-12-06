<script>
    if (window.__financeProActionToastListener) {
        window.removeEventListener('toast', window.__financeProActionToastListener);
    }

    window.__financeProActionToastListener = (event) => {
        const detail = event.detail || {};
        const text = detail.text || detail.message || 'Ação concluída com sucesso.';
        const toast = document.createElement('div');
        const isMobile = document.body.classList.contains('mobile-page');
        const isError = isMobile && ['error', 'danger'].includes(detail.variant);
        const hasXp = !isError && /xp/i.test(text);

        toast.className = 'app-action-toast' + (hasXp ? ' app-action-toast--xp' : '') + (isError ? ' app-action-toast--error' : '');
        toast.setAttribute('role', isError ? 'alert' : 'status');
        toast.innerHTML = `
            <div class="app-action-toast__icon">${isError ? '!' : (hasXp ? '🏆' : '✓')}</div>
            <div class="app-action-toast__content">
                <p class="app-action-toast__title">${isError ? 'Erro' : (detail.actionUrl ? 'Registo criado' : (hasXp ? 'Recompensa desbloqueada' : 'Concluído'))}</p>
                <p class="app-action-toast__text"></p>
            </div>
        `;
        toast.querySelector('.app-action-toast__text').textContent = text;

        if (typeof detail.actionUrl === 'string') {
            const actionUrl = new URL(detail.actionUrl, window.location.origin);
            if (actionUrl.origin === window.location.origin) {
                const action = document.createElement('a');
                action.href = actionUrl.href;
                action.className = 'app-action-toast__action';
                action.textContent = detail.actionLabel || 'Ver registo';
                toast.querySelector('.app-action-toast__content').appendChild(action);
            }
        }

        if (isMobile) {
            const close = document.createElement('button');
            close.type = 'button';
            close.className = 'app-action-toast__close';
            close.setAttribute('aria-label', 'Fechar aviso');
            close.textContent = '×';
            close.addEventListener('click', () => toast.remove());
            toast.appendChild(close);
        }

        document.body.appendChild(toast);
        const lifetime = toast.querySelector('.app-action-toast__action') ? 9000 : 4200;
        window.setTimeout(() => toast.classList.add('app-action-toast--leaving'), lifetime);
        window.setTimeout(() => toast.remove(), lifetime + 400);
    };

    window.addEventListener('toast', window.__financeProActionToastListener);
</script>
