<script>
(() => {
    let preference;
    try { preference = localStorage.getItem('happy-day-theme'); } catch {}
    const theme = preference === 'light' || preference === 'dark'
        ? preference : (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
    document.documentElement.dataset.theme = theme;
    const meta = document.querySelector('meta[name="theme-color"]');
    if (meta) meta.content = theme === 'dark' ? '#101a16' : '#f7f7f1';
})();
</script>

