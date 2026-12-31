/**
 * Caméra de l'appareil (VID-01) : l'image part du navigateur vers le serveur vidéo, par WebRTC (protocole WHIP).
 * Une coupure du réseau se répare seule tant que la personne n'a pas arrêté le direct.
 */
const VIDEO = { width: { ideal: 1280 }, height: { ideal: 720 }, frameRate: { ideal: 30 } };
const BITRATE = 2_500_000;
const RETRY = 3000;
const wait = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

document.addEventListener('alpine:init', () => {
    window.Alpine.data('camera', ({ texts }) => {
        // Hors de l'état : Alpine enveloppe ses valeurs, et le navigateur refuse une caméra enveloppée.
        let media = null;
        let peer = null;
        let session = null;
        let access = null;
        let lock = null;
        let attempt = 0;

        return {
            state: 'off',
            error: '',
            devices: [],
            device: '',
            sound: true,
            portrait: false,
            onLeave: null,
            onVisible: null,

            init() {
                if (!window.isSecureContext || !navigator.mediaDevices?.getUserMedia) this.error = texts.insecure;
                else if (!window.RTCPeerConnection) this.error = texts.unsupported;
                this.onLeave = (event) => this.sending && event.preventDefault();
                this.onVisible = () => document.visibilityState === 'visible' && this.sending && this.awake();
                window.addEventListener('beforeunload', this.onLeave);
                document.addEventListener('visibilitychange', this.onVisible);
            },

            destroy() {
                window.removeEventListener('beforeunload', this.onLeave);
                document.removeEventListener('visibilitychange', this.onVisible);
                this.stop();
                this.release();
            },

            get sending() {
                return ['connecting', 'live', 'lost'].includes(this.state);
            },

            release() {
                media?.getTracks().forEach((track) => track.stop());
                media = null;
            },

            /** Allume la caméra, ou passe à une autre sans couper le direct. */
            async turnOn(id = '') {
                this.error = '';
                const video = { ...VIDEO, ...(id ? { deviceId: { exact: id } } : { facingMode: { ideal: 'environment' } }) };
                // Un téléphone n'ouvre qu'une caméra à la fois.
                media?.getVideoTracks().forEach((track) => track.stop());
                try {
                    const fresh = await this.capture(video);
                    media?.getAudioTracks().forEach((track) => track.stop());
                    media = fresh;
                } catch (error) {
                    this.error = { NotAllowedError: texts.denied, NotReadableError: texts.busy }[error.name] ?? texts.missing;
                    return;
                }
                const [track] = media.getVideoTracks();
                track.contentHint = 'motion';
                track.addEventListener('ended', () => { if (media?.getVideoTracks()[0] === track) this.error = texts.unplugged; });
                media.getAudioTracks().forEach((audio) => { audio.enabled = this.sound; });
                this.$refs.preview.srcObject = media;
                this.$refs.preview.play().catch(() => {});
                this.device = track.getSettings().deviceId ?? id;
                this.devices = (await navigator.mediaDevices.enumerateDevices()).filter((row) => row.kind === 'videoinput')
                    .map((row, index) => ({ id: row.deviceId, label: row.label || `${texts.camera} ${index + 1}` }));
                for (const sender of peer?.getSenders() ?? []) {
                    const next = media.getTracks().find((row) => row.kind === sender.track?.kind);
                    if (next) await sender.replaceTrack(next);
                }
                if (this.state === 'off') this.state = 'ready';
            },

            /** Sans micro, ou s'il est refusé, le direct part sans son. */
            async capture(video) {
                try {
                    return await navigator.mediaDevices.getUserMedia({ video, audio: true });
                } catch {
                    return navigator.mediaDevices.getUserMedia({ video, audio: false });
                }
            },

            toggleSound() {
                this.sound = !this.sound;
                media?.getAudioTracks().forEach((track) => { track.enabled = this.sound; });
            },

            measure() {
                const { videoWidth, videoHeight } = this.$refs.preview;
                this.portrait = videoHeight > videoWidth;
            },

            async start() {
                this.error = '';
                this.state = 'connecting';
                const mine = ++attempt;
                try {
                    access = await this.$wire.start();
                    // Refusé : la page affiche la raison.
                    if (!access) return this.stop();
                    if (mine === attempt) await this.publish(mine);
                } catch (error) {
                    if (mine !== attempt) return;
                    console.warn(error);
                    this.stop();
                    this.error = error.message === 'codec' ? texts.unsupported : texts.failed;
                }
            },

            async publish(mine) {
                this.hangUp();
                const link = new RTCPeerConnection();
                peer = link;
                for (const track of media.getTracks()) {
                    const transceiver = link.addTransceiver(track, { direction: 'sendonly', streams: [media], ...(track.kind === 'video' ? { sendEncodings: [{ maxBitrate: BITRATE }] } : {}) });
                    if (track.kind !== 'video') continue;
                    // Le seul format que tous les téléphones savent relire, en direct comme dans les vidéos des combats.
                    const codecs = (RTCRtpSender.getCapabilities('video')?.codecs ?? []).filter((codec) => /h264|rtx/i.test(codec.mimeType));
                    if (!codecs.some((codec) => /h264/i.test(codec.mimeType))) throw new Error('codec');
                    transceiver.setCodecPreferences?.(codecs);
                }
                link.addEventListener('connectionstatechange', () => {
                    if (peer !== link || mine !== attempt) return;
                    if (link.connectionState === 'connected') {
                        this.state = 'live';
                        this.awake();
                    } else if (['failed', 'disconnected'].includes(link.connectionState)) this.reconnect(mine);
                });
                await link.setLocalDescription(await link.createOffer());
                await Promise.race([wait(2000), new Promise((resolve) => {
                    const check = () => link.iceGatheringState === 'complete' && resolve();
                    link.addEventListener('icegatheringstatechange', check);
                    check();
                })]);
                const response = await fetch(access.url, { method: 'POST', headers: { 'Content-Type': 'application/sdp', Authorization: access.authorization }, body: link.localDescription.sdp });
                if (!response.ok) throw new Error('refused');
                const location = response.headers.get('Location');
                const opened = location ? `${access.url}/${location.split('/').pop()}` : null;
                const answer = await response.text();
                if (peer !== link || mine !== attempt) return this.forget(opened);
                session = opened;
                // Un réseau faible baisse le nombre d'images, pas leur taille : l'enregistrement garde un seul format.
                const picture = link.getSenders().find((sender) => sender.track?.kind === 'video');
                const settings = picture.getParameters();
                settings.degradationPreference = 'maintain-resolution';
                await picture.setParameters(settings).catch(() => {});
                await link.setRemoteDescription({ type: 'answer', sdp: answer });
                // Le réseau peut laisser passer la demande et bloquer l'image.
                setTimeout(() => { if (peer === link && mine === attempt && link.connectionState !== 'connected') this.reconnect(mine); }, 12000);
            },

            async reconnect(mine) {
                if (this.state === 'lost') return;
                this.state = 'lost';
                while (mine === attempt && this.state === 'lost') {
                    try {
                        await this.publish(mine);
                        for (let i = 0; i < 20 && mine === attempt && this.state === 'lost'; i++) await wait(500);
                    } catch {
                        // Le réseau n'est pas revenu, ou le serveur attend encore la fin de l'ancien envoi.
                    }
                    if (mine === attempt && this.state === 'lost') await wait(RETRY);
                }
            },

            stop() {
                attempt++;
                this.hangUp();
                lock?.release().catch(() => {});
                lock = null;
                this.state = media ? 'ready' : 'off';
            },

            hangUp() {
                const old = peer;
                peer = null;
                this.forget(session);
                old?.close();
                session = null;
            },

            /** Libère le tatami tout de suite, sans attendre que le serveur remarque le silence. */
            forget(url) {
                if (url) fetch(url, { method: 'DELETE', headers: { Authorization: access.authorization }, keepalive: true }).catch(() => {});
            },

            /** L'écran éteint couperait la caméra. */
            async awake() {
                lock = (await navigator.wakeLock?.request('screen').catch(() => null)) ?? null;
            },
        };
    });
});
