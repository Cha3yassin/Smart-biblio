/*
 * Point d'entrée de l'application : design « Modern Library Glass » (Bootstrap 5.3).
 * Tout est servi en local par AssetMapper : aucune dépendance à un CDN.
 */
import '@fontsource-variable/inter/index.css';
import '@fontsource-variable/playfair-display/index.css';
import 'bootstrap/dist/css/bootstrap.min.css';
import 'bootstrap-icons/font/bootstrap-icons.min.css';
import './styles/design-system.css';
import './styles/layout.css';
import './styles/components.css';
import './styles/pages.css';
import './styles/catalog.css';
import './styles/chat.css';
import './styles/mascotte.css';
// L'application en « cadre et feuille » : après les composants, avant la vitrine.
import './styles/app-sheet.css';
// La vitrine (page d'accueil) : en-tête horizontal, hero crème et sauge, sections.
import './styles/vitrine-header.css';
import './styles/vitrine-hero.css';
import './styles/vitrine-sections.css';
// Les animations (entrées, apparition au défilement, survols), toujours en dernier.
import './styles/animations.css';

import { Offcanvas } from 'bootstrap';
import './stimulus_bootstrap.js';
// Graphiques SVG sans dépendance (expose window.Charts), dessinés dans la palette via les variables CSS.
import './js/charts.js';
// La mascotte de l'assistant, en bas à droite de chaque page.
import './js/mascotte.js';
// Apparition au défilement et compteurs.
import './js/animations.js';

/*
 * Turbo garde les pages en cache : on referme le menu mobile avant la mise en cache,
 * sinon la page suivante s'ouvrirait avec un panneau et un fond gris restés ouverts.
 */
document.addEventListener('turbo:before-cache', () => {
    document.querySelectorAll('.offcanvas.show').forEach((el) => Offcanvas.getInstance(el)?.hide());
    document.querySelectorAll('.offcanvas-backdrop').forEach((el) => el.remove());
    document.body.classList.remove('modal-open');
    document.body.style.removeProperty('overflow');
});
