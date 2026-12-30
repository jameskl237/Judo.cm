/**
 * Lecteur du direct (VID-04). Ses commandes remplacent celles du navigateur : le plein écran agrandit l'image avec
 * le score posé dessus, alors que celui du navigateur ne garderait que l'image.
 */
document.addEventListener('alpine:init', () => {
    window.Alpine.data('player', () => ({
        paused: false,
        muted: true,
        failed: false,
        score: localStorage.getItem('direct.score') !== '0',
        full: false,
        onFull: null,
        // L'iPhone n'agrandit que l'image seule : la page prend alors tout l'écran elle-même.
        native: Boolean(document.documentElement.requestFullscreen),

        init() {
            this.sync();
            this.onFull = () => this.native && (this.full = document.fullscreenElement === this.$root);
            document.addEventListener('fullscreenchange', this.onFull);
        },

        destroy() {
            document.removeEventListener('fullscreenchange', this.onFull);
            document.documentElement.classList.remove('overflow-hidden');
        },

        get video() {
            return this.$root.querySelector('video');
        },

        sync() {
            if (this.video) [this.paused, this.muted] = [this.video.paused, this.video.muted];
        },

        toggle() {
            const { video } = this;
            if (!video.paused) return video.pause();
            // Un direct reprend au présent : sinon l'image prendrait du retard sur le score.
            if (!video.loop && video.seekable.length) video.currentTime = video.seekable.end(video.seekable.length - 1);
            video.play().catch(() => this.sync());
        },

        sound() {
            this.video.muted = !this.video.muted;
        },

        showScore() {
            this.score = !this.score;
            localStorage.setItem('direct.score', this.score ? '1' : '0');
        },

        enlarge() {
            if (this.native) return document.fullscreenElement ? document.exitFullscreen() : this.$root.requestFullscreen().catch(() => {});
            this.full = !this.full;
            document.documentElement.classList.toggle('overflow-hidden', this.full);
        },

        retry() {
            this.failed = false;
            this.video.load();
        },
    }));

    /** Le combat suivant s'affiche quand son appel se voit à l'image, pas avant. */
    window.Alpine.data('direct', (channel) => ({
        live: null,
        onCall: null,

        init() {
            this.onCall = () => setTimeout(() => this.$wire?.$refresh(), Number(this.$root.dataset.delay) * 1000 + 300);
            this.live = window.Echo?.channel(channel);
            for (const name of ['called', 'reopened']) this.live?.listen(`.contest.${name}`, this.onCall);
        },

        destroy() {
            for (const name of ['called', 'reopened']) this.live?.stopListening(`.contest.${name}`, this.onCall);
        },
    }));
});
