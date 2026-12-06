<script>
    (() => {
        const url = new URL(window.location.href);
        if (url.searchParams.get('__fp_opening') !== '1') return;
        url.searchParams.delete('__fp_opening');
        history.replaceState(history.state, '', url.pathname + url.search + url.hash);
    })();
</script>
