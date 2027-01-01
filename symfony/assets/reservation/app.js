// Interface de réservation : relie la scène 3D à l'API (Symfony ou Next, même contrat).
import { RestaurantScene } from './scene.js';
import { SLOTS } from './slots.js';

const MAX_DAYS = 60;

const TEMPLATE = `
<div class="rv-stage" data-ref="stage"></div>
<div class="rv-loading" data-ref="loading"><span></span>Préparation de la salle…</div>

<header class="rv-top" data-ref="top">
  <div class="rv-brand"><b>La Table d’Or</b><small>Choisissez votre table</small></div>
  <div class="rv-filters">
    <label>Date<input type="date" data-ref="date"></label>
    <label>Heure<select data-ref="time"></select></label>
    <label>Convives<select data-ref="guests"></select></label>
  </div>
</header>

<div class="rv-bottom" data-ref="bottom">
  <div class="rv-legend">
    <span><i class="free"></i>Libre</span><span><i class="reserved"></i>Réservée</span><span><i class="small"></i>Trop petite</span>
  </div>
  <p class="rv-hint">Cliquez sur une table · glissez pour tourner · molette pour zoomer</p>
  <div class="rv-actions">
    <button type="button" class="rv-ghost" data-ref="listButton" aria-expanded="false">Liste des tables</button>
    <button type="button" class="rv-ghost" data-ref="homeButton">Vue d’ensemble</button>
    <button type="button" class="rv-ghost" data-theme-toggle aria-label="Changer de thème"><span class="when-dark">☀️</span><span class="when-light">🌙</span></button>
  </div>
</div>

<nav class="rv-list" data-ref="list" hidden aria-label="Liste des tables"></nav>
<div class="rv-tooltip" data-ref="tooltip" hidden></div>
<div class="rv-toast" data-ref="toast" role="alert" hidden></div>

<aside class="rv-panel" data-ref="panel" aria-hidden="true" inert>
  <button type="button" class="rv-close" data-ref="close" aria-label="Fermer">×</button>
  <p class="rv-zone" data-ref="zone"></p>
  <h2 data-ref="title"></h2>
  <p class="rv-summary" data-ref="summary"></p>
  <p class="rv-warning" data-ref="warning" hidden></p>

  <form data-ref="form" novalidate>
    <label>Nom complet<input name="name" autocomplete="name" required maxlength="80" placeholder="Camille Martin"><em data-error="name"></em></label>
    <label>Téléphone<input name="phone" type="tel" autocomplete="tel" required maxlength="20" placeholder="06 12 34 56 78"><em data-error="phone"></em></label>
    <label>E-mail<input name="email" type="email" autocomplete="email" required maxlength="120" placeholder="camille@exemple.fr"><em data-error="email"></em></label>
    <label>Demande particulière (facultatif)<textarea name="notes" rows="2" maxlength="500" placeholder="Allergie, anniversaire, chaise haute…"></textarea><em data-error="notes"></em></label>
    <em data-error="guests"></em><em data-error="date"></em><em data-error="time"></em>
    <button type="submit" class="rv-primary" data-ref="submit">Réserver cette table</button>
  </form>

  <div class="rv-success" data-ref="success" hidden>
    <div class="rv-check">✓</div>
    <h3>Réservation confirmée</h3>
    <p data-ref="successText"></p>
    <p class="rv-reference">Référence<strong data-ref="reference"></strong></p>
    <button type="button" class="rv-primary" data-ref="done">Retour à la salle</button>
  </div>
</aside>`;

/** Date et heure actuelles au restaurant (Europe/Paris). */
function parisNow() {
    const parts = Object.fromEntries(new Intl.DateTimeFormat('en-CA', {
        timeZone: 'Europe/Paris', year: 'numeric', month: '2-digit', day: '2-digit',
        hour: '2-digit', minute: '2-digit', hourCycle: 'h23',
    }).formatToParts(new Date()).map((p) => [p.type, p.value]));
    return { date: `${parts.year}-${parts.month}-${parts.day}`, time: `${parts.hour}:${parts.minute}` };
}

const addDays = (date, days) => new Date(Date.parse(`${date}T12:00:00Z`) + days * 86400000).toISOString().slice(0, 10);
const frenchDate = (date) => new Intl.DateTimeFormat('fr-FR', { weekday: 'long', day: 'numeric', month: 'long', timeZone: 'UTC' })
    .format(new Date(`${date}T12:00:00Z`));

