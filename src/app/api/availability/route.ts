import { and, eq, gt, lt, ne } from "drizzle-orm";
import { db } from "@/db";
import { reservations } from "@/db/schema";
import { DURATION_MINUTES, slotErrors, tables, toMinutes } from "@/lib/booking";

export const dynamic = "force-dynamic";

export async function GET(request: Request) {
  const params = new URL(request.url).searchParams;
  const date = params.get("date") ?? "";
  const time = params.get("time") ?? "";
  const errors = slotErrors(date, time);

  // guests facultatif : absent → toutes les tables avec leur état (vue 3D) ;
  // fourni → seules les tables libres de capacité suffisante (recherche).
  const rawGuests = params.get("guests") ?? "";
  let guests: number | null = null;
  if (rawGuests !== "") {
    guests = Number(rawGuests);
    if (!Number.isInteger(guests)) {
      errors.guests = "Nombre de personnes invalide.";
      guests = null;
    }
  }
  if (guests !== null && (guests < 1 || guests > 30)) {
    errors.guests = "Nombre de personnes invalide (1 à 30).";
  }
  if (Object.keys(errors).length) {
    return Response.json({ message: Object.values(errors)[0], errors }, { status: 422 });
  }

  const start = toMinutes(time);
  // Une réservation annulée ne bloque plus la table.
  const taken = await db
    .select({ tableId: reservations.tableId })
    .from(reservations)
    .where(
      and(
        eq(reservations.reservationDate, date),
        ne(reservations.status, "annulee"),
        gt(reservations.startMinutes, start - DURATION_MINUTES),
        lt(reservations.startMinutes, start + DURATION_MINUTES),
      ),
    );
  const ids = new Set(taken.map((r) => r.tableId));

  if (guests !== null) {
    return Response.json({
      tables: tables
        .filter((t) => t.seats >= guests! && !ids.has(t.id))
        .map((t) => ({ ...t, reserved: false })),
    });
  }
  return Response.json({ tables: tables.map((t) => ({ ...t, reserved: ids.has(t.id) })) });
}
