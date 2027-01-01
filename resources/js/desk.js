import { clockText, holdSeconds, holdShare } from './clock';
import { registerSound, signals } from './sound';
import { victory } from './victory';

/**
 * Pupitre (CMP-10 à CMP-14). Le serveur date chaque action et applique les règles ; cette page envoie, puis affiche.
 * Entre deux réponses, elle fait seulement avancer les secondes.
 */
const KEYS = {
    1: 'ippon:white', 2: 'waza_ari:white', 3: 'yuko:white', 4: 'shido:white', 5: 'osaekomi:white',
    6: 'ippon:blue', 7: 'waza_ari:blue', 8: 'yuko:blue', 9: 'shido:blue', 0: 'osaekomi:blue',
};
const RETRIES = [300, 800, 1500, 3000, 5000];
const wait = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

document.addEventListener('alpine:init', () => {
    if (document.querySelector('[data-screen=desk]')) registerSound('desk', true);
    window.Alpine.data('desk', ({ urls, channel, state, texts }) => ({
        ...victory(),
        ...signals(),
        state,
        error: '',
        offline: false,
        pending: 0,
        // Correction (CMP-14), dans le journal : le choix est ouvert, puis la décision choisie.
        picking: false,
        fixing: null,
        now: performance.now(),
        received: performance.now(),
        queue: Promise.resolve(),

        init() {
            this.celebrate(state, true);
            this.listen(state, true);
            this.receive(state);
            this.ticker = setInterval(() => (this.now = performance.now()), 100);
            // Filet de sécurité si le temps réel est coupé.
            this.poller = setInterval(() => this.refresh(), 5000);
            this.onUpdate = (update) => update.contest_id === urls.contest && update.sequence !== this.state.sequence && this.refresh();
            this.onEnd = () => this.state.state !== 'finished' && this.refresh();
            this.live = window.Echo?.channel(channel);
            this.live?.listen('.contest.clock', this.onUpdate).listen('.contest.score', this.onUpdate).listen('.contest.ended', this.onEnd);
        },

        destroy() {
            clearInterval(this.ticker);
            clearInterval(this.poller);
            clearTimeout(this.alarm);
            clearTimeout(this.scene);
            clearTimeout(this.bell);
            this.live?.stopListening('.contest.clock', this.onUpdate).stopListening('.contest.score', this.onUpdate).stopListening('.contest.ended', this.onEnd);
        },

        receive(next) {
            // Une réponse en retard ne remplace pas une plus récente.
            // À numéro égal, le résultat validé l'emporte ; un résultat rouvert a un numéro de plus.
            const { sequence, state } = this.state;
            if (next.sequence < sequence || (next.sequence === sequence && state === 'finished' && next.state !== 'finished')) return;
            const changed = (next.state === 'finished') !== (state === 'finished');
            // La correction ouverte portait sur l'état d'avant.
            if (next.sequence !== sequence || next.state !== state) this.closeFix();
            this.state = next;
            this.celebrate(next);
            this.listen(next);
            this.received = this.now = performance.now();
            clearTimeout(this.alarm);
            if (next.next_ms !== null) this.alarm = setTimeout(() => this.refresh(), next.next_ms + 20);
            if (changed) this.$wire.$refresh();
        },

        /** Millisecondes passées depuis la dernière réponse, si le temps tourne. */
        get since() {
            return this.state.running ? Math.max(0, this.now - this.received) : 0;
        },

        get clock() {
            return clockText(this.state, this.since);
        },

        get hold() {
            return holdSeconds(this.state, this.since);
        },

        /** Avancée du voile dans la bande de celui qui immobilise. */
        get wash() {
            return `transform: translateX(${(holdShare(this.state, this.since) - 1) * 100}%)`;
        },

        out(side) {
            const { hansoku_make, shido } = this.state[side];
            return hansoku_make > 0 || shido >= this.state.shido_limit;
        },

        can(action) {
            return this.state.possible.includes(action);
        },

        /** Le bouton du temps, et la barre d'espace. */
        get main() {
            return this.state.running ? 'matte' : this.state.frozen ? 'yoshi' : 'hajime';
        },

        /** Chaque bouton agit tout de suite, sans question : une erreur s'annule ou se corrige. */
        act(action) {
            if (!this.can(action)) return;
            const [type, side = null] = action.split(':');
            const body = { type, side };
            if (type === 'undo') body.sequence = this.state.sequence;
            this.send(urls.act, body);
        },

        confirmResult() {
            if (this.state.end && this.state.state !== 'finished') this.send(urls.confirm, { sequence: this.state.sequence });
        },

        /** Les décisions qui peuvent encore être corrigées, la plus récente d'abord. */
        get correctable() {
            return this.state.actions.filter((row) => row.choices.length).reverse();
        },

        openFix() {
            this.fixing = null;
            this.picking = true;
        },

        closeFix() {
            this.fixing = null;
            this.picking = false;
        },

        /** Sans décision : elle est retirée. */
        correct(decision = null, side = null) {
            const target = this.fixing.sequence;
            this.closeFix();
            this.send(urls.correct, { target, decision, side, sequence: this.state.sequence });
        },

        reopen() {
            this.send(urls.reopen, {});
        },

        /** Une action à la fois, dans l'ordre. La même clé à chaque essai : le serveur ne compte l'action qu'une fois. */
        send(url, body) {
            // crypto.randomUUID n'existe pas en http sur le réseau de la salle.
            const key = Array.from(crypto.getRandomValues(new Uint8Array(16)), (byte) => byte.toString(16).padStart(2, '0')).join('');
            this.error = '';
            this.pending++;
            this.queue = this.queue.then(() => this.request(url, body, key)).finally(() => this.pending--);
        },

        async refresh() {
            if (this.pending === 0) await this.request(urls.state);
        },

        async request(url, body = null, key = null) {
            for (const delay of body ? [...RETRIES, null] : [null]) {
                let response;
                try {
                    response = await fetch(url, {
                        method: body ? 'POST' : 'GET',
                        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': urls.token, ...(key && { 'Idempotency-Key': key }) },
                        body: body && JSON.stringify(body),
                    });
                } catch {
                    response = null;
                }
                this.offline = !response || response.status >= 500;
                if (this.offline) {
                    if (delay === null) {
                        if (body) this.error = texts.offline;
                        return;
                    }
                    await wait(delay);
                    continue;
                }
                const answer = await response.json().catch(() => ({}));
                if (response.ok) return this.receive(answer.data);
                if ([401, 419].includes(response.status)) this.error = texts.expired;
                else if (body) {
                    this.error = Object.values(answer.errors ?? {})[0]?.[0] ?? answer.message ?? texts.refused;
                    await this.request(urls.state);
                }
                return;
            }
        },

        key(event) {
            if (event.ctrlKey || event.altKey || event.metaKey || event.target.closest('input, select, textarea')) return;
            const digit = event.code.match(/^(?:Digit|Numpad)(\d)$/)?.[1];
            const action = digit ? KEYS[digit] : { Space: this.main, KeyT: 'toketa', KeyS: 'sono_mama', KeyG: 'golden_score', Backspace: 'undo' }[event.code];
            if (action) {
                event.preventDefault();
                if (!event.repeat) this.act(action);
            } else if (event.code === 'Enter' && !event.repeat && !event.target.closest('button, a')) {
                this.confirmResult();
            }
        },
    }));
});
