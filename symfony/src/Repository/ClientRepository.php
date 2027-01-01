<?php

namespace App\Repository;

use App\Entity\Client;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Fiches clients (recherche par contact pour la réservation,
 * puis pour le futur CRUD de l'espace employé).
 *
 * @extends ServiceEntityRepository<Client>
 */
final class ClientRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Client::class);
    }

    /**
     * Retrouve une fiche existante par contact : e-mail (insensible à la
     * casse) d'abord, sinon téléphone. Renvoie null si aucune fiche ne
     * correspond — l'appelant en crée alors une nouvelle.
     */
    public function findOneMatching(string $email, string $telephone): ?Client
    {
        $qb = $this->createQueryBuilder('c');
        $parts = [];
        if ('' !== $email) {
            $parts[] = $qb->expr()->eq('LOWER(c.email)', ':email');
            $qb->setParameter('email', strtolower($email));
        }
        if ('' !== $telephone) {
            $parts[] = $qb->expr()->eq('c.telephone', ':telephone');
            $qb->setParameter('telephone', $telephone);
        }
        if (!$parts) {
            return null;
        }

        return $qb->andWhere($qb->expr()->orX(...$parts))
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }
}
