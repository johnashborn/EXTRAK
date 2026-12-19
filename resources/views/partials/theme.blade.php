{{-- Light or dark. In the head and before the styles, so a page never flashes the wrong one. It follows the device until
     the person presses a [data-theme-toggle] button; that choice is kept in this browser. Choosing what the device
     already uses goes back to following it. Without scripts the pages stay light. --}}
<script>
(() => {
    const KEY = 'extrack-theme';
    const root = document.documentElement;
    const device = window.matchMedia('(prefers-color-scheme: dark)');
    // Reading or writing can fail when the browser blocks storage; the button then works for this page only.
    const saved = () => { try { return localStorage.getItem(KEY); } catch { return null; } };
    const save = (theme) => { try { theme ? localStorage.setItem(KEY, theme) : localStorage.removeItem(KEY); } catch {} };
    const deviceTheme = () => (device.matches ? 'dark' : 'light');

    const show = (theme) => {
        root.dataset.theme = theme;
        document.querySelectorAll('[data-theme-toggle]').forEach((button) => button.setAttribute('aria-pressed', String(theme === 'dark')));
    };
    const refresh = () => show(['light', 'dark'].includes(saved()) ? saved() : deviceTheme());

    refresh();
    document.addEventListener('DOMContentLoaded', refresh);
    document.addEventListener('click', (event) => {
        if (!event.target.closest('[data-theme-toggle]')) return;
        const theme = root.dataset.theme === 'dark' ? 'light' : 'dark';
        save(theme === deviceTheme() ? null : theme);
        show(theme);
    });
    device.addEventListener('change', refresh);
    // Another tab changed it, or this page came back from the browser's memory.
    window.addEventListener('storage', (event) => { if (event.key === KEY || event.key === null) refresh(); });
    window.addEventListener('pageshow', (event) => { if (event.persisted) refresh(); });
})();
</script>
