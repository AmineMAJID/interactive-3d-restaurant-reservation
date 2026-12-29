import type { Metadata } from "next";
import type { ReactNode } from "react";
import "./globals.css";
import "../../symfony/assets/reservation/reservation.css";

export const metadata: Metadata = {
  title: "La Table d’Or — Réservez votre table en 3D",
  description: "Choisissez votre table dans notre restaurant en 3D et réservez en quelques secondes.",
};

export default function RootLayout({ children }: { children: ReactNode }) {
  return (
    <html lang="fr">
      <body>{children}</body>
    </html>
  );
}
