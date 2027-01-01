# Rapport de projet — « Gestion des réservations d'un restaurant »

**Application** : La Table d'Or — réservation de table en 3D + espace employé
**Stack** : PHP 8.2 / Symfony 7.4 / Doctrine ORM 3.8 / Twig / Three.js
**Date** : janvier 2026 — branche `arena/bd46744f-interactive-3d-restaurant-rese`

---

## 1. Contexte et objectifs

Le cahier des charges décrit la gestion des réservations d'un restaurant dont
l'acteur principal est l'**employé d'accueil**. Il doit pouvoir :

1. se connecter et se déconnecter ;
2. gérer les tables (numéro et capacité) ;
3. gérer les fiches clients (nom et contact) ;
4. rechercher les tables disponibles pour une date, un créneau et un nombre de personnes ;
5. créer une réservation et l'associer à une table et un client ;
6. modifier ou annuler une réservation ;
7. enregistrer le statut : **confirmée**, **honorée** ou **annulée** ;
8. afficher le **planning journalier** et filtrer par table ou statut.

**Modèle de données indicatif** : Utilisateur (identifiant, mot de passe haché),
Table, Client, Réservation (client, table, date, créneau, nombre de personnes).

**Règles de gestion** : le nombre de personnes ne dépasse pas la capacité de la
table ; les créneaux durent 2 heures sans chevauchement ; une réservation
**annulée ne bloque plus** la table ; validation des champs ; contrôle d'accès ;
mots de passe **hachés** ; suppression impossible si des données sont liées.

Le projet initial fournissait une réservation publique en 3D (salle dessinée
avec Three.js, choix de la table au clic) — conservée et enrichie.

## 2. Architecture

```
symfony/
├── src/
│   ├── Entity/        6 entités Doctrine (User, Client, RestaurantTable,
│   │                  Reservation, ReservationStatus, MenuItem)
│   ├── Repository/    3 repositories (User, Client, MenuItem)
│   ├── Dto/           5 objets de requête validés (création/modification)
│   ├── Service/       5 services métier + BookingException
│   ├── Controller/    9 contrôleurs (public + /admin + carte)
│   ├── Command/       2 commandes console
│   └── Kernel.php
├── migrations/        13 migrations (000000 → 000012)
├── config/            security.yaml (firewall, rôles), bundles, asset mapper
├── templates/         Twig : base, réservation, carte, admin, login
├── assets/            JS/CSS sans bundler : scène 3D, accueil, carte, admin,
│                      thèmes clair/sombre, 20 photos de plats
├── data/              tables.json (plan de salle) + menu.json (carte initiale)
└── tests/             9 suites PHPUnit (~35 tests d'intégration)
```

**Choix structurants**

- **Symfony comme référence** : une seule source de vérité métier ; le dossier
  `src/` (aperçu Next.js) est un prototype aligné sur les mêmes règles.
- **Contrôleurs minces, services épais** : toute la logique est dans
  `src/Service`, testable sans HTTP.
- **Asset Mapper** (pas de Webpack) : JS/CSS servis directement, cohérent avec
  une équipe de petite taille.
- **Heure du restaurant** : tous les calculs passent par `ClockInterface` avec
  fuseau `Europe/Paris` — le serveur peut être n'importe où.

## 3. Modèle de données

| Table | Contenu clé | Notes |
|---|---|---|
| `restaurant_table` | **id = numéro affiché** (non auto), seats, shape, x, z, zone | le numéro est immuable (identité) |
| `client` | nom, telephone?, email? | index de recherche ; un contact = une fiche |
| `reservation` | reference (8 hex unique), client_id (obligatoire), table_id, reservation_date, **start_minutes**, guests, notes, created_at, **status** | index `(date, table)` pour le conflit de créneau |
| `app_user` | identifiant unique, password (haché), roles JSON | comptes employés |
| `menu_item` | name, description, price DECIMAL(8,2), category, tags JSON, signature, image? | la carte, administrable |

Machine à états de `reservation.status` :
`confirmée → honorée | annulée` ; honorée et annulée sont **définitives**.

## 4. Fonctionnalités livrées

### 4.1 Parcours client (public)

- **Accueil animé** (`/`) : « Bienvenue dans notre restaurant », orbes dorés,
  étincelles, apparition décalée ; boutons **Réserver une table** (la scène 3D
  se charge à la demande) et **Voir la carte**.
- **Réservation 3D** : salle en Three.js (tables rondes/carrées/rectangulaires
  par zone, légende libre/réservée/trop petite), filtres date/heure/convives,
  formulaire validé, confirmation avec référence.
- **Page Carte** (`/carte`) : onglets par catégorie (Entrées, Plats, Desserts,
  Boissons, Menus & Formules, navigation clavier), filtres rapides cumulables
  (Végétarien, Sans gluten, Épicé, Nouveau), **une photo par plat** (repli
  automatique sur la photo de catégorie), prix en **DH**, bouton
  « Réserver une table » toujours accessible (en-tête collant + bas de page).

