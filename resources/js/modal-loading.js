(() => {
    if (window.__financeProModalLoadingLoaded) return;
    window.__financeProModalLoadingLoaded = true;

    let lastInteraction = 0;
    let indicator = null;
    const pending = new Map();
    const openingName = /^(open|edit|show|create|new)[A-Z_]|^(open|edit|show|create)$/;

    document.addEventListener('click', () => { lastInteraction = Date.now(); }, true);

    const updateIndicator = () => {
        const visible = Array.from(pending.values()).filter((item) => item.visible);
        if (!visible.length) {
            indicator?.remove();
            indicator = null;
            return;
        }

        if (!indicator) {
            indicator = document.createElement('div');
            indicator.className = 'modal-loading-status';
            indicator.setAttribute('role', 'status');
            indicator.setAttribute('aria-live', 'polite');
            const spinner = document.createElement('span');
            spinner.className = 'modal-loading-status__spinner';
            spinner.setAttribute('aria-hidden', 'true');
            const label = document.createElement('span');
            indicator.append(spinner, label);
            document.body.appendChild(indicator);
        }
        indicator.lastElementChild.textContent = visible.some((item) => item.opening)
            ? 'A abrir…'
            : 'A processar…';
    };

    const register = () => {
        if (!window.Livewire?.interceptAction || window.__financeProModalLoadingRegistered) return;
        window.__financeProModalLoadingRegistered = true;
        window.Livewire.interceptAction(({ action, onFinish }) => {
            const directive = action.origin?.directive?.value;
            if (directive === 'init' || directive === 'poll' || action.metadata?.type === 'poll') return;

            const event = action.name === '__dispatch' ? String(action.params?.[0] || '') : '';
            const opening = openingName.test(action.name)
                || /(^|[-:])(open|edit|create)([-:]|$)/i.test(event)
                || (action.name === '$set' && action.params?.[1] === true
                    && /modal|dialog|^show|^open/i.test(String(action.params[0])))
                || action.origin?.el?.getAttribute('aria-haspopup') === 'dialog';
            const interactive = Date.now() - lastInteraction < 1000;
            if (!opening && !interactive) return;

            const item = { opening, visible: false, timer: null };
            pending.set(action, item);
            item.timer = window.setTimeout(() => {
                item.visible = true;
                updateIndicator();
            }, 400);
            onFinish(() => {
                window.clearTimeout(item.timer);
                pending.delete(action);
                updateIndicator();
            });
        });
    };

    document.addEventListener('livewire:init', register);
    document.addEventListener('livewire:navigating', () => {
        pending.forEach((item) => window.clearTimeout(item.timer));
        pending.clear();
        updateIndicator();
    });
    register();
})();
