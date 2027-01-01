// Sélecteur de thème : bascule html[data-theme] entre « dark » (défaut) et
// « light », persisté dans localStorage. Le thème initial est posé avant le
// premier rendu par le script inline de base.html.twig ; ici, seule la
// bascule est gérée (délégation : les boutons peuvent être créés plus tard,
// ex. dans l'interface 3D).
document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-theme-toggle]');
    if (!button) return;

    const root = document.documentElement;
    const next = root.dataset.theme === 'light' ? 'dark' : 'light';
    root.dataset.theme = next;
    try {
        localStorage.setItem('theme', next);
    } catch {
        /* navigation privée : le choix restera valable pour la session */
    }
});
