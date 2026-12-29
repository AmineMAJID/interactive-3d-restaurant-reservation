// Règles métier : doivent rester identiques à symfony/src/Service/ReservationService.php
import { SLOTS } from "../../symfony/assets/reservation/slots";
import tables from "../../symfony/data/tables.json";

export { tables };
export const DURATION_MINUTES = 120;
export const MAX_DAYS = 60;

export const toMinutes = (time: string) => Number(time.slice(0, 2)) * 60 + Number(time.slice(3, 5));

/** Renvoie un message d'erreur par champ fautif (date / time). */
export function slotErrors(date: string, time: string): Record<string, string> {
  const errors: Record<string, string> = {};
  const now = new Intl.DateTimeFormat("sv-SE", {
    timeZone: "Europe/Paris",
    dateStyle: "short",
    timeStyle: "short",
  }).format(new Date());
  const today = now.slice(0, 10);
  const last = new Date(Date.parse(`${today}T12:00:00Z`) + MAX_DAYS * 86400000).toISOString().slice(0, 10);
  const parsed = new Date(`${date}T12:00:00Z`);

  if (!/^\d{4}-\d{2}-\d{2}$/.test(date) || Number.isNaN(parsed.getTime()) || parsed.toISOString().slice(0, 10) !== date) {
    errors.date = "Date invalide.";
  } else if (date < today) {
    errors.date = "Cette date est passée.";
  } else if (date > last) {
    errors.date = `Réservation possible ${MAX_DAYS} jours à l’avance maximum.`;
  }
  if (!SLOTS.includes(time)) errors.time = "Ce créneau n’est pas proposé.";
  else if (date === today && time <= now.slice(11, 16)) errors.time = "Ce créneau est déjà passé.";
  return errors;
}
