# Documentation du code PHP — La Table d'Or

> **Périmètre** : ce document explique **chaque fichier PHP** de l'application
> `symfony/src` (et les migrations de `symfony/migrations`). Il ne couvre ni le
> JavaScript, ni le Twig, ni le CSS — uniquement le PHP.
>
> **Comment lire** : chaque section suit le même plan — *rôle du fichier*, puis
> explication de **chaque propriété et chaque méthode**. Les extraits cités sont
> volontairement courts : ouvre le fichier correspondant pour le code intégral.

---

## Sommaire

1. [Noyau — `src/Kernel.php`](#1-noyau--srckernelphp)
2. [Entités Doctrine — `src/Entity/`](#2-entités-doctrine--srcentity)
3. [Repositories — `src/Repository/`](#3-repositories--srcrepository)
4. [DTO (objets de requête) — `src/Dto/`](#4-dto-objets-de-requête--srcdto)
5. [Exception métier — `src/Service/BookingException.php`](#5-exception-métier--srcservicebookingexceptionphp)
6. [Services métier — `src/Service/`](#6-services-métier--srcservice)
7. [Contrôleurs — `src/Controller/`](#7-contrôleurs--srccontroller)
8. [Commandes console — `src/Command/`](#8-commandes-console--srccommand)
9. [Migrations — `migrations/`](#9-migrations--migrations)

---

## 1. Noyau — `src/Kernel.php`

**Rôle** : cœur de l'application Symfony. Grâce à `MicroKernelTrait`, la
configuration (bundles, routes, services) est lue directement dans
`config/` — il n'y a presque rien à écrire ici.

| Élément | Explication |
|---|---|
| `use MicroKernelTrait` | Active la configuration par fichiers PHP/YAML de `config/` (bundles dans `config/bundles.php`, packages dans `config/packages/*.yaml`). |
| `build(ContainerBuilder $container)` | Point d'extension du conteneur de services. Uniquement en environnement **`test`**, un *compiler pass* anonyme appelle `setUseSchemaEditorApi(true)` sur la configuration Doctrine. **Pourquoi** : les tests réinitialisent le schéma avec `SchemaTool`, qui utilise l'ancienne API de schéma — dépréciée par Doctrine ORM 3.8 ; `phpunit.dist.xml` étant en `failOnDeprecation="true"`, ce drapeau évite l'échec des tests sur cette dépréciation. |

---

## 2. Entités Doctrine — `src/Entity/`

Les entités sont les **tables de la base** mappées en classes PHP
(`#[ORM\Entity]`). Chaque propriété protégée devient une colonne
(`#[ORM\Column]`), chaque méthode est un accesseur ou un mutateur.

### 2.1 `User.php` — compte employé

Implémente `UserInterface` et `PasswordAuthenticatedUserInterface` de
Symfony Security : c'est ce qui permet la connexion par formulaire.

| Élément | Explication |
|---|---|
| `ROLE_EMPLOYEE` | Constante : rôle de base d'un employé d'accueil, utilisé par `access_control` de `security.yaml` pour protéger `/admin`. |
| `$id` | Clé primaire auto-incrémentée. |
| `$identifiant` | Identifiant de connexion, **unique** (60 caractères max) — c'est lui qui sert de « login », pas d'e-mail. |
| `$password` | Contient **le hachage** du mot de passe (argon2id/bcrypt), jamais le mot de passe en clair. |
| `$roles` | Liste de rôles stockée en JSON. |
| `__construct($identifiant, $hashedPassword, $roles)` | Reçoit **déjà haché** le mot de passe : l'entité ne manipule jamais de clair (le hachage est fait par `UserPasswordHasherInterface` dans `CreateUserCommand`). |
| `getUserIdentifier()` | Exigé par `UserInterface` : renvoie l'identifiant utilisé en session. |
| `getPassword()` | Exigé par `PasswordAuthenticatedUserInterface` : renvoie le hachage, comparé au login par le hasher. |
| `getRoles()` | Rôles stockés + `ROLE_USER` ajouté par convention Symfony, dédupliqués. |
| `eraseCredentials()` | Exigé par `UserInterface` : rien à effacer ici (aucune donnée sensible en clair conservée). |
| `setHashedPassword()` | Remplace le hachage — utilisé par `UserRepository::upgradePassword()` (ré-hachage automatique au login si l'algorithme change). |

### 2.2 `Client.php` — fiche client

| Élément | Explication |
|---|---|
| `$nom` | Nom complet (80 caractères max), indexé (`client_nom_idx`) pour la recherche. |
| `$telephone` / `$email` | Contacts **nullables** mais « au moins un » est validé par `ClientAdminService` ; indexés également. |
| `__construct($nom, $telephone, $email)` | Crée la fiche ; utilisée à la volée lors d'une réservation publique. |
| `toArray()` | Sérialise la fiche pour les réponses JSON (`id`, `nom`, `telephone`, `email`). |
| Getters/setters | Lecture et modification partielle (PATCH) des champs. |

### 2.3 `RestaurantTable.php` — table de salle

| Élément | Explication |
|---|---|
| `SHAPES` | Constante `['round','square','rect']` : les formes que la scène 3D sait dessiner ; validée par `TableAdminService`. |
| `$id` | **Clé primaire non auto-incrémentée** : c'est le **numéro affiché** de la table, choisi par le restaurateur (identité métier, référencée par les réservations). |
| `$seats`, `$shape` | Capacité et forme. |
| `$x`, `$z` | Coordonnées dans la scène 3D (`SMALLFLOAT`, position plan de salle). |
| `$zone` | Libellé de zone (« Côté fenêtre », « Terrasse »…), affiché dans l'UI et le planning. |
| `toArray()` | Sérialisation pour l'API (`id, seats, shape, x, z, zone`). |

### 2.4 `Reservation.php` — réservation

| Élément | Explication |
|---|---|
| `#[ORM\Index(reservation_slot_idx)]` | Index `(reservation_date, table_id)` : accélère la requête centrale « tables prises sur un créneau ». |
| `#[ORM\UniqueConstraint(reference_uniq)]` | La référence publique est unique. |
| `$reference` | Code à **8 caractères hexadécimaux** généré dans le constructeur : `strtoupper(bin2hex(random_bytes(4)))` — 4 octets aléatoires cryptographiques → 8 symboles. C'est ce code que le client garde et que l'employé tape. |
| `$client`, `$table` | Associations `ManyToOne` **obligatoires** (`nullable: false`) : chaque réservation pointe vers une fiche client et une table. |
| `$reservationDate` | Date d'arrivée (`DATE_IMMUTABLE`). |
| `$startMinutes` | Heure d'arrivée stockée en **minutes depuis minuit** (ex. 19 h 30 → 1170). Stocker un entier rend le contrôle de chevauchement trivial (`start ± 120`). |
| `$guests`, `$notes` | Nombre de convives et demande particulière. |
| `$status` | Enum `ReservationStatus` mappé automatiquement (`enumType:`). Valeur par défaut : **`Confirmee`** — une réservation naît confirmée. |
| `toRow()` | Ligne plate pour la commande console `app:reservations` (référence, statut, date FR, heure, table, convives, client, contacts, note). |
| Setters (`setTable`, `setClient`, `setReservationDate`, `setStartMinutes`, `setGuests`, `setNotes`, `setStatus`) | Utilisés uniquement par la **modification employé** (`ReservationService::update`) et le changement de statut. |

### 2.5 `ReservationStatus.php` — enum de statut

Enum PHP 8.1 adossé à une chaîne (`string` backing), reflétant le cahier des
charges « confirmée, honorée ou annulée ».

| Élément | Explication |
|---|---|
| `case Confirmee/Honoree/Annulee` | Les trois statuts ; la valeur (`'confirmee'`, etc.) est ce qui est stocké en base et circule en JSON. |
| `label()` | `match` renvoyant le libellé français accentué pour l'affichage. |
| `allowedNext()` | **Machine à états** : depuis `Confirmee` on peut aller vers `Honoree` ou `Annulee` ; depuis `Honoree` ou `Annulee` la liste est **vide** — les deux sont définitifs. `ReservationAdminController::changeStatus()` refuse toute transition hors de cette liste. |

### 2.6 `MenuItem.php` — plat de la carte

| Élément | Explication |
|---|---|
| `CATEGORIES` | Constante associative : identifiant → `[libellé, sous-titre]` des 5 catégories de la page Carte (Entrées, Plats, Desserts, Boissons, Menus & Formules). **Source de vérité unique** : la page publique, l'API admin et la validation s'appuient dessus. |
| `TAGS` | Liste fermée `['vegetarien','sans_gluten','epice','nouveau']` — les filtres rapides. |
| `$name` / `$description` | Intitulé (100) et description (300, vide autorisé). |
| `$price` | Colonne `DECIMAL(8,2)` — jamais de `float` en base pour l'argent. Le getter renvoie un `float`, le setter **arrondit et formate** via `number_format($price, 2, '.', '')`. |
| `$category` | Clé de `CATEGORIES`, indexée (`menu_item_category_idx`) pour le groupement par onglet. |
| `$image` | Chemin d'asset mapper (`images/menu/…`) ou URL directe ; **null = photo par défaut de la catégorie** (choisie dans le template carte). |
| `$tags` | JSON : liste d'étiquettes parmi `TAGS`. |
| `$signature` | Booléen « plat signature ★ ». |
| `toArray()` | Sérialisation complète pour l'API admin. |

---

## 3. Repositories — `src/Repository/`

Un repository encapsule les requêtes sur une entité. Tous étendent
`ServiceEntityRepository` (injection du `ManagerRegistry`).

### 3.1 `UserRepository.php`

| Méthode | Explication |
|---|---|
| `__construct` | Branche le repository sur `User::class` (Symfony le trouve via `repositoryClass` de l'entité). |
| `upgradePassword()` | Implémente `PasswordUpgraderInterface` : au login, si le hasher actuel produit un hachage « meilleur » (nouvel algorithme), Symfony fournit le **nouveau hachage** et cette méthode le persiste. Le type est contrôlé (`UnsupportedUserException` sinon). C'est ce qui rend la montée d'algorithme invisible pour les employés. |

> Le chargement au login n'a **pas** de méthode dédiée : le provider d'entité
> de `security.yaml` (`property: identifiant`) appelle `findOneBy(['identifiant' => …])`.

### 3.2 `ClientRepository.php`

| Méthode | Explication |
|---|---|
| `findOneMatching($email, $telephone)` | **Cœur de la réutilisation de fiche** : construit un `QueryBuilder` avec une condition `OR` — e-mail insensible à la casse (`LOWER(c.email) = :email`) si fourni, téléphone exact si fourni. Ne renvoie qu'**une** fiche (`setMaxResults(1)` + `getOneOrNullResult()`), ou `null` si aucun contact fourni/aucune correspondance. `ReservationService` l'appelle avant de créer une fiche : un même client ne se duplique pas. |

### 3.3 `MenuItemRepository.php`

Minime : il ne fait que brancher le repository sur `MenuItem::class`. Les
lectures de la carte utilisent les méthodes génériques `findBy()`/`find()`.

---

## 4. DTO (objets de requête) — `src/Dto/`

Un DTO transforme le JSON brut de la requête en **objet typé et readonly**,
validé avant d'atteindre la logique métier. Le pattern est identique partout :
`fromArray()` construit l'objet avec des fermetures `$text`/`$int` qui
normalisent les types (champ absent → `null`/`''`).

### 4.1 `ReservationRequest.php` — création publique

| Élément | Explication |
|---|---|
| Propriétés `readonly` | `tableId`, `date`, `time`, `guests`, `name`, `phone`, `email`, `notes`. |
| Attributs `#[Assert\…]` | Validation declarative : nom 2–80 caractères, téléphone conforme à la regex `/^(?=(\D*\d){8})\+?[0-9 .()-]{8,20}$/` (au moins 8 chiffres, caractères de mise en forme tolérés), e-mail `Email` + ≤ 120, notes ≤ 500. Les messages sont en français et deviennent les `errors` de la réponse 422. |
| `fromArray()` | `trim()` des chaînes ; valeur par défaut neutre (`0`/`''`) pour les types incorrects — la validation attribut rattrape, et `ReservationService` valide en plus date/créneau/capacité. |

### 4.2 `ReservationUpdateRequest.php` — modification employé

| Élément | Explication |
|---|---|
| Convention `null` | **null = champ non fourni** (inchangé) ; chaîne vide pour `notes` = effacement. C'est la sémantique du PATCH partiel. |
| Fermetures `$int`/`$text` | Ici plus strictes que la création : un champ **présent mais de type incorrect** (ex. `"tableId": "abc"`) lève immédiatement une `BookingException` 422 « Nombre entier attendu » — le champ n'est jamais silencieusement ignoré. |

### 4.3 `TableRequest.php` — tables (POST/PATCH)

Propriétés annulables (`id`, `seats`, `shape`, `x`, `z`, `zone`) : obligatoires
à la création (`id` + `seats`), facultatives en modification. Les valeurs
numériques ne sont acceptées que si réellement `int`/`float` en JSON.

### 4.4 `ClientRequest.php` — fiches clients

`nom`, `telephone`, `email` annulables ; même convention « null = inchangé,
chaîne vide = effacement (en modification) ou absent (à la création) ».

### 4.5 `MenuRequest.php` — plats de la carte

`name`, `description`, `category`, `image`, `tags`, `signature` annulables ;
`price` accepte `int`, `float` **ou chaîne numérique** (`"12,50"` est refusé
plus loin par `is_numeric`), normalisée en `null` si type inconnu. `tags` est
transmis **brut** (`mixed`) : le service valide qu'il s'agit bien d'une liste
de chaînes parmi `MenuItem::TAGS`, pour donner une erreur claire plutôt que
d'ignorer une valeur invalide.

---

## 5. Exception métier — `src/Service/BookingException.php`

Trois propriétés : le **message** (hérité de `RuntimeException`), le **statut
HTTP** (`422` par défaut, `404` introuvable, `409` conflit) et un tableau
**`errors` par champ fautif**. Tous les contrôleurs l'interceptent et la
transforment en `{"message": …, "errors": {…}}` — une seule convention d'erreur
pour toute l'API.

---

## 6. Services métier — `src/Service/`

Toute la logique est dans des services **finels** (non héritables) injectés
dans les contrôleurs ; les contrôleurs ne font que traduire HTTP ↔ service.

### 6.1 `ReservationService.php` — règles de réservation

| Constante | Explication |
|---|---|
| `SLOTS` | Les créneaux proposés : 12:00–14:00 et 19:00–21:30 toutes les 30 minutes. |
| `DURATION_MINUTES = 120` | Une table est occupée 2 heures (règle du cahier). |
| `MAX_DAYS = 60` | Réservation possible jusqu'à 60 jours à l'avance. |

**Constructeur** : `EntityManagerInterface` (Doctrine), `ValidatorInterface`
(attributs des DTO), `ClockInterface` (horloge PSR — testable), `ClientRepository`.

#### `availability(string $date, string $time, ?int $guests = null)`

1. Valide date/créneau via `slotErrors()` et, si `guests` fourni, la plage 1–30.
2. `takenTableIds()` donne les tables occupées ; `array_flip` en fait un
   ensemble à accès O(1).
3. **Avec `guests`** (recherche du cahier) : filtre les tables
   `seats >= guests` **et** non prises → seules les tables vraiment
   réservables sont renvoyées.
4. **Sans `guests`** (vue 3D) : toutes les tables, chacune avec un booléen
   `reserved` — la salle complète est dessinée.

#### `book(ReservationRequest $request)`

1. Recherche la table (`throw` « Table inconnue » sinon).
2. Accumule les erreurs : créneau/date (`slotErrors`), violations d'attributs
   du DTO, **capacité** (`1 ≤ guests ≤ seats` de la table).
3. `wrapInTransaction(...)` : à l'intérieur, la table est **re-chargée avec
   `LockMode::PESSIMISTIC_WRITE`** (`SELECT … FOR UPDATE`) puis le calcul des
   tables prises est refait **sous verrou** : deux demandes simultanées sur la
   même table ne peuvent pas passer toutes les deux (la seconde reçoit un 409
   « Cette table vient d'être réservée »). C'est le cœur anti-double-réservation.
4. La fiche client est récupérée via `findOneMatching()` **ou créée à la
   volée** (réutilisation par contact, cahier des charges « Réservation :
   client, table… »).
5. La réservation naît `Confirmee`, avec sa référence aléatoire et l'heure
   fournie par l'horloge.

#### `detail(Reservation $reservation)`

Tableau complet (référence, statut + libellé, date/heure recomposées, table +
zone, convives, notes, **fiche client**) pour le dialog de modification de
l'interface employé.

#### `update(Reservation $reservation, ReservationUpdateRequest $request)`

1. **Annulée = définitive** : refus immédiat (422).
2. Fusionne les valeurs : champs fournis sinon valeurs actuelles
   (`$finalDate`, `$finalTime`, `$finalGuests`).
3. Valide le créneau seulement si date/heure changent, résout la nouvelle
   table et le nouveau client (404 si inconnus), re-valide la capacité si
   convives ou table changent.
4. Contrôle de chevauchement **si et seulement si** date, heure ou table
   changent — en passant `$exclude = $reservation` à `takenTableIds()` : la
   réservation **s'exclut elle-même** du contrôle (sinon elle se trouverait
   elle-même en conflit).
5. Applique les setters et `flush()`.

#### `takenTableIds(string $date, string $time, ?Reservation $exclude = null)` (privé)

DQL : sélectionne `IDENTITY(r.table)` des réservations
`date = :date AND status <> :cancelled AND startMinutes > :min AND < :max`
(`min/max = start ± 120`). **Une réservation annulée ne bloque plus la table**
(exclusion `<> :cancelled` — règle du cahier des charges). Paramètre `:excluded`
ajouté dynamiquement pour la modification. La conversion `intval()` sur le
résultat évite les identifiants en chaîne selon les pilotes.

#### `toMinutes()` / `toTime()` (privés)

Conversions aller-retour `'19:30'` ↔ `1170`.

#### `slotErrors()` (privé)

Validation de créneau : date **exactement** au format `Y-m-d` (le `!` de
`createFromFormat` réinitialise l'heure), non passée (comparaison de chaînes
ISO, sûre), dans les 60 jours ; créneau dans `SLOTS` et, pour le jour courant,
non déjà passé. L'heure de référence est **`Europe/Paris`** (heure du
restaurant), pas celle du serveur.

### 6.2 `PlanningService.php` — planning journalier

| Méthode | Explication |
|---|---|
| `daily($date, ?$tableId, $status)` | 1) Date vide = **jour courant à `Europe/Paris`** ; seule la **forme** de la date est validée (un planning consulte aussi le passé, contrairement à la réservation). 2) `status` converti via `ReservationStatus::tryFrom()` (422 si inconnu) ; `tableId` résolu (404 si inconnue). 3) QueryBuilder avec **`join('r.client','c')` + `join('r.table','t')`** : un seul SQL avec jointures (pas de requêtes N+1), tri par `startMinutes` puis `t.id`, filtres conditionnels (`andWhere` seulement si fournis). 4) Le **résumé** (confirmées/honorées/annulées/total) est calculé par un `COUNT(*) GROUP BY status` SQL **sans tenir compte des filtres** : les compteurs du jour restent vrais même quand la liste est filtrée. 5) `present()` met chaque réservation au format de l'UI (référence, statut, heure, table + zone, convives, notes, `createdAt`, fiche client). |

### 6.3 `TableAdminService.php` — CRUD tables

| Méthode | Explication |
|---|---|
| `list()` | Compte les réservations liées par un SQL `GROUP BY table_id` (un compteur par table, affiché dans l'admin), puis `findBy([], ['id' => 'ASC'])`. |
| `create()` | Valide (numéro 1–999, capacité 1–30, forme whitelist, position ±100, zone ≤ 40), refuse un numéro **déjà utilisé** (409 — double contrôle : recherche puis capture de `UniqueConstraintViolationException`, course possible entre deux requêtes), crée avec valeurs 3D par défaut. |
| `update()` | 404 si inconnue ; validation ; **modification partielle** (seuls les champs non nuls sont appliqués) ; le numéro est absent du PATCH : **immuable** (identité métier). |
| `delete()` | Refus (409) si **une seule** réservation liée — toutes statuses confondus, même annulées (consigne « suppression si aucune donnée liée » + historique conservé). |
| `validate()` (privé) | Renvoie les erreurs **par champ** — pas d'exception à la première erreur : l'UI peut afficher tous les problèmes d'un coup. |

### 6.4 `ClientAdminService.php` — CRUD clients

| Méthode | Explication |
|---|---|
| `list($q)` | QueryBuilder trié par nom ; si `$q`, `LIKE` insensible à la casse sur nom **ou** téléphone **ou** e-mail (recherche de l'admin) ; compteurs de réservations comme pour les tables. |
| `get($id)` | La fiche **et** ses réservations (triées de la plus récente) — vue « détail client ». |
| `create()` | Normalise (chaîne vide → null), valide, refuse un **contact déjà présent** (409 avec le n° de la fiche existante) : cohérent avec la réutilisation de la réservation publique — un contact = une fiche. |
| `update()` | Convention null/chaîne vide ; après application, recontrôle l'unicité du contact **en excluant la fiche elle-même** (`$duplicate->getId() !== $client->getId()`). |
| `delete()` | Refus si réservations liées (409), comme les tables. |
| `validate()` (privé) | Nom 2–80 (obligatoire à la création), regex téléphone et e-mail, et **règle « au moins un contact »** calculée sur les valeurs finales (fournies ou, en modification, actuelles). |

### 6.5 `MenuAdminService.php` — CRUD carte

| Méthode | Explication |
|---|---|
| `list()` | Tous les plats (`findBy id ASC`), **groupés par catégorie** selon `MenuItem::CATEGORIES` — même structure que la page publique : l'admin affiche les catégories même vides. |
| `create()` | Valide (nom obligatoire ≤ 100, description ≤ 300, prix numérique 0,01–1000, catégorie dans la whitelist, tags = liste valide) puis construit l'entité ; `image` vide → `null` (photo de catégorie). |
| `update()` | 404 si inconnu ; modification partielle champ par champ ; `'' === $image` → **retour à la photo de catégorie** (effacement explicite). |
| `delete()` | Toujours autorisé : un plat ne porte aucune donnée liée. |
| `validate()` (privé) | `is_numeric` pour le prix, `array_values($tags) === $tags` (liste non associative) + appartenance à `TAGS` pour chaque étiquette. |

---

## 7. Contrôleurs — `src/Controller/`

Tous les contrôleurs d'API suivent la même trame : **routes par attributs
`#[Route(...)]`**, corps JSON obligatoire (`parseBody()` → 415/400), appel au
service, `BookingException` → `error()`. Sous `/admin`, la protection est
**globale** (`access_control` de `security.yaml` : `^/admin` → `ROLE_EMPLOYEE`),
aucune vérification individuelle n'est nécessaire.

### 7.1 `ReservationController.php` — partie publique

| Méthode | Route | Explication |
|---|---|---|
| `index()` | `GET /` | Rend le template `reservation/index.html.twig` (écran d'accueil animé + montée de la 3D au clic). |
| `availability()` | `GET /api/availability` | Parse manuel de `guests` (`filter_var FILTER_VALIDATE_INT`) : « abc » → 422 propre **au lieu** d'une exception d'`InputBag` ; délègue au service. |
| `create()` | `POST /api/reservations` | Exige `Content-Type: application/json` (anti-CSRF par conception : un formulaire d'un autre site ne peut pas poster du JSON), `ReservationRequest::fromArray()` puis `book()`. Retour **201** avec `reference`. |
| `error()` (privé) | — | Normalise toute erreur en `{"message", "errors"}`. |

### 7.2 `SecurityController.php` — connexion/déconnexion

| Méthode | Explication |
|---|---|
| `login()` | `GET|POST /login`. Le **firewall** intercepte le POST (aucun code de vérification ici) ; le contrôleur prépare le template : `AuthenticationUtils` fournit la **dernière saisie** (`lastUsername`) et le **code d'erreur** (`getMessageKey()` → message français « Identifiant ou mot de passe incorrect. ») ; si l'utilisateur est **déjà connecté**, redirection vers `/admin` ; `CsrfTokenManagerInterface` fournit le token du formulaire (`_csrf_token`). |
| `logout()` | `GET /logout` : jetée par le firewall (`logout:` de security.yaml) — le corps `LogicException` n'est jamais exécuté, c'est une garde. |

### 7.3 `AdminController.php` — espace employé

| Méthode | Explication |
|---|---|
| `__invoke()` | `GET /admin`. Fournit au template `today` (date du jour à `Europe/Paris`), `slots` et `statuses` (depuis `ReservationService::SLOTS` / `ReservationStatus`) en JSON dans des attributs `data-*` — l'interface JS n'a plus rien à deviner. |

### 7.4 `CarteController.php` — page publique de la carte

| Méthode | Explication |
|---|---|
| `__construct(MenuItemRepository)` | Injection du repository (carte **lue en base**, administrable). |
| `index()` | `GET /carte`. Lit tous les plats et les **groupe par catégorie** dans l'ordre de `MenuItem::CATEGORIES` (`array_filter` sur `getCategory()`), puis rend le template. |

### 7.5 `PlanningController.php`

| Méthode | Explication |
|---|---|
| `daily()` | `GET /admin/planning?date=&tableId=&status=`. `$request->query->getInt('tableId') ?: null` : « 0 »/absent = pas de filtre. Délègue à `PlanningService::daily()`. |

### 7.6 `TableAdminController.php` / 7.7 `ClientAdminController.php`

CRUD en miroir pour tables et clients :

| Méthode | Route | Explication |
|---|---|---|
| `list()` | `GET /admin/tables` ou `/clients` | Liste (avec compteurs) ; pour les clients, `?q=` recherche. |
| `create()` | `POST …` | Corps JSON → DTO → service. Retour **201**. |
| `show()` (clients) | `GET /admin/clients/{id}` | Fiche + réservations liées. |
| `update()` | `PATCH …/{id}` | Modification partielle via le DTO. |
| `delete()` | `DELETE …/{id}` | Refus 409 si données liées (décidé par le service). |
| `parseBody()` / `error()` (privés) | — | Identiques dans tous les contrôleurs : JSON obligatoire, normalisation des erreurs. |

### 7.8 `MenuAdminController.php`

| Méthode | Route | Explication |
|---|---|---|
| `list()` | `GET /admin/menu` | Carte groupée par catégorie, **enrichie d'`imageUrl`/`fallbackUrl`** : les chemins sont résolus **côté serveur** par `Packages::getUrl()` (le gestionnaire d'assets de Symfony) — même mécanisme que la page `/carte`, donc URLs correctes quel que soit le préfixe/la version ; si le champ `image` est vide, `imageUrl` = photo de catégorie ; s'il commence par `http`, il est utilisé tel quel (URL externe). |
| `create()` / `update()` / `delete()` | `POST/PATCH/DELETE /admin/menu/items[/{id}]` | Comme les autres CRUD ; `ok()` retourne le JSON avec **`JSON_PRESERVE_ZERO_FRACTION`** activé **avant** `setData()` : les prix restent des floats (`9.0` et non `9`) pour tous les clients de l'API. |

### 7.9 `ReservationAdminController.php` — réservations côté employé

| Méthode | Route | Explication |
|---|---|---|
| `show()` | `GET /admin/reservations/{reference}` | Détail complet (via `detail()`). |
| `update()` | `PATCH /admin/reservations/{reference}` | Modification partielle (date, heure, table, convives, client, notes) — re-validation complète dans le service. |
| `changeStatus()` | `PATCH …/{reference}/status` | Lit `{"status": "…"}` ; `ReservationStatus::tryFrom()` (422 si inconnu) ; **`allowedNext()`** décide des transitions licites — message explicite (« une réservation honorée est définitive… »). |
| `cancel()` | `DELETE …/{reference}` | **Annulation logique** : passe le statut à `annulee`, **jamais de suppression physique** (l'historique reste) ; **idempotente** (annuler une réservation déjà annulée réussit sans erreur). La libération du créneau est un effet du calcul `status <> 'annulee'` dans `takenTableIds()`. |
| `find()` (privé) | — | Cherche par référence ; 404 sinon. |

---

## 8. Commandes console — `src/Command/`

### 8.1 `CreateUserCommand.php` — `app:create-user`

1. `configure()` : argument **`identifiant`** requis, option `--password` (alias `-p`).
2. Sans `--password` et en mode **non interactif** → erreur claire (pas de blocage en CI).
3. Interactif → `askHidden()` : le mot de passe **ne s'affiche pas** à l'écran.
4. Validations : identifiant 3–60 caractères, mot de passe ≥ 8 caractères, **identifiant non déjà utilisé**.
5. Hachage : `$this->hasher->hashPassword($user, $plain)` — l'**algorithme est celui de `security.yaml`** (argon2id si disponible, sinon bcrypt) ; l'entité ne reçoit que le hachage.

### 8.2 `ListReservationsCommand.php` — `app:reservations`

Liste toutes les réservations triées par date puis heure dans une table
console `SymfonyStyle` ; chaque ligne vient de `Reservation::toRow()` —
utile pour vérifier la base sans SQL.

---

## 9. Migrations — `migrations/`

Chaque fichier versionne la base (`doctrine:migrations:migrate`). Motif récurrent :
**les requêtes `addSql()` s'exécutent avant le diff de schéma** de leur propre
migration — d'où les paires *schéma puis données*.

| Version | Rôle |
|---|---|
| `000000` | **Schéma initial** : `restaurant_table` (id = numéro, seats, shape, x, z, zone) et `reservation` (référence unique, dates immuables, `start_minutes`, contacts d'époque, index de créneau, clé étrangère table). Écrite avec l'API Schema : portable SQLite/MySQL/PostgreSQL. |
| `000001` | **Données** : insertion du plan de salle depuis `data/tables.json`. |
| `000002` | **Schéma** : table `app_user` (identifiant unique, hachage, rôles JSON). |
| `000003` | **Schéma** : table `client` + colonne `client_id` sur `reservation`. |
| `000004` | **Données** : création des fiches clients depuis les contacts dénormalisés (`name/phone/email` des réservations) et rattachement de chaque réservation à sa fiche. |
| `000005` | **Schéma** : `client_id` passe en non-null (client obligatoire) ; les anciennes colonnes contacts de `reservation` sont supprimées. |
| `000006` | **Schéma** : colonne `status` (chaîne 12) sur `reservation` + index. |
| `000007` | **Schéma** : table `menu_item` (carte). |
| `000008` | **Données** : insertion de la carte initiale depuis `data/menu.json`. |
| `000009` | **Schéma** : colonne `image` (nullable) sur `menu_item`. |
| `000010` | **Données** : photos dédiées de la carte initiale. |
| `000011` | **Données** : conversion des prix de la carte initiale en dirhams (×10, repositionnés depuis `menu.json` — plats initiaux uniquement). |
| `000012` | **Données** : photos dédiées supplémentaires. |

---

### Aide-mémoire des choix d'architecture

- **Contrôleurs minces, services épais** : la logique est testable sans HTTP.
- **Erreurs normalisées** : une seule `BookingException` → une seule forme JSON.
- **Validation en deux couches** : attributs Symfony sur les DTO (format des champs)
  + validation métier dans les services (capacité, créneaux, transitions, unicités).
- **Jamais de suppression physique** d'une réservation : statut `annulée` ;
  les tables/clients/plats ne sont supprimables qu'**sans données liées**.
- **Horloge injectée** (`ClockInterface`) : les tests peuvent figer le temps.
- **Verrou pessimiste** en transaction : la double réservation est impossible
  même sous requêtes simultanées.
