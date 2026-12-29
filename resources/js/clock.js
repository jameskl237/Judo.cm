/** Le temps à afficher, calculé depuis la dernière réponse du serveur : pupitre et tableau montrent la même chose. */
export const clockText = (state, since) => {
    const elapsed = state.clock_ms + since;
    // Golden score : le temps monte, sans limite.
    const seconds = state.golden ? Math.floor(elapsed / 1000) : Math.ceil(Math.max(0, state.duration_ms - elapsed) / 1000);
    return `${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, '0')}`;
};

export const holdSeconds = (state, since) => (state.osaekomi ? Math.floor((state.osaekomi.ms + since) / 1000) : null);

/** Jauge d'immobilisation, de 0 à 1 : la bande est remplie à la durée de l'ippon. */
export const holdShare = (state, since) => (state.osaekomi ? Math.min(1, (state.osaekomi.ms + since) / state.hold_ms) : 0);
