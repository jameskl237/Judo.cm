import { clockText, holdSeconds, holdShare } from './clock';
import { registerSound, signals } from './sound';
import { victory } from './victory';

/** Tableau d'affichage public (CMP-15) : il écoute le pupitre et n'envoie rien. */
document.addEventListener('alpine:init', () => {
    if (document.querySelector('[data-screen=board]')) registerSound('board', false);
    window.Alpine.data('scoreboard', ({ url, contest, channel, state }) => ({
        ...victory(),
        ...signals(),
        state,
        now: performance.now(),
        received: performance.now(),

        init() {
            this.celebrate(state, true);
            this.listen(state, true);
            this.receive(state);
            this.ticker = setInterval(() => (this.now = performance.now()), 100);
            // Filet de sécurité si le temps réel est coupé.
            this.poller = setInterval(() => this.refresh(), 3000);
            this.onUpdate = (update) => update.contest_id === contest && this.receive(update);
            this.live = window.Echo?.channel(channel);
            for (const name of ['clock', 'score', 'ended', 'reopened']) this.live?.listen(`.contest.${name}`, this.onUpdate);
        },

        destroy() {
            clearInterval(this.ticker);
            clearInterval(this.poller);
            clearTimeout(this.alarm);
            clearTimeout(this.scene);
            clearTimeout(this.bell);
            for (const name of ['clock', 'score', 'ended', 'reopened']) this.live?.stopListening(`.contest.${name}`, this.onUpdate);
        },

        receive(next) {
            // Une réponse en retard ne remplace pas une plus récente.
            // À numéro égal, le résultat validé l'emporte ; un résultat rouvert a un numéro de plus.
            const { sequence, state } = this.state;
            if (next.sequence < sequence || (next.sequence === sequence && state === 'finished' && next.state !== 'finished')) return;
            this.state = next;
            this.celebrate(next);
            this.listen(next);
            this.received = this.now = performance.now();
            clearTimeout(this.alarm);
            if (next.next_ms !== null) this.alarm = setTimeout(() => this.refresh(), next.next_ms + 20);
        },

        async refresh() {
            try {
                const response = await fetch(url, { headers: { Accept: 'application/json' } });
                if (response.ok) this.receive((await response.json()).data);
            } catch {
                // Réseau coupé : le tableau garde le dernier état et réessaie.
            }
        },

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
    }));
});