export function mountReservation(root, { apiBase = '/api' } = {}) {
    root.classList.add('rv');
    root.innerHTML = TEMPLATE;
    const ui = Object.fromEntries([...root.querySelectorAll('[data-ref]')].map((el) => [el.dataset.ref, el]));
    const abort = new AbortController();
    const listen = (element, type, handler) => element.addEventListener(type, handler, { signal: abort.signal });

    let scene = null;
    let tables = [];
    let selected = null;
    let confirmed = false;
    let requestId = 0;
    let loaded = false;
    let toastTimer;

    const now = parisNow();
    let initialDate = now.date;
    let initialTime = SLOTS.find((s) => s >= '19:30' && s > now.time) ?? SLOTS.find((s) => s > now.time);
    if (!initialTime) {
        initialDate = addDays(now.date, 1);
        initialTime = '19:30';
    }
    ui.date.min = now.date;
    ui.date.max = addDays(now.date, MAX_DAYS);
    ui.date.value = initialDate;
    ui.time.replaceChildren(...SLOTS.map((s) => new Option(s, s, false, s === initialTime)));
    ui.guests.replaceChildren(...Array.from({ length: 8 }, (_, i) => new Option(`${i + 1} pers.`, String(i + 1), false, i === 1)));

    const guests = () => Number(ui.guests.value);
    const statusOf = (table) => (table.reserved ? 'reserved' : table.seats < guests() ? 'small' : 'free');
    const statusText = { free: 'Libre', reserved: 'Réservée', small: 'Trop petite' };
    const find = (id) => tables.find((t) => t.id === id);

    function toast(message) {
        ui.toast.textContent = message;
        ui.toast.hidden = false;
        clearTimeout(toastTimer);
        toastTimer = setTimeout(() => { ui.toast.hidden = true; }, 4500);
    }

    function refreshUi() {
        scene?.setStatuses(new Map(tables.map((t) => [t.id, statusOf(t)])));
        ui.list.replaceChildren(...tables.map((t) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = statusOf(t);
            button.textContent = `Table ${t.id} · ${t.seats} pl. · ${t.zone} — ${statusText[statusOf(t)]}`;
            button.addEventListener('click', () => {
                toggleList(false);
                select(t.id);
            });
            return button;
        }));
        if (selected !== null) fillPanel();
    }

    function fillPanel() {
        const table = find(selected);
        if (!table) return;
        ui.zone.textContent = table.zone;
        ui.title.textContent = `Table n° ${table.id}`;
        ui.summary.textContent = `${table.seats} places · ${frenchDate(ui.date.value)} à ${ui.time.value} · ${guests()} pers.`;
        if (confirmed) return;
        const status = statusOf(table);
        ui.warning.hidden = status === 'free';
        ui.warning.textContent = status === 'reserved'
            ? 'Cette table est déjà réservée sur ce créneau. Changez l’heure ou choisissez une autre table.'
            : `Cette table accueille au maximum ${table.seats} personnes.`;
        ui.submit.disabled = status !== 'free';
        scene?.setParty(table.id, Math.min(guests(), table.seats));
    }

    function updateInset() {
        const top = ui.top.offsetHeight;
        const open = selected !== null;
        const narrow = root.clientWidth < 760;
        scene?.setInset({
            top: narrow && !open ? Math.max(top, ui.bottom.offsetHeight) : top,
            right: open && !narrow ? ui.panel.offsetWidth : 0,
            bottom: open && narrow ? ui.panel.offsetHeight : 0,
        });
    }

    function setPanel(open) {
        ui.panel.classList.toggle('open', open);
        ui.panel.inert = !open;
        ui.panel.setAttribute('aria-hidden', String(!open));
        root.classList.toggle('rv-focused', open);
    }

    function select(id) {
        if (!find(id)) return;
        selected = id;
        confirmed = false;
        ui.form.hidden = false;
        ui.success.hidden = true;
        clearErrors();
        fillPanel();
        setPanel(true);
        ui.tooltip.hidden = true;
        ui.panel.scrollTop = 0;
        updateInset();
        scene?.focus(id);
    }

    function close() {
        if (selected === null) return;
        selected = null;
        confirmed = false;
        setPanel(false);
        scene?.setParty(null, 0);
        scene?.overview();
        updateInset();
    }

    function toggleList(open = ui.list.hidden) {
        ui.list.hidden = !open;
        ui.listButton.setAttribute('aria-expanded', String(open));
    }

    async function loadAvailability() {
        const id = ++requestId;
        const query = new URLSearchParams({ date: ui.date.value, time: ui.time.value });
        ui.submit.disabled = true;
        try {
            const response = await fetch(`${apiBase}/availability?${query}`, { signal: abort.signal });
            const data = await response.json();
            if (id !== requestId) return;
            if (!response.ok) throw new Error(data.message);
            tables = data.tables;
            if (!loaded) {
                loaded = true;
                start();
            }
            refreshUi();
        } catch (error) {
            if (abort.signal.aborted || id !== requestId) return;
            // On n'affiche jamais des disponibilités périmées.
            tables = tables.map((t) => ({ ...t, reserved: true }));
            refreshUi();
            ui.loading.hidden = true;
            toast(error instanceof TypeError || error instanceof SyntaxError ? 'Impossible de joindre le serveur.' : error.message);
        }
    }

    function start() {
        try {
            scene = new RestaurantScene(ui.stage, {
                tables,
                onSelect: select,
                onHover(id, x, y) {
                    const table = id === null || selected !== null ? null : find(id);
                    ui.tooltip.hidden = !table;
                    if (!table) return;
                    const box = root.getBoundingClientRect();
                    ui.tooltip.style.transform = `translate(${x - box.left + 16}px, ${y - box.top + 16}px)`;
                    ui.tooltip.textContent = `Table ${table.id} · ${table.seats} places · ${statusText[statusOf(table)]}`;
                },
            });
            updateInset();
        } catch (error) {
            console.error(error);
            toast('La vue 3D n’est pas disponible sur cet appareil. Utilisez la liste des tables.');
            toggleList(true);
        }
        ui.loading.hidden = true;
    }

    function clearErrors() {
        ui.form.querySelectorAll('[data-error]').forEach((el) => { el.textContent = ''; });
    }

    listen(ui.form, 'submit', async (event) => {
        event.preventDefault();
        clearErrors();
        const tableId = selected;
        const payload = {
            ...Object.fromEntries(new FormData(ui.form)),
            tableId, date: ui.date.value, time: ui.time.value, guests: guests(),
        };
        ui.submit.disabled = true;
        ui.submit.textContent = 'Réservation en cours…';
        try {
            const response = await fetch(`${apiBase}/reservations`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload),
            });
            const data = await response.json();
            if (!response.ok) {
                Object.entries(data.errors ?? {}).forEach(([field, message]) => {
                    const target = ui.form.querySelector(`[data-error="${field}"]`);
                    if (target) target.textContent = message;
                });
                toast(data.message ?? 'La réservation a échoué.');
                if (response.status === 409) await loadAvailability();
                return;
            }
            const table = find(tableId);
            if (payload.date === ui.date.value && payload.time === ui.time.value) table.reserved = true;
            ui.form.reset();
            scene?.setParty(null, 0);
            scene?.celebrate(tableId);
            if (selected === tableId) {
                confirmed = true;
                ui.form.hidden = true;
                ui.warning.hidden = true;
                ui.success.hidden = false;
                ui.successText.textContent = `Merci ${payload.name.trim()} ! Table ${tableId}, ${frenchDate(payload.date)} à ${payload.time}, ${payload.guests} pers.`;
                ui.reference.textContent = data.reference;
            }
            refreshUi();
        } catch {
            toast('Impossible de joindre le serveur. Réessayez.');
        } finally {
            ui.submit.textContent = 'Réserver cette table';
            const table = find(selected);
            ui.submit.disabled = !table || statusOf(table) !== 'free';
        }
    });

    for (const field of [ui.date, ui.time]) {
        listen(field, 'change', () => {
            if (!ui.date.value) ui.date.value = initialDate;
            if (confirmed) close();
            loadAvailability();
        });
    }
    listen(ui.guests, 'change', () => {
        if (confirmed) close();
        refreshUi();
    });
    listen(ui.close, 'click', close);
    listen(ui.done, 'click', close);
    listen(ui.homeButton, 'click', () => (selected === null ? scene?.overview() : close()));
    listen(ui.listButton, 'click', () => toggleList());
    listen(window, 'keydown', (e) => {
        if (e.key !== 'Escape') return;
        toggleList(false);
        close();
    });
    listen(window, 'resize', () => updateInset());

    loadAvailability();

    return () => {
        abort.abort();
        clearTimeout(toastTimer);
        scene?.destroy();
        root.innerHTML = '';
    };
}
