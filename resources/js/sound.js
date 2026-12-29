/**
 * Signaux sonores (CMP-18), fabriqués par le navigateur : aucun fichier à charger, ils marchent sans réseau.
 * Fin du temps : une longue corne grave. Fin d'immobilisation : deux coups aigus.
 */
const SIGNALS = {
    time: [{ from: 0, length: 1.5, type: 'sawtooth', notes: [220, 277, 330] }],
    hold: [0, 0.32].map((from) => ({ from, length: 0.24, type: 'square', notes: [880, 1320] })),
};
/** Au-delà, un signal reçu en retard (réseau coupé, page en veille) tromperait la salle : il reste muet. */
const LATE = 3000;

let context = null;

const start = async () => {
    try {
        if (!context) {
            context = new AudioContext();
            context.onstatechange = () => (window.Alpine.store('sound').ready = context.state === 'running');
        }
        if (context.state !== 'running') await context.resume();
        window.Alpine.store('sound').ready = context.state === 'running';
    } catch {
        // Pas de sortie audio : l'écran continue sans son.
    }
};

const sound = (type) => {
    if (context?.state !== 'running') return;
    const output = context.createDynamicsCompressor();
    output.connect(context.destination);
    for (const { from, length, type: wave, notes } of SIGNALS[type]) {
        const [begin, end] = [context.currentTime + from, context.currentTime + from + length];
        const volume = context.createGain();
        volume.gain.setValueAtTime(0, begin);
        volume.gain.linearRampToValueAtTime(0.6 / notes.length, begin + 0.01);
        volume.gain.setValueAtTime(0.6 / notes.length, end - 0.05);
        volume.gain.linearRampToValueAtTime(0, end);
        volume.connect(output);
        for (const note of notes) {
            const oscillator = context.createOscillator();
            oscillator.type = wave;
            oscillator.frequency.value = note;
            oscillator.connect(volume);
            oscillator.start(begin);
            oscillator.stop(end);
        }
    }
};

/** Le choix de cet écran, gardé dans ce navigateur. Le pupitre sonne au départ, pas le tableau : sur un même ordinateur, le son serait doublé. */
export const registerSound = (screen, on) => {
    const saved = localStorage.getItem(`sound.${screen}`);
    window.Alpine.store('sound', {
        on: saved === null ? on : saved === '1',
        ready: false,

        /** Le navigateur ne laisse sonner une page qu'après un clic ou une touche. */
        get live() {
            return this.on && this.ready;
        },

        async toggle() {
            this.on = !this.live;
            localStorage.setItem(`sound.${screen}`, this.on ? '1' : '0');
            if (!this.on) return;
            await start();
            // Pour régler le volume avant le combat.
            sound('hold');
        },

        play(type) {
            if (this.on) sound(type);
        },
    });
    for (const event of ['pointerdown', 'keydown']) {
        window.addEventListener(event, ({ target }) => window.Alpine.store('sound').on && !target.closest?.('[data-sound]') && start());
    }
};

/** Joue une seule fois chaque signal : à l'instant annoncé par le serveur, ou dès qu'il le confirme. */
export const signals = () => ({
    heard: 0,

    listen({ signal, due }, first = false) {
        clearTimeout(this.bell);
        if (signal && signal.at > this.heard) {
            this.heard = signal.at;
            if (!first && signal.ago < LATE) window.Alpine.store('sound').play(signal.type);
        }
        if (!due) return;
        this.bell = setTimeout(() => {
            // Une action est en route : le serveur dira si elle est arrivée avant la fin.
            if (this.pending > 0 || due.at <= this.heard) return;
            this.heard = due.at;
            window.Alpine.store('sound').play(due.type);
        }, due.in);
    },
});
