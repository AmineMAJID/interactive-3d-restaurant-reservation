import { date, index, integer, pgTable, serial, text, timestamp, varchar } from "drizzle-orm/pg-core";

export const reservations = pgTable(
  "reservation",
  {
    id: serial("id").primaryKey(),
    reference: varchar("reference", { length: 12 }).notNull().unique(),
    tableId: integer("table_id").notNull(),
    reservationDate: date("reservation_date", { mode: "string" }).notNull(),
    startMinutes: integer("start_minutes").notNull(),
    guests: integer("guests").notNull(),
    name: varchar("name", { length: 80 }).notNull(),
    phone: varchar("phone", { length: 20 }).notNull(),
    email: varchar("email", { length: 120 }).notNull(),
    notes: text("notes"),
    createdAt: timestamp("created_at").notNull().defaultNow(),
  },
  (t) => [index("reservation_slot_idx").on(t.reservationDate, t.tableId)],
);
