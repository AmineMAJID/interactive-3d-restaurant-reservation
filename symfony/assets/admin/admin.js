// Espace employé : planning du jour, tables et clients.
// Consomme les API JSON sous /admin (voir templates/admin/home.html.twig).

const esc = (value) => String(value ?? '').replace(/[&<>"']/g, (c) => (
    { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]
));

const FRENCH_DATE = (date) => new Intl.DateTimeFormat('fr-FR', {
    weekday: 'long', day: 'numeric', month: 'long', year: 'numeric', timeZone: 'UTC',
}).format(new Date(`${date}T12:00:00Z`));

const STATUS_CLASS = { confirmee: 'badge--confirmee', honoree: 'badge--honoree', annulee: 'badge--annulee' };
const SHAPES = [['round', 'Ronde'], ['square', 'Carrée'], ['rect', 'Rectangulaire']];
const CATEGORIES = [['entrees', 'Entrées'], ['plats', 'Plats'], ['desserts', 'Desserts'], ['boissons', 'Boissons'], ['menus', 'Menus & Formules']];
const TAGS = [['vegetarien', 'Végétarien'], ['sans_gluten', 'Sans gluten'], ['epice', 'Épicé'], ['nouveau', 'Nouveau']];

const root = document.getElementById('admin');
if (root) {
    const ui = Object.fromEntries([...root.querySelectorAll('[data-ref]')].map((el) => [el.dataset.ref, el]));
    const abort = new AbortController();
    const listen = (element, type, handler) => element.addEventListener(type, handler, { signal: abort.signal });
    const option = (value, label, selected = false) => new Option(label, value, false, selected);

    const slots = JSON.parse(root.dataset.slots ?? '[]');
    const statuses = JSON.parse(root.dataset.statuses ?? '[]');
    const today = root.dataset.today;

    const state = { date: today, tableId: '', status: '', tables: [], clients: [], clientsLoaded: false, menu: [], menuLoaded: false };

    let toastTimer;
    function toast(message) {
        ui.toast.textContent = message;
        ui.toast.hidden = false;
        clearTimeout(toastTimer);
        toastTimer = setTimeout(() => { ui.toast.hidden = true; }, 4500);
    }

    /** Affiche le message d'erreur du serveur, avec le premier détail de champ. */
    function toastError(data) {
        const first = data?.errors ? Object.values(data.errors).find((v) => v && v !== data.message) : null;
        toast([data?.message, first].filter(Boolean).join(' — '));
    }

    async function request(url, { method = 'GET', body } = {}) {
        const response = await fetch(url, {
            method,
            headers: body === undefined ? {} : { 'Content-Type': 'application/json' },
            body: body === undefined ? undefined : JSON.stringify(body),
        });
        let data = null;
        try { data = await response.json(); } catch { /* 204 sans corps */ }
        return { ok: response.ok, status: response.status, data };
    }

    // ---------- Onglets ----------
    function showTab(name) {
        for (const button of ui.tabs.querySelectorAll('button')) {
            button.classList.toggle('active', button.dataset.tab === name);
        }
        for (const panel of root.querySelectorAll('[data-panel]')) {
            panel.hidden = panel.dataset.panel !== name;
        }
        if (name === 'clients' && !state.clientsLoaded) loadClients();
        if (name === 'menu' && !state.menuLoaded) loadMenu();
    }
    listen(ui.tabs, 'click', (event) => {
        const button = event.target.closest('button[data-tab]');
        if (button) showTab(button.dataset.tab);
    });

    // ---------- Dialog ----------
    function closeDialog() { ui.dlg.close(); }
    listen(ui.dlgCancel, 'click', closeDialog);

    const fieldValue = (name) => ui.dlgBody.querySelector(`[data-f="${name}"]`)?.value ?? '';

    // ---------- Planning ----------
    function fillPlanningFilters() {
        ui.pTable.replaceChildren(
            option('', 'Toutes'),
            ...state.tables.map((t) => option(String(t.id), `Table ${t.id} · ${t.zone}`, String(t.id) === state.tableId)),
        );
    }

    function renderPlanning(data) {
        ui.pDay.textContent = FRENCH_DATE(data.date);
        ui.pSummary.innerHTML = [
            ['total', 'Total'], ['confirmee', 'Confirmées'], ['honoree', 'Honorées'], ['annulee', 'Annulées'],
        ].map(([key, label]) => `<span class="chip"><b>${data.summary[key] ?? 0}</b> ${label}</span>`).join('');

        if (!data.reservations.length) {
            ui.pRows.innerHTML = '<p class="admin-empty">Aucune réservation pour ce jour et ce filtre.</p>';
            return;
        }
        ui.pRows.innerHTML = data.reservations.map((r) => {
            const contact = [r.client.telephone, r.client.email].filter(Boolean).join(' · ');
            const actions = r.status === 'confirmee'
                ? `<button type="button" class="btn btn--gold" data-action="honor">Honorée</button>
                   <button type="button" class="btn btn--danger" data-action="cancel">Annuler</button>
                   <button type="button" class="btn" data-action="edit">Modifier</button>`
                : '';
            return `
            <div class="row" data-reference="${esc(r.reference)}">
                <div class="row-time">${esc(r.time)}</div>
                <div class="row-table">Table ${esc(r.tableId)}<small>${esc(r.tableZone)}</small></div>
                <div class="row-client">${esc(r.client.nom)}<small>${esc(contact || '—')}</small></div>
                <div class="row-guests">${esc(r.guests)} pers.</div>
                <div class="row-notes">${esc(r.notes || '')}</div>
                <div class="row-status"><span class="badge ${STATUS_CLASS[r.status] ?? ''}">${esc(r.label)}</span></div>
                <div class="row-actions">${actions}</div>
            </div>`;
        }).join('');
    }

    async function loadPlanning() {
        const params = new URLSearchParams({ date: state.date });
        if (state.tableId) params.set('tableId', state.tableId);
        if (state.status) params.set('status', state.status);
        const { ok, data } = await request(`/admin/planning?${params}`);
        if (ok) renderPlanning(data);
        else toastError(data);
    }

    listen(ui.pDate, 'change', () => { state.date = ui.pDate.value || today; loadPlanning(); });
    listen(ui.pTable, 'change', () => { state.tableId = ui.pTable.value; loadPlanning(); });
    listen(ui.pStatus, 'change', () => { state.status = ui.pStatus.value; loadPlanning(); });

    listen(ui.pRows, 'click', async (event) => {
        const button = event.target.closest('button[data-action]');
        if (!button) return;
        const reference = button.closest('.row')?.dataset.reference;
        if (!reference) return;

        if (button.dataset.action === 'edit') {
            openReservationDialog(reference);
            return;
        }
        if (button.dataset.action === 'honor') {
            const { ok, data } = await request(`/admin/reservations/${reference}/status`, { method: 'PATCH', body: { status: 'honoree' } });
            if (ok) toast('Réservation marquée honorée.');
            else toastError(data);
        } else if (button.dataset.action === 'cancel') {
            if (!window.confirm('Annuler cette réservation ? La table sera libérée sur ce créneau.')) return;
            const { ok, data } = await request(`/admin/reservations/${reference}`, { method: 'DELETE' });
            if (ok) toast('Réservation annulée — la table est libérée.');
            else toastError(data);
        }
        loadPlanning();
    });

    async function openReservationDialog(reference) {
        const { ok, data } = await request(`/admin/reservations/${reference}`);
        if (!ok) return toastError(data);
        if (!state.clientsLoaded) await loadClients();
        const r = data.reservation;

        ui.dlgTitle.textContent = `Modifier la réservation ${r.reference}`;
        ui.dlgBody.innerHTML = `
            <label>Date<input type="date" data-f="date" value="${esc(r.date)}" required></label>
            <label>Heure<select data-f="time">${slots.map((s) =>
                `<option value="${s}"${s === r.time ? ' selected' : ''}>${s}</option>`).join('')}</select></label>
            <label>Table<select data-f="tableId">${state.tables.map((t) =>
                `<option value="${t.id}"${t.id === r.tableId ? ' selected' : ''}>Table ${t.id} · ${t.seats} pl. · ${esc(t.zone)}</option>`).join('')}</select></label>
            <label>Convives<input type="number" min="1" max="30" data-f="guests" value="${esc(r.guests)}" required></label>
            <label>Client<select data-f="clientId">${state.clients.map((c) =>
                `<option value="${c.id}"${c.id === r.client.id ? ' selected' : ''}>${esc(c.nom)}</option>`).join('')}</select></label>
            <label>Notes<textarea data-f="notes" rows="2" maxlength="500">${esc(r.notes ?? '')}</textarea></label>`;

        ui.dlgSave.onclick = async () => {
            const body = {
                date: fieldValue('date'),
                time: fieldValue('time'),
                tableId: Number(fieldValue('tableId')),
                guests: Number(fieldValue('guests')),
                clientId: Number(fieldValue('clientId')),
                notes: fieldValue('notes'),
            };
            const { ok: success, data: result } = await request(`/admin/reservations/${reference}`, { method: 'PATCH', body });
            if (!success) return toastError(result);
            closeDialog();
            toast('Réservation modifiée.');
            loadPlanning();
        };
        ui.dlg.showModal();
    }

    // ---------- Tables ----------
    function renderTables() {
        if (!state.tables.length) {
            ui.tRows.innerHTML = '<p class="admin-empty">Aucune table — ajoutez-en avec le formulaire ci-dessus.</p>';
            return;
        }
        ui.tRows.innerHTML = state.tables.map((t) => `
            <div class="row row--wide" data-id="${t.id}">
                <div class="row-title"><b>Table ${t.id}</b> — ${t.seats} places
                    <small>${esc(SHAPES.find(([s]) => s === t.shape)?.[1] ?? t.shape)} · x ${t.x} · z ${t.z} · ${esc(t.zone)}</small></div>
                <div class="row-side">
                    <span class="chip">${t.reservations} rés.</span>
                    <button type="button" class="btn" data-taction="edit">Modifier</button>
                    <button type="button" class="btn btn--danger" data-taction="delete">Supprimer</button>
                </div>
            </div>`).join('');
    }

    async function loadTables() {
        const { ok, data } = await request('/admin/tables');
        if (!ok) return toastError(data);
        state.tables = data.tables;
        fillPlanningFilters();
        renderTables();
    }

    listen(ui.tForm, 'submit', async (event) => {
        event.preventDefault();
        const fd = new FormData(ui.tForm);
        const body = { id: Number(fd.get('id')), seats: Number(fd.get('seats')), shape: String(fd.get('shape')) };
        const zone = String(fd.get('zone') ?? '').trim();
        if (zone) body.zone = zone;
        const { ok, data } = await request('/admin/tables', { method: 'POST', body });
        if (!ok) return toastError(data);
        ui.tForm.reset();
        toast(`Table ${data.table.id} créée.`);
        loadTables();
    });

    listen(ui.tRows, 'click', async (event) => {
        const button = event.target.closest('button[data-taction]');
        if (!button) return;
        const id = Number(button.closest('[data-id]')?.dataset.id);
        const table = state.tables.find((t) => t.id === id);

        if (button.dataset.taction === 'edit' && table) return openTableDialog(table);
        if (button.dataset.taction === 'delete') {
            if (!window.confirm(`Supprimer la table ${id} ? (Impossible si des réservations y sont liées.)`)) return;
            const { ok, data } = await request(`/admin/tables/${id}`, { method: 'DELETE' });
            if (ok) toast(`Table ${id} supprimée.`);
            else toastError(data);
            loadTables();
        }
    });

    function openTableDialog(table) {
        ui.dlgTitle.textContent = `Modifier la table ${table.id}`;
        ui.dlgBody.innerHTML = `
            <p class="admin-note">Numéro ${table.id} — immuable (identité de la table).</p>
            <label>Places<input type="number" min="1" max="30" data-f="seats" value="${table.seats}" required></label>
            <label>Forme<select data-f="shape">${SHAPES.map(([value, label]) =>
                `<option value="${value}"${value === table.shape ? ' selected' : ''}>${label}</option>`).join('')}</select></label>
            <label>Zone<input type="text" maxlength="40" data-f="zone" value="${esc(table.zone)}"></label>
            <label>Position x<input type="number" step="0.1" data-f="x" value="${table.x}"></label>
            <label>Position z<input type="number" step="0.1" data-f="z" value="${table.z}"></label>`;

        ui.dlgSave.onclick = async () => {
            const body = {
                seats: Number(fieldValue('seats')),
                shape: fieldValue('shape'),
                zone: fieldValue('zone'),
            };
            const x = fieldValue('x'), z = fieldValue('z');
            if ('' !== x) body.x = Number(x);
            if ('' !== z) body.z = Number(z);
            const { ok, data } = await request(`/admin/tables/${table.id}`, { method: 'PATCH', body });
            if (!ok) return toastError(data);
            closeDialog();
            toast(`Table ${table.id} modifiée.`);
            loadTables();
        };
        ui.dlg.showModal();
    }

    // ---------- Clients ----------
    function renderClients() {
        if (!state.clients.length) {
            ui.cRows.innerHTML = '<p class="admin-empty">Aucun client pour cette recherche.</p>';
            return;
        }
        ui.cRows.innerHTML = state.clients.map((c) => {
            const contact = [c.telephone, c.email].filter(Boolean).join(' · ');
            return `
            <div class="row row--wide" data-id="${c.id}">
                <div class="row-title"><b>${esc(c.nom)}</b><small>${esc(contact || '—')}</small></div>
                <div class="row-side">
                    <span class="chip">${c.reservations} rés.</span>
                    <button type="button" class="btn" data-caction="edit">Modifier</button>
                    <button type="button" class="btn btn--danger" data-caction="delete">Supprimer</button>
                </div>
            </div>`;
        }).join('');
    }

    async function loadClients() {
        const q = ui.cSearch.value.trim();
        const { ok, data } = await request(`/admin/clients${q ? `?q=${encodeURIComponent(q)}` : ''}`);
        if (!ok) return toastError(data);
        state.clients = data.clients;
        state.clientsLoaded = true;
        renderClients();
    }

    let searchTimer;
    listen(ui.cSearch, 'input', () => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(loadClients, 300);
    });

    listen(ui.cForm, 'submit', async (event) => {
        event.preventDefault();
        const fd = new FormData(ui.cForm);
        const { ok, data } = await request('/admin/clients', {
            method: 'POST',
            body: {
                nom: String(fd.get('nom') ?? '').trim(),
                telephone: String(fd.get('telephone') ?? '').trim(),
                email: String(fd.get('email') ?? '').trim(),
            },
        });
        if (!ok) return toastError(data);
        ui.cForm.reset();
        toast(`Client « ${data.client.nom} » créé.`);
        loadClients();
    });

    listen(ui.cRows, 'click', async (event) => {
        const button = event.target.closest('button[data-caction]');
        if (!button) return;
        const id = Number(button.closest('[data-id]')?.dataset.id);
        const client = state.clients.find((c) => c.id === id);

        if (button.dataset.caction === 'edit' && client) return openClientDialog(client);
        if (button.dataset.caction === 'delete') {
            if (!window.confirm(`Supprimer la fiche de ${client?.nom} ? (Impossible si des réservations y sont liées.)`)) return;
            const { ok, data } = await request(`/admin/clients/${id}`, { method: 'DELETE' });
            if (ok) toast('Fiche supprimée.');
            else toastError(data);
            loadClients();
        }
    });

    function openClientDialog(client) {
        ui.dlgTitle.textContent = `Modifier la fiche de ${client.nom}`;
        ui.dlgBody.innerHTML = `
            <label>Nom<input type="text" maxlength="80" data-f="nom" value="${esc(client.nom)}" required></label>
            <label>Téléphone<input type="tel" maxlength="20" data-f="telephone" value="${esc(client.telephone ?? '')}"></label>
            <label>E-mail<input type="email" maxlength="120" data-f="email" value="${esc(client.email ?? '')}"></label>
            <p class="admin-note">Laissez les deux contacts vides est refusé : au moins un contact est obligatoire.</p>`;

        ui.dlgSave.onclick = async () => {
            const { ok, data } = await request(`/admin/clients/${client.id}`, {
                method: 'PATCH',
                body: { nom: fieldValue('nom'), telephone: fieldValue('telephone'), email: fieldValue('email') },
            });
            if (!ok) return toastError(data);
            closeDialog();
            toast('Fiche modifiée.');
            loadClients();
        };
        ui.dlg.showModal();
    }

    // ---------- Carte ----------
    const priceLabel = (value) => `${Number(value).toFixed(2).replace('.', ',')} DH`;

    const tagChips = (tags) => (tags ?? []).map((tag) =>
        `<span class="chip">${esc(TAGS.find(([t]) => t === tag)?.[1] ?? tag)}</span>`).join(' ');

    /** Photo du plat résolue par l'API (imageUrl) ; si elle est introuvable, photo de catégorie (fallbackUrl). */
    const listenThumbError = () => {
        ui.mRows.querySelectorAll('img.menu-thumb').forEach((img) => {
            img.addEventListener('error', () => {
                if (img.dataset.failed) return;
                img.dataset.failed = '1';
                img.src = img.dataset.fallback;
            }, { once: true });
        });
    };

    function renderMenu() {
        const total = state.menu.reduce((sum, category) => sum + category.items.length, 0);
        if (!total) {
            ui.mRows.innerHTML = '<p class="admin-empty">Carte vide — ajoutez des plats avec le formulaire ci-dessus.</p>';
            return;
        }
        ui.mRows.innerHTML = state.menu.map((category) => `
            <h3 class="menu-group">${esc(category.label)} <small>${category.items.length} plat(s)</small></h3>
            ${category.items.length ? category.items.map((item) => `
            <div class="row row--wide" data-id="${item.id}">
                <div class="row-title menu-row">
                    <img class="menu-thumb" src="${esc(item.imageUrl)}" alt="" loading="lazy" data-fallback="${esc(item.fallbackUrl)}">
                    <span><b>${item.signature ? '★ ' : ''}${esc(item.name)}</b><small>${esc(item.description || '')}</small></span>
                </div>
                <div class="row-side">
                    <span class="chip">${priceLabel(item.price)}</span>
                    ${tagChips(item.tags)}
                    <button type="button" class="btn" data-maction="edit">Modifier</button>
                    <button type="button" class="btn btn--danger" data-maction="delete">Supprimer</button>
                </div>
            </div>`).join('') : '<p class="admin-note menu-none">Aucun plat dans cette catégorie.</p>'}
        `).join('');
        listenThumbError();
    }

    async function loadMenu() {
        const { ok, data } = await request('/admin/menu');
        if (!ok) return toastError(data);
        state.menu = data.menu;
        state.menuLoaded = true;
        renderMenu();
    }

    listen(ui.mForm, 'submit', async (event) => {
        event.preventDefault();
        const fd = new FormData(ui.mForm);
        const body = {
            name: String(fd.get('name') ?? '').trim(),
            price: Number(fd.get('price')),
            category: String(fd.get('category')),
        };
        const description = String(fd.get('description') ?? '').trim();
        if (description) body.description = description;
        const image = String(fd.get('image') ?? '').trim();
        if (image) body.image = image;
        const tags = TAGS.filter(([value]) => ui.mForm.querySelector(`[name="tag-${value}"]`)?.checked).map(([value]) => value);
        if (tags.length) body.tags = tags;
        if (ui.mForm.querySelector('[name="signature"]')?.checked) body.signature = true;
        const { ok, data } = await request('/admin/menu/items', { method: 'POST', body });
        if (!ok) return toastError(data);
        ui.mForm.reset();
        toast(`« ${data.item.name} » ajouté à la carte.`);
        loadMenu();
    });

    listen(ui.mRows, 'click', async (event) => {
        const button = event.target.closest('button[data-maction]');
        if (!button) return;
        const id = Number(button.closest('[data-id]')?.dataset.id);
        const item = state.menu.flatMap((category) => category.items).find((i) => i.id === id);

        if (button.dataset.maction === 'edit' && item) return openMenuDialog(item);
        if (button.dataset.maction === 'delete') {
            if (!window.confirm(`Supprimer « ${item?.name} » de la carte ?`)) return;
            const { ok, data } = await request(`/admin/menu/items/${id}`, { method: 'DELETE' });
            if (ok) toast('Plat supprimé de la carte.');
            else toastError(data);
            loadMenu();
        }
    });

    function openMenuDialog(item) {
        ui.dlgTitle.textContent = `Modifier « ${item.name} »`;
        ui.dlgBody.innerHTML = `
            <label>Intitulé<input type="text" maxlength="100" data-f="name" value="${esc(item.name)}" required></label>
            <label>Prix (DH)<input type="number" step="0.01" min="0.01" max="1000" data-f="price" value="${item.price}" required></label>
            <label>Catégorie<select data-f="category">${CATEGORIES.map(([value, label]) =>
                `<option value="${value}"${value === item.category ? ' selected' : ''}>${label}</option>`).join('')}</select></label>
            <label>Description<textarea data-f="description" rows="2" maxlength="300">${esc(item.description ?? '')}</textarea></label>
            <label>Image (URL ou chemin)<input type="text" maxlength="255" data-f="image" value="${esc(item.image ?? '')}" placeholder="images/menu/mon-plat.jpg"></label>
            <p class="admin-note">Lien direct vers l'image (se termine par .jpg ou .png, ex. https://i.imgur.com/abc123.jpg) ou chemin du projet — vide : photo par défaut de la catégorie.</p>
            <div class="check">${TAGS.map(([value, label]) => `
                <span><input type="checkbox" data-f="tag-${value}"${item.tags.includes(value) ? ' checked' : ''}> ${label}</span>`).join('')}</div>
            <div class="check"><span><input type="checkbox" data-f="signature"${item.signature ? ' checked' : ''}> Plat signature (★)</span></div>`;

        ui.dlgSave.onclick = async () => {
            const body = {
                name: fieldValue('name'),
                price: Number(fieldValue('price')),
                category: fieldValue('category'),
                description: fieldValue('description'),
                image: fieldValue('image').trim(),
                tags: TAGS.filter(([value]) => ui.dlgBody.querySelector(`[data-f="tag-${value}"]`)?.checked).map(([value]) => value),
                signature: ui.dlgBody.querySelector('[data-f="signature"]')?.checked ?? false,
            };
            const { ok, data } = await request(`/admin/menu/items/${item.id}`, { method: 'PATCH', body });
            if (!ok) return toastError(data);
            closeDialog();
            toast('Plat modifié.');
            loadMenu();
        };
        ui.dlg.showModal();
    }

    // ---------- Démarrage ----------
    ui.pDate.value = today;
    ui.pStatus.replaceChildren(option('', 'Tous'), ...statuses.map((s) => option(s.value, s.label)));
    loadTables().then(loadPlanning);
}
