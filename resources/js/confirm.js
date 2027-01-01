/** Modal de confirmation du site, à la place des boîtes de dialogue du navigateur. Les écrans de salle n'en ont pas. */
const dialog = document.getElementById('confirm');
const texts = dialog?.dataset ?? {};
let answer = null;

const close = (value) => {
    const resolve = answer;
    answer = null;
    if (dialog.open) dialog.close();
    resolve?.(value);
};
dialog?.addEventListener('click', (event) => {
    const button = event.target.closest('[data-answer]');
    // Le fond : le clic tombe sur la fenêtre elle-même, hors de son cadre.
    const { left, right, top, bottom } = dialog.getBoundingClientRect();
    const outside = event.target === dialog && (event.clientX < left || event.clientX > right || event.clientY < top || event.clientY > bottom);
    if (button || outside) close(button?.dataset.answer === 'yes');
});
// Touche Échap.
dialog?.addEventListener('close', () => !dialog.open && close(false));

/** La question devient le titre ; la suite l'explique. @returns {Promise<boolean>} */
export const ask = (message, { action = texts.confirm, danger = false } = {}) => {
    if (!dialog || dialog.open) return Promise.resolve(false);
    const [, title, text] = message.match(/^(.+?[?？])\s*(.*)$/s) ?? [null, message, ''];
    const [yes, detail] = [dialog.querySelector('[data-answer=yes]'), dialog.querySelector('#confirm-text')];
    dialog.querySelector('#confirm-title').textContent = title;
    detail.textContent = text;
    detail.hidden = !text;
    yes.textContent = action;
    yes.classList.toggle('btn-danger', danger);
    yes.classList.toggle('btn-primary', !danger);

    return new Promise((resolve) => {
        answer = resolve;
        dialog.showModal();
    });
};

export const opensPage = (link, event) => {
    if (event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
        return false;
    }
    if ((link.target && link.target !== '_self') || link.hasAttribute('download') || !link.protocol.startsWith('http')) {
        return false;
    }

    return !(link.hash && link.href.split('#')[0] === location.href.split('#')[0]);
};

/** Pendant un envoi, un lien ou un formulaire qui quitte la page demande d'abord. Rend la fonction qui arrête la garde. */
export const guardLeaving = (busy) => {
    let allowed = false;
    const hold = async (event, go) => {
        event.preventDefault();
        event.stopPropagation();
        if (!(await ask(texts.leave, { action: texts.leaveAction, danger: true }))) return;
        allowed = true;
        go();
    };
    const onClick = (event) => {
        const link = event.target.closest?.('a[href]');
        if (link && !allowed && busy() && opensPage(link, event)) hold(event, () => location.assign(link.href));
    };
    const onSubmit = (event) => {
        const { target: form, submitter } = event;
        const stays = form.getAttributeNames().some((name) => /^(wire|x-on):submit/.test(name));
        if (!stays && !allowed && busy()) hold(event, () => form.requestSubmit(submitter));
    };
    document.addEventListener('click', onClick, true);
    document.addEventListener('submit', onSubmit, true);

    return () => {
        document.removeEventListener('click', onClick, true);
        document.removeEventListener('submit', onSubmit, true);
    };
};

/** Ce que ferait le bouton : si la page se met à jour pendant la question, la réponse ne vaut plus. */
const signature = (el) => el.getAttributeNames().filter((name) => /^wire:(click|submit|confirm)/.test(name)).map((name) => el.getAttribute(name)).join('|');

const listen = () => {
    // Livewire garde sa directive ; on remplace seulement la façon de demander.
    window.Livewire.hook('directive.init', ({ el, directive }) => {
        if (directive.value !== 'confirm') return;
        el.__livewire_confirm = async (run, stop) => {
            stop();
            const button = el.matches('form') ? el.querySelector('button:not([type=button])') : el;
            const before = signature(el);
            const accepted = await ask(el.getAttribute(directive.rawName), { action: button?.textContent.trim() || texts.confirm, danger: button?.classList.contains('btn-danger') });
            if (accepted && el.isConnected && signature(el) === before) run();
        };
    });
    // Session expirée ou réponse vide : Livewire ouvrirait une boîte du navigateur. On ne demande qu'une fois.
    let expired = false;
    window.Livewire.interceptRequest(({ onError }) => onError(async ({ response, body, preventDefault }) => {
        if (response.status !== 419 && !(response.ok && body.trim() === '')) return;
        preventDefault();
        if (expired) return;
        expired = true;
        // Sur un écran de salle, personne n'est là pour répondre.
        if (!dialog || (await ask(texts.expired, { action: texts.reload }))) location.reload();
    }));
};
if (window.Livewire) {
    listen();
} else {
    document.addEventListener('livewire:init', listen);
}
