const card = document.querySelector('[data-daily-push]');

if (card) {
    const button = card.querySelector('[data-daily-push-toggle]');
    const sendButton = card.querySelector('[data-daily-push-send]');
    const status = card.querySelector('[data-daily-push-status]');
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
    let registration;
    let subscription;
    let enabled = false;

    const showState = (message) => {
        button.textContent = enabled ? 'Desativar' : 'Ativar';
        button.disabled = false;
        sendButton.disabled = !enabled;
        status.textContent = message;
    };

    const showError = (error) => {
        console.warn('Não foi possível configurar o balanço diário.', error);
        showState(error.message || 'Não foi possível configurar a notificação. Tenta novamente.');
    };

    const post = async (url, body) => {
        const response = await fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
            credentials: 'same-origin',
            body: JSON.stringify(body),
        });
        if (!response.headers.get('content-type')?.includes('application/json')) {
            throw new Error(`Resposta inválida do servidor (${response.status}).`);
        }
        const data = await response.json();
        if (!response.ok) throw new Error(data.message || `Erro do servidor (${response.status}).`);
        return data;
    };

    const decodeKey = (key) => {
        const base64 = (key + '='.repeat((4 - key.length % 4) % 4)).replace(/-/g, '+').replace(/_/g, '/');
        return Uint8Array.from(window.atob(base64), character => character.charCodeAt(0));
    };

    const waitForWorker = () => new Promise((resolve, reject) => {
        const timeout = setTimeout(() => reject(new Error('O serviço de notificações demorou demasiado a iniciar.')), 15000);
        navigator.serviceWorker.ready.then(
            value => { clearTimeout(timeout); resolve(value); },
            error => { clearTimeout(timeout); reject(error); },
        );
    });

    button.addEventListener('click', async () => {
        if (button.disabled) return;
        button.disabled = true;
        sendButton.disabled = true;
        try {
            if (enabled) {
                status.textContent = 'A desativar a notificação…';
                await post(card.dataset.disableUrl, { endpoint: subscription.endpoint });
                enabled = false;
                showState('A notificação diária está desativada neste telemóvel.');
                return;
            }

            const permission = await Notification.requestPermission();
            if (permission !== 'granted') throw new Error('Autoriza as notificações nas definições do telemóvel.');
            status.textContent = 'A ativar a notificação…';
            const key = decodeKey(card.dataset.publicKey);
            subscription = await registration.pushManager.getSubscription();
            if (subscription?.options?.applicationServerKey) {
                const existingKey = new Uint8Array(subscription.options.applicationServerKey);
                if (existingKey.length !== key.length || existingKey.some((value, index) => value !== key[index])) {
                    throw new Error('A chave das notificações mudou. Remove a permissão anterior nas definições e tenta novamente.');
                }
            }
            if (!subscription) {
                subscription = await registration.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: key });
            }
            await post(card.dataset.storeUrl, { ...subscription.toJSON(), content_encoding: 'aes128gcm', daily_balance: true });
            enabled = true;
            showState('Ativada neste telemóvel para as 18h de Lisboa.');
        } catch (error) {
            showError(error);
        }
    });

    sendButton.addEventListener('click', async () => {
        if (sendButton.disabled || !enabled || !subscription) return;
        button.disabled = true;
        sendButton.disabled = true;
        status.textContent = 'A enviar o balanço…';
        try {
            await post(card.dataset.sendUrl, { endpoint: subscription.endpoint });
            showState('Pedido aceite pelo serviço de notificações.');
        } catch (error) {
            showError(error);
        }
    });

    const initialize = async () => {
        if (!card.dataset.publicKey || card.dataset.configured !== '1') {
            status.textContent = 'As notificações ainda precisam de ser configuradas no servidor.';
            button.textContent = 'Indisponível';
            return;
        }
        if (!csrf || !window.isSecureContext || !('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) {
            status.textContent = 'Notificações indisponíveis. No iPhone, adiciona a aplicação ao ecrã principal e abre-a por lá.';
            button.textContent = 'Indisponível';
            return;
        }
        try {
            await navigator.serviceWorker.register('/sw.js');
            registration = await waitForWorker();
            subscription = await registration.pushManager.getSubscription();
            if (subscription) {
                const result = await post(card.dataset.statusUrl, { endpoint: subscription.endpoint });
                enabled = result.enabled;
            }
            showState(enabled ? 'Ativada neste telemóvel para as 18h de Lisboa.' : 'Ativa para receberes o balanço diário.');
        } catch (error) {
            console.warn('Não foi possível preparar as notificações.', error);
            status.textContent = 'Não foi possível preparar as notificações. Recarrega a aplicação e tenta novamente.';
            button.textContent = 'Indisponível';
        }
    };

    initialize();
}
