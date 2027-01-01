<?php

namespace App\Repository;

use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\PasswordUpgraderInterface;

/**
 * Chargement des employés pour le firewall « main ».
 *
 * Le provider d'entité de Symfony lit ici via findOneBy(['identifiant' => …])
 * (voir property: identifiant dans config/packages/security.yaml).
 *
 * @extends ServiceEntityRepository<User>
 */
final class UserRepository extends ServiceEntityRepository implements PasswordUpgraderInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, User::class);
    }

    /** Ré-hache le mot de passe au login si l'algorithme de hachage a changé. */
    public function upgradePassword(PasswordAuthenticatedUserInterface $user, string $newHashedPassword): void
    {
        if (!$user instanceof User) {
            throw new UnsupportedUserException(sprintf('Instances « %s » non prises en charge.', get_debug_type($user)));
        }

        $user->setHashedPassword($newHashedPassword);
        $this->getEntityManager()->flush();
    }
}
