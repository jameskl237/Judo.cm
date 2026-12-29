import { clockText, holdSeconds } from './clock';

/** Score d'un combat en cours, sur les téléphones du public (CMP-20) : il écoute le pupitre et ne redemande l'état qu'à la fin d'un temps. */
document.addEventListener('alpine:init', () => {
    window.Alpine.data('live', ({ url, contest, channel, state }) => ({
        state,
        now: performance.now(),
        received: performance.now(),

        init() {
            this.receive(state);
            this.ticker = setInterval(() => (this.now = performance.now()), 250);
            this.onUpdate = (update) => update.contest_id === contest && this.receive(update);
            this.live = window.Echo?.channel(channel);
            for (const name of ['clock', 'score', 'ended', 'reopened']) this.live?.listen(`.contest.${name}`, this.onUpdate);
        },

        destroy() {
            clearInterval(this.ticker);
            clearTimeout(this.alarm);
            for (const name of ['clock', 'score', 'ended', 'reopened']) this.live?.stopListening(`.contest.${name}`, this.onUpdate);
        },

        receive(next) {
            // Une réponse en retard ne remplace pas une plus récente.
            if (next.sequence < this.state.sequence) return;
            this.state = next;
            this.received = this.now = performance.now();
            clearTimeout(this.alarm);
            // Tous les téléphones ne demandent pas au même instant.
            if (next.next_ms !== null) this.alarm = setTimeout(() => this.refresh(), next.next_ms + 100 + Math.random() * 1500);
        },

        async refresh() {
            try {
                const response = await fetch(url, { headers: { Accept: 'application/json' } });
                if (response.ok) this.receive((await response.json()).data);
            } catch {
                // Réseau coupé : la page garde le dernier score.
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
    }));
});
