<?php

namespace App\Entity;

use App\Repository\UserRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Compte employé d'accueil.
 *
 * Cahier des charges : « Utilisateur : identifiant, mot de passe haché ».
 * L'entité ne reçoit jamais de mot de passe en clair : le hachage est fait
 * avant construction (UserPasswordHasherInterface::hashPassword).
 */
#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: 'app_user')]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    /** Rôle de base d'un employé d'accueil. */
    public const ROLE_EMPLOYEE = 'ROLE_EMPLOYEE';

    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    /** Identifiant de connexion (unique). */
    #[ORM\Column(length: 60, unique: true)]
    private string $identifiant;

    /** Mot de passe déjà haché (argon2id ou bcrypt selon la plateforme). */
    #[ORM\Column]
    private string $password;

    /** @var list<string> */
    #[ORM\Column(type: Types::JSON)]
    private array $roles;

    /** @param list<string> $roles */
    public function __construct(
        string $identifiant,
        string $hashedPassword,
        array $roles = [self::ROLE_EMPLOYEE],
    ) {
        $this->identifiant = $identifiant;
        $this->password = $hashedPassword;
        $this->roles = $roles;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getIdentifiant(): string
    {
        return $this->identifiant;
    }

    /** Remplace le hachage (ré-hachage automatique au login après changement d'algorithme). */
    public function setHashedPassword(string $hashedPassword): void
    {
        $this->password = $hashedPassword;
    }

    /** Identifiant utilisé par Symfony pour la session (UserInterface). */
    public function getUserIdentifier(): string
    {
        return $this->identifiant;
    }

    public function getPassword(): ?string
    {
        return $this->password;
    }

    /** @return list<string> */
    public function getRoles(): array
    {
        return array_values(array_unique([...$this->roles, 'ROLE_USER']));
    }

    public function eraseCredentials(): void
    {
        // Rien à effacer : l'entité ne conserve jamais le mot de passe en clair.
    }
}