### 4.2 Espace employé (`/admin`, protégé)

- **Authentification** (`/login`) : CSRF, mots de passe hachés
  (argon2id/bcrypt), erreurs en français, `app:create-user` pour créer les comptes.
- **Planning** : journée par défaut (heure de Paris), filtres table/statut
  combinables, résumé du jour indépendant des filtres, actions par réservation
  (Honorée / Annuler / Modifier).
- **Tables** : création, modification (places, forme, zone, position 3D),
  suppression bloquée si réservations liées, numéro immuable.
- **Clients** : CRUD + recherche instantanée (nom, téléphone, e-mail),
  unicité du contact, suppression bloquée si réservations.
- **Réservations** : consultation par référence, modification partielle
  re-validée (auto-exclusion du conflit), changement de statut contrôlé,
  annulation logique (statut, jamais de suppression physique).
- **Carte** : 4ᵉ onglet — ajout, modification (étiquettes, signature, image),
  suppression ; la page publique reflète les changements immédiatement.

### 4.3 Recherche de disponibilité

`GET /api/availability?date&time&guests` : avec `guests`, ne renvoie que les
tables **libres de capacité suffisante** (recherche du cahier des charges) ;
sans `guests`, toutes les tables avec leur état (vue 3D).

## 5. Sécurité

| Mesure | Implémentation |
|---|---|
| Contrôle d'accès | `access_control: ^/admin → ROLE_EMPLOYEE` — une règle protège toutes les API de gestion et l'interface. |
| Mots de passe | Hachés (`UserPasswordHasherInterface`), jamais en clair ; ré-hachage automatique au login si l'algorithme évolue (`PasswordUpgraderInterface`). |
| CSRF | Token sur le formulaire de login ; toutes les API d'administration exigent `Content-Type: application/json` (un formulaire tiers ne peut pas poster du JSON). |
| Injection SQL | Requêtes paramétrées (Doctrine DQL/QueryBuilder) partout. |
| XSS | Sorties échappées côté Twig et côté JS (`esc()`). |
| Validation | Deux couches : attributs Symfony sur les DTO + règles métier dans les services ; erreurs par champ, en français. |

## 6. Tests

9 suites PHPUnit, stratégie **intégration** : chaque test boote le kernel,
réinitialise le schéma (SchemaTool) et joue de vraies requêtes HTTP :

- `AuthTest` (connexion, déconnexion, protection, hachage) ;
- `ReservationTest` (création, capacité, chevauchement 409, créneaux) ;
- `ReservationStatusTest` / `ReservationUpdateTest` (transitions, re-validation) ;
- `TableAdminTest` / `ClientAdminTest` / `MenuAdminTest` (CRUD + validation + accès) ;
- `PlanningTest` (tri, filtres, résumé, paramètres invalides) ;
- `AvailabilityTest` (recherche par convives, annulée libère) ;
- `CarteTest` (accueil animé, organisation carte, photos, boutons réserver).

## 7. Migrations (13)

Création initiale + seed du plan de salle → comptes employés → fiches clients
(avec migration des contacts dénormalisés) → statut → carte (schéma, seed,
colonne image, photos, conversion prix en dirhams). Motif respecté : les
requêtes `addSql()` s'exécutant avant le diff de schéma, schéma et données
sont des migrations séparées.

## 8. Interface et thèmes

Deux thèmes complets au choix (bouton ☀️/🌙 sur chaque page, choix persisté,
appliqué avant le premier rendu) :

- **Sombre** (défaut) : ambiance bougie, or et bois foncé ;
- **Clair** : ivoire/crème, encre brune, or antique.

Le style sombre d'origine n'a jamais été altéré : le thème clair est une
couche `html[data-theme='light']` par-dessus les variables existantes.

## 9. Exécution

```bash
cd symfony
composer install
php bin/console doctrine:migrations:migrate -n
php bin/console app:create-user accueil            # compte employé
php bin/phpunit                                     # ~35 tests
symfony serve                                       # http://localhost:8000
```

## 10. Limites connues et perspectives

- **P2 (hors cahier des charges)** : e-mail de confirmation, rate limiting de
  l'API publique, export CSV du planning, journal d'audit des modifications.
- **Décision d'architecture en suspens** : supprimer ou maintenir l'aperçu
  Next.js (`src/`) aligné sur les règles métier.
- **Montée en charge** : SQLite (dev) → PostgreSQL/MySQL en production (les
  migrations sont portables) ; les 20 photos de plats seraient à passer sur un
  CDN et l'upload d'images rendu possible pour l'employé.

## 11. Conclusion

Les 8 fonctionnalités exigées par le cahier des charges sont livrées, avec les
consignes transversales (validation, contrôle d'accès, hachage, suppression
conditionnelle) et ~35 tests d'intégration. Le projet a en outre été enrichi
de demandes du commanditaire : accueil animé, page Carte complète, gestion de
la carte dans l'espace employé, photos des plats, monnaie en dirhams et
sélecteur de thème clair/sombre.
