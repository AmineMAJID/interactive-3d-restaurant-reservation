<?php

namespace App\Service;

use App\Dto\TableRequest;
use App\Entity\Reservation;
use App\Entity\RestaurantTable;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;

/**
 * CRUD des tables pour l'espace employé (cahier des charges :
 * « Gérer les tables : numéro et capacité »).
 *
 * Le numéro est immuable (identité de la table, référencée par les
 * réservations) ; la suppression est refusée tant qu'une réservation
 * y est liée — consigne « suppression si aucune donnée liée ».
 */
final class TableAdminService
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /** @return list<array<string, mixed>> tables avec leur nombre de réservations liées */
    public function list(): array
    {
        $counts = [];
        foreach ($this->em->getConnection()->fetchAllAssociative(
            'SELECT table_id, COUNT(*) AS n FROM reservation GROUP BY table_id'
        ) as $row) {
            $counts[(int) $row['table_id']] = (int) $row['n'];
        }

        return array_map(
            static fn (RestaurantTable $table) => $table->toArray() + ['reservations' => $counts[$table->getId()] ?? 0],
            $this->em->getRepository(RestaurantTable::class)->findBy([], ['id' => 'ASC']),
        );
    }

    public function create(TableRequest $request): RestaurantTable
    {
        $errors = $this->validate($request, isNew: true);
        if ($errors) {
            throw new BookingException('Vérifiez les informations de la table.', 422, $errors);
        }

        if (null !== $this->em->find(RestaurantTable::class, $request->id)) {
            throw new BookingException(
                sprintf('Le numéro %d est déjà utilisé par une autre table.', $request->id),
                409,
            );
        }

        // Champs 3D facultatifs : la table est plaçable ensuite via PATCH.
        $table = new RestaurantTable(
            $request->id,
            $request->seats,
            $request->shape ?? 'round',
            (float) ($request->x ?? 0),
            (float) ($request->z ?? 0),
            $request->zone ?? 'Salle principale',
        );

        try {
            $this->em->persist($table);
            $this->em->flush();
        } catch (UniqueConstraintViolationException) {
            throw new BookingException(
                sprintf('Le numéro %d est déjà utilisé par une autre table.', $request->id),
                409,
            );
        }

        return $table;
    }

    public function update(int $id, TableRequest $request): RestaurantTable
    {
        $table = $this->em->find(RestaurantTable::class, $id)
            ?? throw new BookingException('Table inconnue.', 404);

        $errors = $this->validate($request, isNew: false);
        if ($errors) {
            throw new BookingException('Vérifiez les informations de la table.', 422, $errors);
        }

        // Modification partielle : seuls les champs fournis sont appliqués.
        if (null !== $request->seats) {
            $table->setSeats($request->seats);
        }
        if (null !== $request->shape) {
            $table->setShape($request->shape);
        }
        if (null !== $request->x) {
            $table->setX((float) $request->x);
        }
        if (null !== $request->z) {
            $table->setZ((float) $request->z);
        }
        if (null !== $request->zone) {
            $table->setZone($request->zone);
        }

        $this->em->flush();

        return $table;
    }

    public function delete(int $id): void
    {
        $table = $this->em->find(RestaurantTable::class, $id)
            ?? throw new BookingException('Table inconnue.', 404);

        // Toutes réservations confondues (même annulées) : la clé étrangère
        // restaurant_table ← reservation interdit la suppression.
        $count = $this->em->getRepository(Reservation::class)->count(['table' => $table]);
        if ($count > 0) {
            throw new BookingException(
                sprintf('Suppression impossible : %d réservation(s) liée(s) à cette table.', $count),
                409,
            );
        }

        $this->em->remove($table);
        $this->em->flush();
    }

    /** @return array<string, string> erreurs par champ fautif */
    private function validate(TableRequest $request, bool $isNew): array
    {
        $errors = [];

        if ($isNew && null === $request->id) {
            $errors['id'] = 'Numéro de table obligatoire.';
        } elseif (null !== $request->id && ($request->id < 1 || $request->id > 999)) {
            $errors['id'] = 'Numéro de table invalide (1 à 999).';
        }

        if ($isNew && null === $request->seats) {
            $errors['seats'] = 'Capacité obligatoire.';
        } elseif (null !== $request->seats && ($request->seats < 1 || $request->seats > 30)) {
            $errors['seats'] = 'Capacité invalide (1 à 30 places).';
        }

        if (null !== $request->shape && !\in_array($request->shape, RestaurantTable::SHAPES, true)) {
            $errors['shape'] = 'Forme invalide (round, square ou rect).';
        }

        if (null !== $request->x && \abs((float) $request->x) > 100) {
            $errors['x'] = 'Position x invalide (-100 à 100).';
        }
        if (null !== $request->z && \abs((float) $request->z) > 100) {
            $errors['z'] = 'Position z invalide (-100 à 100).';
        }

        if (null !== $request->zone && ('' === $request->zone || \mb_strlen($request->zone) > 40)) {
            $errors['zone'] = 'Zone invalide (1 à 40 caractères).';
        }

        return $errors;
    }
}
