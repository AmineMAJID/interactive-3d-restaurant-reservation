# La Table d’Or — réservation 3D (Symfony 7.4 / PHP)

## Lancer le projet

Prérequis : PHP 8.2 ou plus (extension `pdo_sqlite`) et Composer.

```bash
cd symfony
composer install
php bin/console doctrine:migrations:migrate -n
symfony serve
# sans la CLI Symfony :
php -S 127.0.0.1:8000 -t public public/index.php
```

Puis ouvrir http://127.0.0.1:8000.

Par défaut la base est un fichier SQLite (aucune installation). Pour MySQL ou
PostgreSQL, définir `DATABASE_URL` dans un fichier `.env.local`, puis relancer les migrations.
Avec SQLite, `doctrine:schema:validate` signale un faux écart sur `restaurant_table`
(SQLite considère toute clé primaire entière comme auto-incrémentée) : sans conséquence.

## Commandes utiles

```bash
php bin/console app:create-user <identifiant>   # compte employé (mot de passe haché)
php bin/console app:reservations                # liste des réservations
php bin/phpunit                                 # tests
```

## Organisation

| Fichier | Rôle |
| --- | --- |
| `src/Controller/ReservationController.php` | Page et API JSON |
| `src/Controller/CarteController.php` | Page « Voir la carte » |
| `src/Controller/SecurityController.php` | Connexion / déconnexion employé |
| `src/Service/ReservationService.php` | Règles métier, anti double réservation |
| `src/Entity/`, `src/Repository/`, `migrations/` | Tables, réservations, fiches clients, comptes employés et carte (Doctrine) |
| `data/tables.json` | Plan de salle initial |
| `data/menu.json` | Carte initiale (insertée par la migration, puis administrable dans `/admin`) |
| `assets/welcome/` | Écran d'accueil animé (avant la 3D) |
| `assets/reservation/` | Scène 3D (Three.js) et interface |
| `assets/carte/` | Onglets et filtres de la page Carte |

## Règles

- Services : 12:00–14:00 et 19:00–21:30, toutes les 30 minutes (heure de Paris).
- Une table est occupée 2 heures. Réservation jusqu’à 60 jours à l’avance.
- Chaque réservation est rattachée à une fiche client (nom, téléphone, e-mail) :
  si le contact correspond à une fiche existante, elle est réutilisée ; sinon la
  fiche est créée à la volée lors de la réservation.
- `GET /api/availability` accepte un paramètre facultatif `guests=…` : renvoie
  alors **uniquement les tables libres de capacité suffisante** (recherche du
  cahier des charges). Sans `guests`, toutes les tables sont renvoyées avec leur
  état (`reserved`), ce qu'utilise la vue 3D pour distinguer libre / réservée /
  trop petite.

- Statut d'une réservation : confirmée (par défaut) → honorée ou annulée. Une
  réservation annulée ne bloque plus la table (le créneau redevient libre) ;
  « honorée » et « annulée » sont définitives.
- Changement de statut (employé connecté) : `PATCH /admin/reservations/{référence}/status`
  avec `{"status": "honoree"}` ou `{"status": "annulee"}`. La colonne Statut
  apparaît aussi dans `php bin/console app:reservations`.

Le plan de salle est lu depuis la table `restaurant_table` : on peut y modifier la position
(`x`, `z`), le nombre de places (2, 4, 6 ou 8) et la forme (`round`, `square` = 4 places,
`rect` = 6 ou 8 places). Les créneaux sont à modifier dans `ReservationService::SLOTS`
et dans `assets/reservation/slots.js`.

## Parcours client : accueil animé et page Carte

`/` affiche d'abord un **écran d'accueil animé** (« Bienvenue dans notre restaurant »,
orbes dorés, étincelles, textes en apparition décalée) avec deux boutons :

- **Réserver une table** : l'écran s'estompe et la scène 3D se charge à la demande
  (three.js n'est téléchargé qu'au clic) ;
- **Voir la carte** : ouvre `/carte`.

`/carte` est organisée selon les bonnes pratiques d'une carte de restaurant :

- **onglets par catégorie** : Entrées, Plats, Desserts, Boissons, Menus & Formules
  (une catégorie à la fois, navigation clavier aux flèches) ;
