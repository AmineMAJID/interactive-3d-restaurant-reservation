import { and, eq, gt, lt } from "drizzle-orm";
import { db } from "@/db";
import { reservations } from "@/db/schema";
import { DURATION_MINUTES, slotErrors, tables, toMinutes } from "@/lib/booking";

export const dynamic = "force-dynamic";

export async function GET(request: Request) {
  const params = new URL(request.url).searchParams;
  const date = params.get("date") ?? "";
  const time = params.get("time") ?? "";
  const errors = slotErrors(date, time);
  if (Object.keys(errors).length) {
    return Response.json({ message: Object.values(errors)[0], errors }, { status: 422 });
  }

  const start = toMinutes(time);
  const taken = await db
    .select({ tableId: reservations.tableId })
    .from(reservations)
    .where(
      and(
        eq(reservations.reservationDate, date),
        gt(reservations.startMinutes, start - DURATION_MINUTES),
        lt(reservations.startMinutes, start + DURATION_MINUTES),
      ),
    );
  const ids = new Set(taken.map((r) => r.tableId));
  return Response.json({ tables: tables.map((t) => ({ ...t, reserved: ids.has(t.id) })) });
}
