/*
 * La mascotte de l'assistant (components/_mascotte.html.twig).
 * Un clic ouvre la petite fenêtre ; l'assistant y est chargé dans un cadre (/assistant?w=1)
 * seulement à la première ouverture. La fenêtre et la discussion ouvertes sont retenues pour
 * l'onglet du navigateur (sessionStorage) : elles restent en place d'une page à l'autre.
 */
const CLE_OUVERTE = 'mascotte.ouverte';
const CLE_URL = 'mascotte.url';

const lire = (cle) => { try { return sessionStorage.getItem(cle); } catch (e) { return null; } };
const ecrire = (cle, valeur) => { try { sessionStorage.setItem(cle, valeur); } catch (e) { /* navigation privée */ } };

// Les éléments déjà branchés (pas d'attribut : une page restaurée du cache de Turbo est une copie à rebrancher).
const branches = new WeakSet();

function initialiser() {
    const racine = document.getElementById('mascotte');
    if (!racine || branches.has(racine)) return;
    branches.add(racine);

    const fenetre = racine.querySelector('.mascotte-fenetre');
    const cadre = racine.querySelector('.mascotte-cadre');
    const bouton = racine.querySelector('.mascotte-bouton');
    const agrandir = racine.querySelector('[data-mascotte-agrandir]');

    // « Ouvrir en grand » ouvre la même discussion en pleine page.
    const suivre = (url) => {
        const u = new URL(url, location.origin);
        u.searchParams.delete('maj');
        ecrire(CLE_URL, u.pathname + u.search);
        u.searchParams.delete('w');
        agrandir.href = u.pathname + u.search;
    };

    const ouvrir = () => {
        if (!cadre.getAttribute('src')) {
            const url = lire(CLE_URL) || racine.dataset.src;
            cadre.src = url;
            suivre(url);
        }
        fenetre.hidden = false;
        racine.classList.add('is-open');
        bouton.setAttribute('aria-expanded', 'true');
        racine.querySelector('.mascotte-badge')?.remove();
        ecrire(CLE_OUVERTE, '1');
    };

    const fermer = () => {
        fenetre.hidden = true;
        racine.classList.remove('is-open');
        bouton.setAttribute('aria-expanded', 'false');
        ecrire(CLE_OUVERTE, '0');
        bouton.focus();
    };

    bouton.addEventListener('click', () => (fenetre.hidden ? ouvrir() : fermer()));
    racine.querySelector('[data-mascotte-fermer]').addEventListener('click', fermer);
    agrandir.addEventListener('click', () => ecrire(CLE_OUVERTE, '0'));   // en pleine page, la petite fenêtre se referme
    racine.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !fenetre.hidden) fermer(); });

    // Le cadre annonce chaque page qu'il affiche (layouts/widget.html.twig).
    window.addEventListener('message', (e) => {
        if (racine.isConnected && e.origin === location.origin && e.source === cadre.contentWindow && typeof e.data?.mascotte === 'string') {
            suivre(e.data.mascotte);
        }
    });

    if (lire(CLE_OUVERTE) === '1') ouvrir();
}

document.addEventListener('DOMContentLoaded', initialiser);
document.addEventListener('turbo:load', initialiser);
initialiser();