- **filtres rapides** : Végétarien, Sans gluten, Épicé, Nouveau (cumulables,
  état vide explicite) ;
- **une photo pour chaque plat** : image dédiée définie dans l'admin ou, à
  défaut, la photo de sa catégorie (`assets/images/menu/cat-*.jpg`) ;
- **bouton « Réserver une table » toujours accessible** : fixé dans l'en-tête
  collant et rappelé en bas de page — le lien `/#reserver` saute l'accueil et
  ouvre directement la 3D.

Le contenu de la carte est **lu en base** (table `menu_item`, administrable
depuis l'onglet « Carte » de `/admin`) ; la carte initiale est insérée par la
migration depuis `data/menu.json`, comme le plan de salle depuis
`data/tables.json`. Sans JavaScript, toutes les catégories restent affichées
et les liens de réservation fonctionnent.

### Thème clair / sombre

Deux styles complets, au choix sur **toutes les pages** (bouton ☀️/🌙) :

- **Sombre** (par défaut) : le style d'origine, ambiance bougie et or ;
- **Clair** : palette ivoire/crème, encre brune et or antique — surfaces
  blanches douces, ombres chaudes, adapté à la lecture en plein jour.

Le choix est **persisté** dans le navigateur (`localStorage`) et appliqué
avant le premier rendu (aucun flash du mauvais style). Implémentation :
`assets/theme/theme.css` (variables et surcharges sous
`html[data-theme='light']`, le style sombre n'est jamais altéré) +
`assets/theme/theme.js` (bascule) + script inline dans `base.html.twig`.
Le bouton est présent sur l'accueil, la carte, l'espace employé, la
connexion et la barre d'actions de la vue 3D — la scène 3D elle-même
conserve son ambiance de salle éclairée à la bougie, seul l'habillage
s'adapte.

## Espace employé (authentification)

L'acteur du cahier des charges est l'employé d'accueil : il se connecte pour gérer
l'espace `/admin`, tandis que la réservation 3D reste publique.

- `/login` : formulaire de connexion (CSRF activé, mots de passe hachés argon2id/bcrypt).
- `/admin` : espace réservé aux employés connectés (`ROLE_EMPLOYEE`) ; modules de
  gestion : planning, tables, clients, carte.
- Déconnexion : bouton dans `/admin` (route `/logout`).

Créer le premier compte employé :

```bash
php bin/console app:create-user accueil                # mot de passe demandé interactivement
php bin/console app:create-user accueil --password 'UnMotDePasseLong12'   # non interactif
```

### Gérer les tables (employé connecté)

| Endpoint | Rôle |
| --- | --- |
| `GET /admin/tables` | Liste (avec le nombre de réservations liées) |
| `POST /admin/tables` | Création — `{"id": 21, "seats": 4}` (`shape`, `x`, `z`, `zone` facultatifs) |
| `PATCH /admin/tables/21` | Modification de `seats`, `shape`, `x`, `z`, `zone` |
| `DELETE /admin/tables/21` | Suppression — refusée si des réservations sont liées (même annulées) |

Le numéro est immuable : c'est l'identité de la table, référencée par les
réservations. Les champs 3D sont facultatifs à la création (valeurs par défaut)
et ajustables ensuite ; la scène 3D lit le plan depuis la base, tout changement
apparaît donc immédiatement côté client.

### Gérer les fiches clients (employé connecté)

| Endpoint | Rôle |
| --- | --- |
| `GET /admin/clients` | Liste triée par nom, avec compteur de réservations ; `?q=…` recherche par nom, téléphone ou e-mail (insensible à la casse) |
| `POST /admin/clients` | Création — `{"nom": "…", "telephone": "…"}` ou `{"nom": "…", "email": "…"}` (au moins un contact) |
| `GET /admin/clients/7` | Consultation : la fiche et ses réservations |
| `PATCH /admin/clients/7` | Modification de `nom`, `telephone`, `email` (champ vide `""` = effacement) |
| `DELETE /admin/clients/7` | Suppression — refusée si des réservations sont liées (même annulées) |

Un même contact (e-mail insensible à la casse ou téléphone) ne peut correspondre
qu'à une seule fiche : cohérent avec la réservation publique qui réutilise
automatiquement la fiche existante.

### Modifier ou annuler une réservation (employé connecté)

| Endpoint | Rôle |
| --- | --- |
| `GET /admin/reservations/{référence}` | Consultation : créneau, table, convives, notes, fiche client |
| `PATCH /admin/reservations/{référence}` | Modification partielle : `date`, `time`, `tableId`, `guests`, `clientId`, `notes` |
| `PATCH /admin/reservations/{référence}/status` | Statut : `{"status": "honoree"}` ou `{"status": "annulee"}` |
| `DELETE /admin/reservations/{référence}` | **Annulation** (statut « annulée », jamais de suppression physique) — idempotent |

Toutes les règles métier sont re-validées à chaque modification : capacité de la
table, créneaux de 2 h sans chevauchement (la réservation modifiée est exclue de
son propre contrôle), date pas dans le passé et dans les 60 jours, créneau
ouvert. Une réservation annulée est définitive et ne peut plus être modifiée.

### Planning journalier (employé connecté)

| Endpoint | Rôle |
| --- | --- |
| `GET /admin/planning` | Journée courante (heure de Paris) |
| `GET /admin/planning?date=YYYY-MM-DD` | Journée choisie (les jours passés sont consultables) |
| `…&tableId=4` | Filtre par table |
| `…&status=confirmee\|honoree\|annulee` | Filtre par statut (combinable avec `tableId`) |

Réponse : réservations triées par créneau puis table (créneau, table, convives,
notes, fiche client) + résumé de la journée indépendant des filtres.

### Interface employé (`/admin`)

Page unique à trois onglets (assets/admin/admin.js, sans bundler) :

- **Planning** : date + filtres table/statut, résumé du jour, actions par
  réservation (« Honorée », « Annuler », « Modifier » via boîte de dialogue) ;
- **Tables** : création, modification (places, forme, zone, position 3D),
  suppression bloquée si réservations liées ;
- **Clients** : création, recherche instantanée (nom, téléphone, e-mail),
  modification, suppression bloquée si réservations liées.

### Gérer la carte (employé connecté)

Onglet « Carte » de `/admin` : ajouter, modifier et supprimer les plats affichés
sur la page publique `/carte`. Les catégories (Entrées, Plats, Desserts,
Boissons, Menus & Formules) et les étiquettes (végétarien, sans gluten,
épicé, nouveau) sont normalisées côté serveur.

| Endpoint | Rôle |
| --- | --- |
| `GET /admin/menu` | Carte complète, groupée par catégorie |
| `POST /admin/menu/items` | Ajout — `{"name": "…", "price": 12.5, "category": "plats"}` (`description`, `image`, `tags`, `signature` facultatifs) |
| `PATCH /admin/menu/items/7` | Modification de `name`, `description`, `price`, `category`, `image`, `tags`, `signature` |
| `DELETE /admin/menu/items/7` | Suppression — toujours autorisée (aucune donnée liée) |

La page `/carte` reflète aussitôt les changements. La carte initiale est
insérée par la migration depuis `data/menu.json`.

**Photos des plats** : le champ `image` accepte un chemin d'asset mapper
(ex. `images/menu/filet-boeuf.jpg`, à déposer dans `assets/images/menu/`) ou
une **URL directe** vers le fichier image — elle doit se terminer par
`.jpg`/`.png`/`.webp` (ex. `https://i.imgur.com/abc123.jpg`), pas vers une
page comme un album Imgur (`imgur.com/a/…` renvoie du HTML, pas une image) ;
vide, le plat affiche la photo par défaut de sa catégorie
(`cat-entrees.jpg`, `cat-plats.jpg`, `cat-desserts.jpg`, `cat-boissons.jpg`,
`cat-menus.jpg`). Une URL cassée retombe automatiquement sur la photo de
catégorie. Un champ dédié existe dans le formulaire d'ajout et la boîte de
dialogue de modification, avec vignette dans la liste.

## Aperçu Next.js

Le dossier `src/` à la racine du dépôt sert uniquement à la prévisualisation en ligne.
Il réutilise la même scène 3D, avec sa propre API et sa propre base. Pour le projet PHP,
seul le dossier `symfony/` est nécessaire.

## À faire avant une mise en production

Modules de gestion (tables, clients, réservations, planning), e-mail de confirmation,
limitation du nombre de requêtes sur l'API.
