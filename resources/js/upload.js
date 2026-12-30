/** Envoi d'une vidéo par morceaux (VID-08) : après une coupure du réseau, il reprend où il s'est arrêté. */
const WAIT = 3000;

document.addEventListener('alpine:init', () => {
    window.Alpine.data('videoUpload', ({ start, append, token, failure }) => ({
        contest: '',
        file: null,
        sent: 0,
        busy: false,
        waiting: false,
        error: '',
        stopped: false,

        init() {
            this.leave = (event) => this.busy && event.preventDefault();
            window.addEventListener('beforeunload', this.leave);
        },

        destroy() {
            this.stopped = true;
            window.removeEventListener('beforeunload', this.leave);
        },

        get percent() {
            return this.file ? Math.floor((this.sent / this.file.size) * 100) : 0;
        },

        choose(file) {
            [this.file, this.sent, this.error] = [file ?? null, 0, ''];
        },

        async send() {
            [this.busy, this.stopped, this.error] = [true, false, ''];
            try {
                const { id, received, chunk } = await this.post(start.replace('CONTEST', this.contest), JSON.stringify({ name: this.file.name, size: this.file.size }), 'application/json');
                this.sent = received;
                let video = null;
                while (!video && !this.stopped) {
                    const part = this.file.slice(this.sent, this.sent + chunk);
                    const answer = await this.post(`${append.replace('UPLOAD', id)}?offset=${this.sent}`, part, 'application/octet-stream');
                    [this.sent, video] = [answer.received, answer.video];
                }
                this.busy = false;
                if (video) window.location.assign(video.url);
            } catch (error) {
                this.busy = false;
                if (!this.stopped) this.error = error.message || failure;
            }
        },

        stop() {
            this.stopped = true;
        },

        /** Réseau coupé ou serveur occupé : on réessaie. Un refus s'affiche. */
        async post(url, body, type) {
            while (!this.stopped) {
                let response = null;
                try {
                    response = await fetch(url, { method: 'POST', headers: { Accept: 'application/json', 'Content-Type': type, 'X-CSRF-TOKEN': token }, body });
                } catch {
                    // Réseau coupé.
                }
                this.waiting = !response || response.status === 429;
                if (response?.ok) return (await response.json()).data;
                if (!this.waiting) {
                    const answer = await response.json().catch(() => ({}));
                    throw new Error(Object.values(answer.errors ?? {})[0]?.[0] ?? ([401, 419, 500].includes(response.status) ? failure : answer.message));
                }
                await new Promise((resolve) => setTimeout(resolve, WAIT));
            }
            this.waiting = false;
            throw new Error(failure);
        },
    }));
});
