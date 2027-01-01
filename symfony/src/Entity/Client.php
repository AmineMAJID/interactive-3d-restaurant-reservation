<?php

namespace App\Entity;

use App\Repository\ClientRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Fiche client (cahier des charges : « Client : nom et contact »).
 *
 * La même fiche est réutilisée d'une réservation à l'autre quand le contact
 * correspond (e-mail insensible à la casse, sinon téléphone) : voir
 * ClientRepository::findOneMatching().
 */
#[ORM\Entity(repositoryClass: ClientRepository::class)]
#[ORM\Table(name: 'client')]
#[ORM\Index(name: 'client_nom_idx', columns: ['nom'])]
#[ORM\Index(name: 'client_email_idx', columns: ['email'])]
#[ORM\Index(name: 'client_telephone_idx', columns: ['telephone'])]
class Client
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 80)]
    private string $nom;

    /** Au moins un des deux contacts doit être renseigné (validé par le formulaire appelant). */
    #[ORM\Column(length: 20, nullable: true)]
    private ?string $telephone = null;

    #[ORM\Column(length: 120, nullable: true)]
    private ?string $email = null;

    public function __construct(string $nom, ?string $telephone = null, ?string $email = null)
    {
        $this->nom = $nom;
        $this->telephone = $telephone;
        $this->email = $email;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNom(): string
    {
        return $this->nom;
    }

    public function setNom(string $nom): void
    {
        $this->nom = $nom;
    }

    public function getTelephone(): ?string
    {
        return $this->telephone;
    }

    public function setTelephone(?string $telephone): void
    {
        $this->telephone = $telephone;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(?string $email): void
    {
        $this->email = $email;
    }

    /** @return array{id: int|null, nom: string, telephone: string|null, email: string|null} */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'nom' => $this->nom,
            'telephone' => $this->telephone,
            'email' => $this->email,
        ];
    }
}
