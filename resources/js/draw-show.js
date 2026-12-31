/** Tirage animé (CMP-05) : les noms défilent, puis chacun prend la place que le tirage publié lui a donnée. */
document.addEventListener('alpine:init', () => {
    window.Alpine.data('drawShow', ({ order, chain }) => ({
        order,
        stage: 'ready',
        index: 0,
        placed: {},
        latest: '',
        name: '',
        landed: false,
        paused: false,
        quiet: false,

        init() {
            // Un petit tirage prend son temps ; un grand tient en une minute et demie environ.
            this.pace = Math.min(3400, Math.max(1100, 60000 / order.length));
            this.calm = matchMedia('(prefers-reduced-motion: reduce)').matches;
            if (chain) this.wait(4000, () => this.start());
        },

        destroy() {
            clearTimeout(this.timer);
            clearTimeout(this.rest);
        },

        wait(delay, then) {
            clearTimeout(this.timer);
            this.timer = setTimeout(then, delay);
        },

        get current() {
            return this.order[this.index];
        },

        start() {
            this.stage = 'drawing';
            this.paused = false;
            this.stir();
            this.draw();
        },

        draw() {
            this.landed = false;
            const names = this.order.slice(this.index).map((row) => row.name);
            if (this.calm || names.length === 1) return this.land();
            const end = performance.now() + this.pace * 0.5;
            const spin = (delay) => {
                // Jamais deux fois le même nom de suite : on voit que ça tourne.
                const others = names.filter((name) => name !== this.name);
                this.name = others[Math.floor(Math.random() * others.length)] ?? names[0];
                this.wait(delay, () => (performance.now() < end ? spin(delay * 1.14) : this.land()));
            };
            spin(45);
        },

        land() {
            this.name = this.current.name;
            this.landed = true;
            this.wait(this.pace * 0.16, () => {
                this.place(this.current.id);
                this.wait(this.pace * 0.34, () => this.forward());
            });
        },

        place(id) {
            this.placed[id] = true;
            this.latest = id;
            const slot = this.$root.querySelector(`[data-slot="${id}"]`);
            slot?.scrollIntoView({ block: 'nearest', behavior: this.calm ? 'auto' : 'smooth' });
        },

        forward() {
            if (this.index + 1 >= this.order.length) return this.finish();
            this.index++;
            this.draw();
        },

        finish() {
            clearTimeout(this.timer);
            for (const { id } of this.order) this.placed[id] = true;
            this.latest = '';
            this.stage = 'done';
            this.quiet = false;
            if (chain) this.wait(12000, () => this.$wire.next());
        },

        /** Espace : lancer, mettre en pause, reprendre. */
        toggle() {
            if (this.stage === 'ready') return this.start();
            if (this.stage !== 'drawing') return;
            this.paused = !this.paused;
            this.stir();
            if (!this.paused) return this.placed[this.current.id] ? this.forward() : this.draw();
            clearTimeout(this.timer);
        },

        /** Flèche droite : place cet athlète tout de suite. */
        skip() {
            if (this.stage !== 'drawing') return;
            this.place(this.current.id);
            this.paused = false;
            this.forward();
        },

        key(event) {
            if (event.ctrlKey || event.metaKey || event.altKey || event.target.closest?.('details, a')) return;
            const action = { ' ': 'toggle', ArrowRight: 'skip' }[event.key];
            if (!action) return;
            event.preventDefault();
            this[action]();
        },

        /** Les commandes s'effacent pendant le tirage, tant que la souris ne bouge pas. */
        stir() {
            this.quiet = false;
            clearTimeout(this.rest);
            this.rest = setTimeout(() => (this.quiet = this.stage === 'drawing' && !this.paused), 2500);
        },
    }));
});
