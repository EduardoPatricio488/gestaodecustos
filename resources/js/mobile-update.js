const banner = document.querySelector('[data-mobile-update]');

if (banner) {
    const currentVersion = banner.dataset.version;
    const versionUrl = banner.dataset.versionUrl;
    const updatesUrl = banner.dataset.updatesUrl;
    const button = banner.querySelector('[data-mobile-update-reload]');
    const title = banner.querySelector('[data-mobile-update-title]');
    const message = banner.querySelector('[data-mobile-update-message]');
    const progress = banner.querySelector('[data-mobile-update-progress]');
    const percent = banner.querySelector('[data-mobile-update-percent]');
    const bar = banner.querySelector('[data-mobile-update-bar]');
    const fill = banner.querySelector('[data-mobile-update-fill]');
    const spinner = banner.querySelector('[data-mobile-update-spinner]');
    const updatesDialog = document.querySelector('[data-mobile-updates]');
    const closeUpdates = updatesDialog?.querySelector('[data-mobile-updates-close]');
    const storageKey = 'finance-pro-mobile-update';
    const installedVersionKey = 'finance-pro-mobile-seen-version';
    let checking = false;
    let updating = false;
    let updateAvailable = false;
    let displayedProgress = 0;
    let progressTarget = 0;
    let progressFrame = null;
    let finishProgressAnimation = null;

    if (updatesDialog && closeUpdates) {
        closeUpdates.addEventListener('click', () => {
            closeUpdates.disabled = true;
            closeUpdates.textContent = 'A voltar à aplicação…';
            requestAnimationFrame(() => requestAnimationFrame(() => updatesDialog.close()));
        });
        updatesDialog.addEventListener('close', () => {
            closeUpdates.disabled = false;
            closeUpdates.textContent = 'Continuar para a aplicação';
            if (updateAvailable || updating) return;
            banner.hidden = false;
            progress.hidden = true;
            title.textContent = 'Já estás na aplicação';
            message.textContent = 'A versão atualizada está pronta.';
            setTimeout(() => {
                if (!updateAvailable && !updating) banner.hidden = true;
            }, 3000);
        });
    }

    const renderProgress = (value) => {
        displayedProgress = value;
        percent.textContent = `${value}%`;
        bar.setAttribute('aria-valuenow', String(value));
        fill.style.width = `${value}%`;
    };

    const stopProgressAnimation = () => {
        if (progressFrame !== null) cancelAnimationFrame(progressFrame);
        progressFrame = null;
        if (finishProgressAnimation) finishProgressAnimation();
        finishProgressAnimation = null;
    };

    const setProgress = (value, text) => {
        banner.hidden = false;
        progress.hidden = false;
        title.textContent = value === 100 ? 'Atualização concluída' : 'A atualizar o site';
        message.textContent = text;
        spinner.hidden = value === 100;
        stopProgressAnimation();
        progressTarget = value;
        if (value <= displayedProgress || document.visibilityState === 'hidden' || window.matchMedia?.('(prefers-reduced-motion: reduce)').matches) {
            renderProgress(value);
            return Promise.resolve();
        }

        const from = displayedProgress;
        const duration = Math.min(600, Math.max(200, (value - from) * 8));
        let started;
        return new Promise(resolve => {
            finishProgressAnimation = resolve;
            const step = (time) => {
                if (started === undefined) started = time;
                const fraction = Math.min(1, (time - started) / duration);
                renderProgress(Math.floor(from + (value - from) * fraction));
                if (fraction < 1) {
                    progressFrame = requestAnimationFrame(step);
                } else {
                    progressFrame = null;
                    finishProgressAnimation = null;
                    resolve();
                }
            };
            progressFrame = requestAnimationFrame(step);
        });
    };

    const showError = (error) => {
        stopProgressAnimation();
        console.warn('Não foi possível atualizar a aplicação.', error);
        updating = false;
        updateAvailable = true;
        banner.hidden = false;
        progress.hidden = true;
        title.textContent = 'Não foi possível atualizar';
        message.textContent = 'Verifica a ligação e tenta novamente. Os dados guardados estão seguros.';
        button.textContent = 'Tentar novamente';
        button.hidden = false;
        button.disabled = false;
    };

    const fetchWithTimeout = async (url, options, timeoutMs = 30000) => {
        const controller = new AbortController();
        const timeout = setTimeout(() => controller.abort(), timeoutMs);
        try {
            const response = await fetch(url, { ...options, signal: controller.signal });
            return { response, text: await response.text() };
        } finally {
            clearTimeout(timeout);
        }
    };

    const readVersion = async () => {
        const { response, text } = await fetchWithTimeout(versionUrl, { cache: 'no-store' }, 5000);
        if (!response.ok) throw new Error(`Versão: HTTP ${response.status}`);
        const version = text.trim();
        if (!version) throw new Error('Identificador de versão vazio');
        return version;
    };

    const showUpdate = () => {
        updateAvailable = true;
        banner.hidden = false;
        title.textContent = 'Nova versão disponível';
        message.textContent = 'Atualiza o site para veres as novidades.';
        progress.hidden = true;
        button.textContent = 'Atualizar site';
        button.hidden = false;
        button.disabled = false;
    };

    const checkVersion = async () => {
        if (!currentVersion || !versionUrl || checking || updating || updateAvailable || !navigator.onLine || document.visibilityState === 'hidden') return;
        checking = true;
        try {
            if (await readVersion() !== currentVersion && !updating && !updateAvailable) {
                showUpdate();
            }
        } catch (error) {
            console.warn('Não foi possível verificar a versão da aplicação.', error);
        } finally {
            checking = false;
        }
    };

    const finishUpdate = () => {
        let expected;
        try {
            expected = sessionStorage.getItem(storageKey);
        } catch (error) {
            console.warn('Não foi possível verificar o resultado da atualização.', error);
            return;
        }
        if (!expected) return;
        try {
            sessionStorage.removeItem(storageKey);
            const cleanUrl = new URL(window.location.href);
            cleanUrl.searchParams.delete('__app_update');
            window.history.replaceState(window.history.state, '', cleanUrl.href);
            if (expected !== currentVersion) {
                showError(new Error('A página carregada não corresponde à versão pedida.'));
                return;
            }
            try {
                localStorage.setItem(installedVersionKey, currentVersion);
            } catch (error) {
                console.warn('Não foi possível guardar a versão da aplicação.', error);
            }
            updateAvailable = false;
            button.hidden = true;
            renderProgress(75);
            setProgress(100, 'A nova versão está pronta.').then(() => setTimeout(() => {
                if (!updateAvailable && !updating) {
                    if (updatesDialog && closeUpdates && typeof updatesDialog.showModal === 'function') {
                        try {
                            updatesDialog.showModal();
                            banner.hidden = true;
                            return;
                        } catch (error) {
                            console.warn('Não foi possível abrir as novidades no ecrã móvel.', error);
                        }
                    } else {
                        console.warn('Não foi possível abrir as novidades no ecrã móvel.');
                    }
                    if (updatesUrl) window.location.assign(updatesUrl);
                }
            }, 1500));
        } catch (error) {
            showError(error);
        }
    };

    if (!currentVersion || !versionUrl) {
        console.warn('Não foi possível verificar a versão: identificador indisponível.');
    } else {
        try {
            const previousVersion = localStorage.getItem(installedVersionKey);
            if (!previousVersion) localStorage.setItem(installedVersionKey, currentVersion);
            else if (previousVersion !== currentVersion) showUpdate();
        } catch (error) {
            console.warn('Não foi possível guardar a versão da aplicação.', error);
        }

        checkVersion();
        setInterval(checkVersion, 3000);
        document.addEventListener('visibilitychange', () => {
            if (document.visibilityState === 'hidden' && finishProgressAnimation) {
                const finish = finishProgressAnimation;
                cancelAnimationFrame(progressFrame);
                progressFrame = null;
                finishProgressAnimation = null;
                renderProgress(progressTarget);
                finish();
            }
            if (document.visibilityState === 'visible') checkVersion();
        });
        window.addEventListener('pageshow', checkVersion);
        window.addEventListener('focus', checkVersion);
        window.addEventListener('online', checkVersion);
    }

    if (document.readyState === 'complete') finishUpdate();
    else window.addEventListener('load', finishUpdate, { once: true });

    button.addEventListener('click', async () => {
        if (updating || !window.confirm('Ao atualizar, alterações ainda não guardadas podem perder-se. Queres continuar?')) return;
        updating = true;
        button.disabled = true;
        button.hidden = true;
        setProgress(0, 'A verificar a nova versão…');

        try {
            const latestVersion = await readVersion();
            setProgress(25, 'A obter a página atualizada…');
            const url = new URL(window.location.href);
            url.searchParams.set('__app_update', latestVersion);
            const { response, text: html } = await fetchWithTimeout(url.href, { cache: 'no-store', credentials: 'same-origin' });
            if (!response.ok) throw new Error(`Página: HTTP ${response.status}`);
            setProgress(50, 'A confirmar a versão recebida…');
            const nextPage = new DOMParser().parseFromString(html, 'text/html');
            if (nextPage.querySelector('[data-mobile-update]')?.dataset.version !== latestVersion) {
                throw new Error('A versão da página ainda não corresponde à versão disponível.');
            }
            sessionStorage.setItem(storageKey, latestVersion);
            await setProgress(75, 'A carregar a nova versão…');
            window.location.replace(url.href);
            setTimeout(() => {
                if (updating) {
                    sessionStorage.removeItem(storageKey);
                    showError(new Error('A página não foi carregada a tempo.'));
                }
            }, 30000);
        } catch (error) {
            showError(error);
        }
    });
}
