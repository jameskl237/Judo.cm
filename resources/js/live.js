import { clockText, holdSeconds } from './clock';

/** Tous les téléphones ne demandent pas au même instant. */
const spread = Math.random() * 1500;
const asked = {};

/** Le score sur l'image et celui de la page ne font qu'une demande. */
const load = (url) => {
    if (!asked[url] || performance.now() - asked[url].at > 300) {
        asked[url] = {
            at: performance.now(),
            answer: fetch(url, { headers: { Accept: 'application/json' } })
                .then((response) => (response.ok ? response.json() : null))
                // Réseau coupé : la page garde le dernier score.
                .catch(() => null),
        };
    }
    return asked[url].answer;
};

/**
 * Score d'un combat en cours, sur les téléphones du public (CMP-20) : il écoute le pupitre et ne redemande l'état qu'à la fin d'un temps.
 * delay : millisecondes de retard de l'image du direct ; le score attend autant (VID-04). L'adresse donne déjà l'état avec ce retard.
 */
document.addEventListener('alpine:init', () => {
    window.Alpine.data('live', ({ url, contest, channel, state, delay = 0 }) => ({
        state,
        now: performance.now(),
        received: performance.now(),
        late: new Set(),
        // Déclarés ici : dans une page qui en contient deux, Alpine les partagerait sinon par leur parent.
        ticker: null,
        poller: null,
        alarm: null,
        live: null,
        onUpdate: null,

        init() {
            this.receive(state);
            this.ticker = setInterval(() => (this.now = performance.now()), 250);
            this.onUpdate = (update) => update.contest_id === contest && this.wait(() => this.receive(update));
            this.live = window.Echo?.channel(channel);
            for (const name of ['clock', 'score', 'ended', 'reopened']) this.live?.listen(`.contest.${name}`, this.onUpdate);
            if (delay) {
                // Ce qui s'est passé juste avant l'ouverture de la page n'arrivera pas par le temps réel.
                this.poller = setInterval(() => this.refresh(), 2000);
                this.wait(() => {
                    clearInterval(this.poller);
                    this.poller = setInterval(() => this.refresh(), 10000);
                });
            }
        },

        destroy() {
            clearInterval(this.ticker);
            clearInterval(this.poller);
            clearTimeout(this.alarm);
            this.late.forEach(clearTimeout);
            for (const name of ['clock', 'score', 'ended', 'reopened']) this.live?.stopListening(`.contest.${name}`, this.onUpdate);
        },

        wait(action) {
            if (!delay) return action();
            const timer = setTimeout(() => {
                this.late.delete(timer);
                action();
            }, delay);
            this.late.add(timer);
        },

        receive(next) {
            // Une réponse en retard ne remplace pas une plus récente.
            if (next.sequence < this.state.sequence) return;
            this.state = next;
            this.received = this.now = performance.now();
            clearTimeout(this.alarm);
            if (next.next_ms !== null) this.alarm = setTimeout(() => this.refresh(), next.next_ms + 100 + spread);
        },

        async refresh() {
            const answer = await load(url);
            if (answer) this.receive(answer.data);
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
