const themeButtons = document.querySelectorAll('[data-theme-toggle]');
const query = matchMedia('(prefers-color-scheme: dark)');
const root = document.documentElement;
const meta = document.querySelector('meta[name="theme-color"]');
let explicit = null;
try { explicit = localStorage.getItem('happy-day-theme'); } catch {}

function applyTheme(theme) {
    const night = theme === 'dark';
    root.dataset.theme = theme;
    if (meta) meta.content = night ? '#101a16' : '#f7f7f1';
    for (const button of themeButtons) {
        const label = night ? 'Activar modo día' : 'Activar modo noche';
        button.setAttribute('aria-label', label);
        button.setAttribute('aria-pressed', String(night));
        button.title = label;
    }
}
function configuredTheme() {
    return explicit === 'dark' || explicit === 'light' ? explicit : (query.matches ? 'dark' : 'light');
}
for (const button of themeButtons) {
    button.addEventListener('click', () => {
        explicit = root.dataset.theme === 'dark' ? 'light' : 'dark';
        try { localStorage.setItem('happy-day-theme', explicit); } catch {}
        applyTheme(explicit);
    });
}
query.addEventListener('change', () => applyTheme(configuredTheme()));
window.addEventListener('storage', event => {
    if (event.key !== 'happy-day-theme') return;
    explicit = event.newValue;
    applyTheme(configuredTheme());
});
applyTheme(configuredTheme());

