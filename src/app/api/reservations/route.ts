import { randomBytes } from "node:crypto";
import { and, eq, gt, lt, ne, sql } from "drizzle-orm";
import { db } from "@/db";
import { reservations } from "@/db/schema";
import { DURATION_MINUTES, slotErrors, tables, toMinutes } from "@/lib/booking";

const fail = (status: number, message: string, errors: Record<string, string> = {}) =>
  Response.json({ message, errors }, { status });

export async function POST(request: Request) {
  if (!request.headers.get("content-type")?.startsWith("application/json")) {
    return fail(415, "Format JSON attendu.");
  }
  const body: unknown = await request.json().catch(() => null);
  if (!body || typeof body !== "object") return fail(400, "Requête invalide.");

  const input = body as Record<string, unknown>;
  const text = (key: string) => (typeof input[key] === "string" ? (input[key] as string).trim() : "");
  const name = text("name");
  const phone = text("phone");
  const email = text("email");
  const notes = text("notes");
  const date = text("date");
  const time = text("time");
  const guests = input.guests;
  const table = tables.find((t) => t.id === input.tableId);
  if (!table) return fail(422, "Table inconnue.");

  const errors = slotErrors(date, time);
  if (name.length < 2 || name.length > 80) errors.name = "Indiquez votre nom (2 à 80 caractères).";
  if (!/^\+?[0-9 .()-]{8,20}$/.test(phone) || phone.replace(/\D/g, "").length < 8) {
    errors.phone = "Numéro de téléphone invalide.";
  }
  if (email.length > 120 || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) errors.email = "Adresse e-mail invalide.";
  if (notes.length > 500) errors.notes = "500 caractères maximum.";
  if (typeof guests !== "number" || !Number.isInteger(guests) || guests < 1 || guests > table.seats) {
    errors.guests = `Entre 1 et ${table.seats} convives pour cette table.`;
  }
  if (Object.keys(errors).length) return fail(422, "Vérifiez les informations saisies.", errors);

  const start = toMinutes(time);
  const reference = randomBytes(4).toString("hex").toUpperCase();

  const created = await db.transaction(async (tx) => {
    // Verrou par table et par jour : impossible de réserver deux fois en même temps.
    await tx.execute(sql`select pg_advisory_xact_lock(${table.id}, hashtext(${date}))`);
    const conflict = await tx
      .select({ id: reservations.id })
      .from(reservations)
      .where(
        and(
          eq(reservations.tableId, table.id),
          eq(reservations.reservationDate, date),
          // Une réservation annulée ne bloque plus la table.
          ne(reservations.status, "annulee"),
          gt(reservations.startMinutes, start - DURATION_MINUTES),
          lt(reservations.startMinutes, start + DURATION_MINUTES),
        ),
      )
      .limit(1);
    if (conflict.length) return false;
    await tx.insert(reservations).values({
      reference,
      tableId: table.id,
      reservationDate: date,
      startMinutes: start,
      guests: guests as number,
      name,
      phone,
      email,
      notes: notes || null,
    });
    return true;
  });

  if (!created) return fail(409, "Cette table vient d’être réservée sur ce créneau.");
  return Response.json({ reference }, { status: 201 });
}
