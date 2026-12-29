"use client";

import { useEffect, useRef } from "react";

export default function Reservation() {
  const root = useRef<HTMLElement>(null);

  useEffect(() => {
    let destroy: (() => void) | undefined;
    let cancelled = false;
    // La scène 3D utilise window/canvas : chargée uniquement dans le navigateur.
    import("../../symfony/assets/reservation/app").then(({ mountReservation }) => {
      if (!cancelled && root.current) destroy = mountReservation(root.current);
    });
    return () => {
      cancelled = true;
      destroy?.();
    };
  }, []);

  return <main ref={root} className="rv" />;
}
