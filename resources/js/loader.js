/** Loader central : changement de page, ou bouton dont la réponse tarde. Une attente courte ne montre rien. */
const PAGE_DELAY = 250;
const ACTION_DELAY = 600;
// Une page qui n'arrive jamais (téléchargement, coupure) rend la main.
const GIVE_UP = 20000;

const loader = document.getElementById('loader');
const actions = new Set();
let leaving = false;
let delay;
let limit;

const hide = () => {
    clearTimeout(delay);
    clearTimeout(limit);
    delay = null;
    loader.classList.remove('on');
};
const reset = () => {
    leaving = false;
    actions.clear();
    hide();
};
const show = () => {
    loader.classList.add('on');
    clearTimeout(limit);
    limit = setTimeout(reset, GIVE_UP);
};
const leave = (cancelled = () => false) => {
    leaving = true;
    clearTimeout(delay);
    delay = setTimeout(() => (cancelled() ? reset() : show()), PAGE_DELAY);
};

const opensPage = (link, event) => {
    if (event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
        return false;
    }
    if ((link.target && link.target !== '_self') || link.hasAttribute('download') || !link.protocol.startsWith('http')) {
        return false;
    }

    return !(link.hash && link.href.split('#')[0] === location.href.split('#')[0]);
};

// Sur window, après les autres écouteurs : un clic ou un envoi annulé ne compte pas.
let skipped = false;
window.addEventListener('click', (event) => {
    const link = event.target.closest?.('a[href]');
    skipped = Boolean(link) && !opensPage(link, event);
    if (link && !skipped && !event.defaultPrevented) {
        leave();
    }
});
window.addEventListener('submit', (event) => {
    const target = event.submitter?.formTarget || event.target.target;
    if (!event.defaultPrevented && (!target || target === '_self')) {
        leave();
    }
});
// Redirections et rechargements. Si la page demande de rester (envoi en cours), rien ne s'affiche.
window.addEventListener('beforeunload', (event) => {
    if (!skipped) {
        leave(() => event.defaultPrevented);
    }
    skipped = false;
});
window.addEventListener('pageshow', (event) => event.persisted && reset());
window.addEventListener('keydown', (event) => event.key === 'Escape' && reset());

// Livewire : seulement un clic ou un envoi, jamais la saisie ni les mises à jour automatiques.
const listen = () =>
    window.Livewire.interceptMessage(({ message, onFinish }) => {
        const asked = [...message.actions].some((action) => ['click', 'submit'].includes(action.origin?.directive?.value) && action.metadata.type !== 'poll');
        if (!asked) {
            return;
        }
        actions.add(message);
        if (!leaving && !delay) {
            delay = setTimeout(show, ACTION_DELAY);
        }
        onFinish(() => {
            actions.delete(message);
            // Une redirection qui suit garde le loader affiché.
            setTimeout(() => !actions.size && !leaving && hide(), 60);
        });
    });
if (window.Livewire) {
    listen();
} else {
    document.addEventListener('livewire:init', listen);
}
