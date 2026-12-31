/** Accueil public. Le contenu marche sans la 3D, chargée ensuite et seulement si l'appareil la supporte. */
const $ = (selector) => document.querySelector(selector);
const still = matchMedia('(prefers-reduced-motion:reduce)').matches;
const root = document.documentElement;

// Mode clair ou sombre, gardé sur cet appareil.
const mode = $('#mode');
mode.setAttribute('aria-pressed', root.dataset.mode === 'dark');
mode.onclick = () => {
    const dark = root.dataset.mode !== 'dark';
    root.dataset.mode = dark ? 'dark' : 'light';
    mode.setAttribute('aria-pressed', dark);
    try {
        localStorage.setItem('judo-mode', root.dataset.mode);
    } catch {
        // Stockage refusé : le choix vaut pour cette visite.
    }
    dispatchEvent(new Event('judo-mode'));
};

// Écrans de l'application : celui du milieu fait face, les autres s'inclinent.
const rail = $('#rail');
const phones = [...document.querySelectorAll('.ph')];
let current = -1;
rail.style.position = 'relative';
const middle = (phone) => phone.offsetLeft + phone.offsetWidth / 2;
const place = (index) => middle(phones[index]) - rail.clientWidth / 2;
const tilt = () => {
    const center = rail.scrollLeft + rail.clientWidth / 2;
    const gaps = phones.map((phone) => (middle(phone) - center) / 324);
    if (!still) {
        phones.forEach((phone, i) => {
            const side = Math.max(-1, Math.min(1, gaps[i]));
            phone.firstElementChild.style.transform = `translateZ(${-150 * Math.abs(side)}px) rotateY(${side * -32}deg)`;
        });
    }
    const nearest = gaps.reduce((best, gap, i) => (Math.abs(gap) < Math.abs(gaps[best]) ? i : best), 0);
    if (nearest === current) return;
    current = nearest;
    $('#ct').textContent = phones[current].dataset.title;
    $('#cd').textContent = phones[current].dataset.text;
    $('#prev').disabled = current === 0;
    $('#next').disabled = current === phones.length - 1;
};
const go = (step) => rail.scrollTo({ left: place(Math.max(0, Math.min(phones.length - 1, current + step))), behavior: still ? 'auto' : 'smooth' });
rail.onscroll = () => requestAnimationFrame(tilt);
addEventListener('resize', () => requestAnimationFrame(tilt));
$('#prev').onclick = () => go(-1);
$('#next').onclick = () => go(1);
rail.onkeydown = (event) => {
    const step = { ArrowRight: 1, ArrowLeft: -1 }[event.key];
    if (!step) return;
    event.preventDefault();
    go(step);
};
rail.scrollLeft = place(2);
tilt();

// La 3D pèse lourd : jamais en économie de données, ni sans WebGL.
const supports3d = () => {
    if (navigator.connection?.saveData) return false;
    try {
        const context = document.createElement('canvas').getContext('webgl');
        context?.getExtension('WEBGL_lose_context')?.loseContext();
        return context !== null;
    } catch {
        return false;
    }
};
const flat = (error) => {
    root.classList.add('plat');
    console.warn('Accueil sans 3D', error);
};
if (supports3d()) {
    // La hauteur de la section est réservée tout de suite : la page ne saute pas quand la scène arrive.
    root.classList.remove('plat');
    import('./home/hero').catch((error) => console.warn('Accueil sans 3D', error));
    // Les deux judokas (1 Mo) ne sont demandés qu'à l'approche de leur section.
    const near = new IntersectionObserver(
        ([entry]) => {
            if (!entry.isIntersecting) return;
            near.disconnect();
            import('./home/throw').catch(flat);
        },
        { rootMargin: '1200px 0px' },
    );
    near.observe($('#academie'));
}
