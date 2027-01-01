<?php

namespace App\Entity;

/**
 * Statuts du cahier des charges : « Enregistrer le statut : confirmée, honorée ou annulée ».
 *
 * Transitions autorisées : confirmée → honorée ou annulée. Honorée et annulée
 * sont définitives (pas de retour en arrière, donc aucune réservation annulée
 * ne peut ré-apparaître et bloquer une table).
 */
enum ReservationStatus: string
{
    case Confirmee = 'confirmee';
    case Honoree = 'honoree';
    case Annulee = 'annulee';

    public function label(): string
    {
        return match ($this) {
            self::Confirmee => 'Confirmée',
            self::Honoree => 'Honorée',
            self::Annulee => 'Annulée',
        };
    }

    /** @return list<self> */
    public function allowedNext(): array
    {
        return match ($this) {
            self::Confirmee => [self::Honoree, self::Annulee],
            self::Honoree => [],
            self::Annulee => [],
        };
    }
}
