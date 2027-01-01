<?php

namespace App\Service;

use App\Dto\ClientRequest;
use App\Entity\Client;
use App\Entity\Reservation;
use App\Repository\ClientRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * CRUD des fiches clients pour l'espace employé (cahier des charges :
 * « Gérer les fiches clients » + recherche par nom/contact).
 *
 * Cohérent avec la réservation publique : un contact ne peut correspondre
 * qu'à une seule fiche (sinon la réutilisation de l'étape 2 créerait des
 * ambiguïtés). La suppression est refusée tant qu'une réservation est liée.
 */
final class ClientAdminService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ClientRepository $clients,
    ) {
    }

    /** @return list<array<string, mixed>> fiches (+ nombre de réservations liées) */
    public function list(string $q = ''): array
    {
        $qb = $this->em->createQueryBuilder()
            ->select('c')
            ->from(Client::class, 'c')
            ->orderBy('c.nom', 'ASC')
            ->addOrderBy('c.id', 'ASC');
        if ('' !== $q) {
            // Recherche insensible à la casse sur le nom, le téléphone ou l'e-mail.
            $qb->where('LOWER(c.nom) LIKE :q OR c.telephone LIKE :q OR LOWER(c.email) LIKE :q')
                ->setParameter('q', '%'.mb_strtolower($q).'%');
        }

        $counts = [];
        foreach ($this->em->getConnection()->fetchAllAssociative(
            'SELECT client_id, COUNT(*) AS n FROM reservation GROUP BY client_id'
        ) as $row) {
            $counts[(int) $row['client_id']] = (int) $row['n'];
        }

        return array_map(
            static fn (Client $client) => $client->toArray() + ['reservations' => $counts[$client->getId() ?? 0] ?? 0],
            $qb->getQuery()->getResult(),
        );
    }

    /** Consultation : la fiche et ses réservations, de la plus récente. */
    public function get(int $id): array
    {
        $client = $this->em->find(Client::class, $id)
            ?? throw new BookingException('Client inconnu.', 404);

        $reservations = $this->em->getRepository(Reservation::class)->findBy(
            ['client' => $client],
            ['reservationDate' => 'DESC', 'startMinutes' => 'DESC'],
        );

        return [
            'client' => $client->toArray(),
            'reservations' => array_map(static fn (Reservation $r) => [
                'reference' => $r->getReference(),
                'status' => $r->getStatus()->value,
                'label' => $r->getStatus()->label(),
                'date' => $r->getReservationDate()->format('Y-m-d'),
                'time' => sprintf('%02d:%02d', intdiv($r->getStartMinutes(), 60), $r->getStartMinutes() % 60),
                'tableId' => $r->getTable()->getId(),
                'guests' => $r->getGuests(),
                'notes' => $r->getNotes(),
            ], $reservations),
        ];
    }

    public function create(ClientRequest $request): Client
    {
        // À la création, un champ vide vaut « non renseigné ».
        $telephone = '' !== ($request->telephone ?? '') ? $request->telephone : null;
        $email = '' !== ($request->email ?? '') ? $request->email : null;
        $normalized = new ClientRequest($request->nom, $telephone, $email);

        $errors = $this->validate($normalized, null);
        if ($errors) {
            throw new BookingException('Vérifiez les informations du client.', 422, $errors);
        }

        // Un contact = une seule fiche, comme pour la réservation publique.
        $existing = $this->clients->findOneMatching($email ?? '', $telephone ?? '');
        if ($existing) {
            throw new BookingException(
                sprintf('Une fiche existe déjà pour ce contact (client n° %d).', $existing->getId()),
                409,
            );
        }

        $client = new Client($normalized->nom ?? '', $telephone, $email);
        $this->em->persist($client);
        $this->em->flush();

        return $client;
    }

    public function update(int $id, ClientRequest $request): Client
    {
        $client = $this->em->find(Client::class, $id)
            ?? throw new BookingException('Client inconnu.', 404);

        $errors = $this->validate($request, $client);
        if ($errors) {
            throw new BookingException('Vérifiez les informations du client.', 422, $errors);
        }

        // Modification partielle : null = inchangé, '' = effacé.
        if (null !== $request->nom) {
            $client->setNom($request->nom);
        }
        if (null !== $request->telephone) {
            $client->setTelephone('' === $request->telephone ? null : $request->telephone);
        }
        if (null !== $request->email) {
            $client->setEmail('' === $request->email ? null : $request->email);
        }

        $duplicate = $this->clients->findOneMatching($client->getEmail() ?? '', $client->getTelephone() ?? '');
        if (null !== $duplicate && $duplicate->getId() !== $client->getId()) {
            throw new BookingException(
                sprintf('Une autre fiche (n° %d) utilise déjà ce contact.', $duplicate->getId()),
                409,
            );
        }

        $this->em->flush();

        return $client;
    }

    public function delete(int $id): void
    {
        $client = $this->em->find(Client::class, $id)
            ?? throw new BookingException('Client inconnu.', 404);

        // Toutes réservations confondues (même annulées) : la clé étrangère
        // reservation ← client interdit la suppression.
        $count = $this->em->getRepository(Reservation::class)->count(['client' => $client]);
        if ($count > 0) {
            throw new BookingException(
                sprintf('Suppression impossible : %d réservation(s) liée(s) à ce client.', $count),
                409,
            );
        }

        $this->em->remove($client);
        $this->em->flush();
    }

    /**
     * Valide la requête. $existing = fiche en modification (les champs non
     * fournis gardent leur valeur actuelle pour le contrôle « au moins un contact »).
     *
     * @return array<string, string> erreurs par champ fautif
     */
    private function validate(ClientRequest $request, ?Client $existing): array
    {
        $errors = [];

        if (null !== $request->nom) {
            $length = mb_strlen($request->nom);
            if ($length < 2 || $length > 80) {
                $errors['nom'] = 'Nom invalide (2 à 80 caractères).';
            }
        } elseif (!$existing) {
            $errors['nom'] = 'Nom obligatoire.';
        }

        if (null !== $request->telephone && '' !== $request->telephone
            && !preg_match('/^(?=(?:\D*\d){8})\+?[0-9 .()-]{8,20}$/', $request->telephone)) {
            $errors['telephone'] = 'Numéro de téléphone invalide.';
        }

        if (null !== $request->email && '' !== $request->email
            && (!preg_match('/^[^\s@]+@[^\s@]+\.[^\s@]+$/', $request->email) || mb_strlen($request->email) > 120)) {
            $errors['email'] = 'Adresse e-mail invalide.';
        }

        // Cahier des charges : « Client : nom et contact » — au moins un contact.
        $telephone = $request->telephone ?? $existing?->getTelephone() ?? '';
        $email = $request->email ?? $existing?->getEmail() ?? '';
        if ('' === $telephone && '' === $email) {
            $errors['contact'] = 'Renseignez au moins un contact (téléphone ou e-mail).';
        }

        return $errors;
    }
}
