import './welcome/welcome.css';
import './reservation/reservation.css';

const root = document.getElementById('reservation');
if (root) {
    const welcome = document.querySelector('[data-welcome]');

    // La scène 3D (three.js) n'est chargée qu'à la demande : l'accueil animé
    // s'affiche instantanément, le 3D monte au clic sur « Réserver une table ».
    const start = () => import('./reservation/app.js')
        .then(({ mountReservation }) => mountReservation(root, { apiBase: root.dataset.apiBase }))
        .catch((error) => { console.error('Chargement de la scène 3D impossible :', error); });

    if (welcome) {
        // Lien « #reserver » (bouton de la page Carte) : l'accueil est sauté.
        const requested = location.hash === '#reserver';
        let started = false;
        const begin = () => {
            if (started) return;
            started = true;
            welcome.classList.add('leaving');
            window.setTimeout(() => welcome.remove(), 700);
            root.setAttribute('tabindex', '-1');
            root.focus({ preventScroll: true });
            start();
        };

        if (requested) {
            begin();
        } else {
            const reserveButton = welcome.querySelector('[data-welcome-reserve]');
            reserveButton?.addEventListener('click', begin);
        }
    } else {
        start();
    }
}
