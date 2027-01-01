// Page Carte : onglets par catégorie + filtres rapides (vanilla, sans bundler).
// Sans JavaScript, toutes les catégories restent visibles (amélioration progressive).

const tablist = document.querySelector('.carte-tabs[role="tablist"]');
const filtersBar = document.querySelector('.carte-filters');

// Si une photo dédiée ne se charge pas (URL cassée), repli sur la photo de
// la catégorie (passée en data-fallback par le template).
for (const photo of document.querySelectorAll('img.dish-photo[data-fallback]')) {
    photo.addEventListener('error', () => {
        if (photo.dataset.failed) return;
        photo.dataset.failed = '1';
        photo.src = photo.dataset.fallback;
    }, { once: true });
}

if (tablist && filtersBar) {
    const tabs = [...tablist.querySelectorAll('[role="tab"]')];
    const chips = [...filtersBar.querySelectorAll('[data-filter]')];
    const activeFilters = new Set();
    let activeTab = tabs[0];

    const panelOf = (tab) => document.getElementById(tab.getAttribute('aria-controls'));

    /** Applique les filtres actifs (ET logique) à la catégorie affichée. */
    const applyFilters = () => {
        const panel = panelOf(activeTab);
        if (!panel) return;

        const dishes = [...panel.querySelectorAll('.dish')];
        let visible = 0;
        for (const dish of dishes) {
            const tags = dish.dataset.tags.split(' ').filter(Boolean);
            const match = [...activeFilters].every((filter) => tags.includes(filter));
            dish.hidden = !match;
            if (match) visible += 1;
        }

        const empty = panel.querySelector('[data-empty]');
        if (empty) empty.hidden = visible > 0;
    };

    const select = (tab, { focus = false } = {}) => {
        activeTab = tab;
        for (const other of tabs) {
            const selected = other === tab;
            other.setAttribute('aria-selected', String(selected));
            other.tabIndex = selected ? 0 : -1;
            const panel = panelOf(other);
            if (panel) panel.hidden = !selected;
        }
        if (focus) tab.focus();
        applyFilters();
    };

    tablist.addEventListener('click', (event) => {
        const tab = event.target.closest('[role="tab"]');
        if (tab) select(tab);
    });

    tablist.addEventListener('keydown', (event) => {
        const index = tabs.indexOf(activeTab);
        if (event.key === 'ArrowRight') select(tabs[(index + 1) % tabs.length], { focus: true });
        else if (event.key === 'ArrowLeft') select(tabs[(index - 1 + tabs.length) % tabs.length], { focus: true });
        else if (event.key === 'Home') select(tabs[0], { focus: true });
        else if (event.key === 'End') select(tabs[tabs.length - 1], { focus: true });
        else return;
        event.preventDefault();
    });

    filtersBar.addEventListener('click', (event) => {
        const chip = event.target.closest('[data-filter]');
        if (!chip) return;
        const filter = chip.dataset.filter;
        const enabled = chip.getAttribute('aria-pressed') !== 'true';
        chip.setAttribute('aria-pressed', String(enabled));
        if (enabled) activeFilters.add(filter);
        else activeFilters.delete(filter);
        applyFilters();
    });

    select(activeTab);
}
