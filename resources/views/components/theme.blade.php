@props(['initial' => 'light'])
{{-- Mode clair ou sombre, gardé sur cet appareil. Dans <head>, avant les styles : la page s'affiche tout de suite dans le bon mode. --}}
<script>
    (() => {
        const root = document.documentElement;
        const press = () => document.querySelectorAll('[data-theme-toggle]').forEach((button) => button.setAttribute('aria-pressed', root.dataset.mode === 'dark'));
        const apply = (mode) => {
            root.dataset.mode = ['light', 'dark'].includes(mode) ? mode : @js($initial);
            press();
            dispatchEvent(new Event('judo-mode'));
        };
        let saved = null;
        try { saved = localStorage.getItem('judo-mode'); } catch { /* Stockage refusé : le choix vaut pour cette page. */ }
        apply(saved);
        document.addEventListener('DOMContentLoaded', press);
        document.addEventListener('click', (event) => {
            const button = event.target.closest?.('[data-theme-toggle]');
            if (! button) return;
            apply(root.dataset.mode === 'dark' ? 'light' : 'dark');
            try { localStorage.setItem('judo-mode', root.dataset.mode); } catch { /* Idem. */ }
            // À la souris, le bouton rend la main aux raccourcis clavier du pupitre.
            if (event.detail) button.blur();
        });
        // Les autres onglets suivent.
        addEventListener('storage', (event) => event.key === 'judo-mode' && apply(event.newValue));
    })();
</script>
