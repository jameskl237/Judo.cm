const IPPON = 3600;
const WINNER = 4200;

/**
 * Animation du vainqueur, sur le pupitre et le tableau. Victoire par ippon : IPPON, puis WINNER ; autre victoire : WINNER.
 * Elle part dès que les règles donnent le vainqueur, avant la validation, et s'arrête net si l'opérateur annule.
 */
export const victory = () => ({
    stage: '',
    victor: '',

    celebrate(state, already = false) {
        const winner = state.end?.winner ?? '';
        const key = winner && `${winner} ${state.end.reason}`;
        if (key === this.victor) return;
        this.victor = key;
        clearTimeout(this.scene);
        this.stage = '';
        if (!winner) return;
        // Page ouverte après la fin : le résultat, sans rejouer l'animation.
        if (already) this.stage = 'done';
        // Deux waza-ari valent ippon : l'arbitre annonce « waza-ari awasete ippon ».
        else if (['ippon', 'two_waza_ari'].includes(state.end.reason)) this.play('ippon', IPPON, () => this.play('winner', WINNER));
        else this.play('winner', WINNER);
    },

    play(stage, duration, then = () => (this.stage = 'done')) {
        this.stage = stage;
        this.scene = setTimeout(then, duration);
    },

    showing(side, stage) {
        return this.stage === stage && this.victor.startsWith(`${side} `);
    },

    /** Réduit un nom trop long pour sa place, sans jamais le couper. */
    fit(element) {
        const adjust = () => {
            element.style.fontSize = '';
            const room = element.parentElement.clientWidth - element.offsetLeft + element.parentElement.offsetLeft;
            if (element.scrollWidth > room) element.style.fontSize = `${Math.max(0.35, room / element.scrollWidth)}em`;
        };
        document.fonts.ready.then(adjust);
        window.addEventListener('resize', adjust);
    },
});
