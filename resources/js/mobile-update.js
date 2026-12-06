const banner = document.querySelector('[data-mobile-update]');

if (banner) {
    const currentVersion = banner.dataset.version;
    const versionUrl = banner.dataset.versionUrl;
    let checking = false;
    let updateAvailable = false;

    const checkVersion = async () => {
        if (!currentVersion || !versionUrl || checking || updateAvailable || !navigator.onLine) return;
        checking = true;
        try {
            const response = await fetch(versionUrl, { cache: 'no-store' });
            if (!response.ok) throw new Error(`HTTP ${response.status}`);
            const latestVersion = (await response.text()).trim();
            if (!latestVersion) throw new Error('Identificador de versão vazio');
            if (latestVersion !== currentVersion) {
                updateAvailable = true;
                banner.hidden = false;
            }
        } catch (error) {
            console.warn('Não foi possível verificar a versão da aplicação.', error);
        } finally {
            checking = false;
        }
    };

    if (!currentVersion || !versionUrl) {
        console.warn('Não foi possível verificar a versão: identificador indisponível.');
    } else {
        checkVersion();
        setInterval(checkVersion, 5 * 60 * 1000);
        document.addEventListener('visibilitychange', () => {
            if (document.visibilityState === 'visible') checkVersion();
        });
        window.addEventListener('online', checkVersion);
    }

    banner.querySelector('[data-mobile-update-reload]').addEventListener('click', () => {
        if (window.confirm('Ao atualizar, alterações ainda não guardadas podem perder-se. Queres continuar?')) {
            window.location.reload();
        }
    });
}
