/*
 * Animations pilotées en JavaScript (le reste est en CSS, dans styles/animations.css) :
 * - l'apparition au défilement : les éléments encore sous l'écran reçoivent data-reveal,
 *   puis .is-visible quand ils entrent dans la fenêtre (en cascade pour les grilles) ;
 *   ceux déjà visibles au chargement ne sont jamais cachés, donc pas de clignotement ;
 * - les compteurs : un nombre [data-compteur] défile de 0 jusqu'à sa vraie valeur.
 * Sans JavaScript, ou si l'utilisateur réduit les mouvements, tout reste affiché tel quel.
 */

const CIBLES = [
    '.v-titre-section',
    '.v-assortiment-trait',
    '.v-assortiment-griffe',
    '.v-onglets',
    '.v-etagere > *',
    '.v-rayons > *',
    '.v-assortiment-pied',
    '.catalog-grid > *',
    '.stat-strip',
    '.app-grid > [class*="col"]',
    '.reco-card',
].join(', ');

const mouvementsReduits = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

function revelerAuDefilement() {
    if (!('IntersectionObserver' in window)) return;

    const observateur = new IntersectionObserver((entrees) => {
        entrees.forEach((entree) => {
            if (!entree.isIntersecting) return;
            const el = entree.target;
            el.classList.add('is-visible');
            observateur.unobserve(el);
            // Une fois arrivé, l'élément redevient normal (ses propres survols reprennent la main).
            const delai = Number.parseInt(el.style.getPropertyValue('--reveal-delay'), 10) || 0;
            setTimeout(() => el.removeAttribute('data-reveal'), 800 + delai);
        });
    }, {rootMargin: '0px 0px -8% 0px', threshold: 0.08});

    const rangs = new Map();
    const bas = window.innerHeight;

    document.querySelectorAll(CIBLES).forEach((el) => {
        if (el.hasAttribute('data-reveal') || el.classList.contains('is-visible') || el.closest('[data-reveal]')) return;
        // Déjà à l'écran (ou dans un onglet caché) : on ne cache rien, on marque juste comme vu.
        const boite = el.getBoundingClientRect();
        if (boite.height === 0 || boite.top < bas) {
            el.classList.add('is-visible');
            return;
        }
        // Les éléments d'une même grille apparaissent l'un après l'autre.
        const rang = rangs.get(el.parentElement) ?? 0;
        rangs.set(el.parentElement, rang + 1);
        el.style.setProperty('--reveal-delay', `${Math.min(rang % 8, 7) * 70}ms`);
        el.setAttribute('data-reveal', '');
        observateur.observe(el);
    });
}

/*
 * Une rangée qui défile de côté (« À la une ») : ses cartes hors champ ne croisent jamais la fenêtre,
 * donc on surveille la rangée entière et on fait apparaître toutes ses cartes en cascade.
 */
const RANGEES = ['.v-une-piste'];

function revelerLesRangees() {
    if (!('IntersectionObserver' in window)) return;
    const bas = window.innerHeight;
    const observateur = new IntersectionObserver((entrees) => {
        entrees.forEach((entree) => {
            if (!entree.isIntersecting) return;
            observateur.unobserve(entree.target);
            [...entree.target.children].forEach((enfant, i) => {
                enfant.classList.add('is-visible');
                setTimeout(() => enfant.removeAttribute('data-reveal'), 800 + i * 90);
            });
        });
    }, {threshold: 0.15});

    document.querySelectorAll(RANGEES.join(', ')).forEach((rangee) => {
        if (rangee.dataset.revele) return;
        rangee.dataset.revele = '1';
        if (rangee.getBoundingClientRect().top < bas) return;   // déjà à l'écran : rien à cacher
        [...rangee.children].forEach((enfant, i) => {
            enfant.style.setProperty('--reveal-delay', `${Math.min(i, 7) * 90}ms`);
            enfant.setAttribute('data-reveal', '');
        });
        observateur.observe(rangee);
    });
}

function compter(el) {
    const cible = Number.parseInt(el.dataset.compteur, 10);
    if (!Number.isFinite(cible) || cible <= 0 || el.dataset.compte) return;
    el.dataset.compte = '1';
    const duree = Math.min(1600, 600 + cible * 12);
    const debut = performance.now();
    const pas = (maintenant) => {
        const t = Math.min(1, (maintenant - debut) / duree);
        const adouci = 1 - (1 - t) ** 3;
        el.textContent = String(Math.round(cible * adouci));
        if (t < 1) requestAnimationFrame(pas);
    };
    el.textContent = '0';
    requestAnimationFrame(pas);
}

function animerLesCompteurs() {
    const compteurs = document.querySelectorAll('[data-compteur]');
    if (!compteurs.length) return;
    if (!('IntersectionObserver' in window)) return;
    const observateur = new IntersectionObserver((entrees) => {
        entrees.forEach((entree) => {
            if (!entree.isIntersecting) return;
            compter(entree.target);
            observateur.unobserve(entree.target);
        });
    }, {threshold: 0.6});
    compteurs.forEach((el) => observateur.observe(el));
}

function initialiser() {
    if (mouvementsReduits()) return;
    revelerLesRangees();
    revelerAuDefilement();
    animerLesCompteurs();
}

// Les onglets de l'Assortiment : le contenu d'un onglet ouvert apparaît en cascade.
document.addEventListener('shown.bs.tab', (evenement) => {
    if (mouvementsReduits()) return;
    const panneau = document.querySelector(evenement.target.dataset.bsTarget || '');
    panneau?.querySelectorAll('.v-etagere > *, .v-rayons > *').forEach((el, i) => {
        el.removeAttribute('data-reveal');
        el.classList.remove('is-visible');
        el.style.setProperty('--reveal-delay', `${Math.min(i, 7) * 60}ms`);
        el.setAttribute('data-reveal', '');
        requestAnimationFrame(() => requestAnimationFrame(() => el.classList.add('is-visible')));
        setTimeout(() => el.removeAttribute('data-reveal'), 900 + i * 60);
    });
});

// Avant la mise en cache par Turbo : on remet tout en place, la page revenue s'affiche d'un coup.
document.addEventListener('turbo:before-cache', () => {
    document.querySelectorAll('[data-reveal]').forEach((el) => { el.classList.add('is-visible'); el.removeAttribute('data-reveal'); });
    document.querySelectorAll('[data-compteur]').forEach((el) => { el.textContent = el.dataset.compteur; });
});

document.addEventListener('turbo:load', initialiser);
