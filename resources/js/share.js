/** Partage d'une vidéo, au début ou à un moment précis (VID-11) : « ?t=83 » la fait commencer à 1:23. */
document.addEventListener('alpine:init', () => {
    window.Alpine.data('share', ({ url, title }) => ({
        open: false,
        // Seconde affichée par l'image, relue à l'ouverture, à chaque pause et à chaque déplacement.
        at: 0,
        fromHere: false,
        copied: false,
        failed: false,
        canSend: Boolean(navigator.share),

        init() {
            const { video } = this;
            const start = Number(new URLSearchParams(window.location.search).get('t'));
            if (!video || !Number.isInteger(start) || start <= 0) return;
            // Un moment après la fin est ignoré : la vidéo commence au début.
            const seek = () => start < video.duration && (video.currentTime = start);
            if (video.readyState) seek();
            else video.addEventListener('loadedmetadata', seek, { once: true });
        },

        get video() {
            return this.$root.querySelector('video');
        },

        get link() {
            return this.fromHere && this.at ? `${url}?t=${this.at}` : url;
        },

        get clock() {
            return `${Math.floor(this.at / 60)}:${String(this.at % 60).padStart(2, '0')}`;
        },

        read() {
            this.at = Math.floor(this.video?.currentTime ?? 0);
            this.copied = false;
        },

        toggle() {
            this.open = !this.open;
            if (!this.open) return;
            this.read();
            this.fromHere = this.at > 0;
        },

        async copy() {
            const { field } = this.$refs;
            field.select();
            // Sans HTTPS ou sans permission, le navigateur n'offre que l'ancienne copie.
            const done = await navigator.clipboard?.writeText(this.link).then(() => true, () => false);
            this.copied = done || document.execCommand('copy');
            this.failed = !this.copied;
        },

        send() {
            // Fermer la fenêtre de partage du téléphone n'est pas une erreur.
            navigator.share({ title, url: this.link }).catch(() => {});
        },
    }));
});
