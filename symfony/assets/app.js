import './reservation/reservation.css';
import { mountReservation } from './reservation/app.js';

const root = document.getElementById('reservation');
if (root) {
    mountReservation(root, { apiBase: root.dataset.apiBase });
}
