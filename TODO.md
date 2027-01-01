# TODO — Conformité au cahier des charges « Gestion des réservations d'un restaurant »

> ✅ **Les 8 fonctionnalités P0 du cahier des charges sont implémentées** (étapes 1 à 8,
> commits 4e21e6a → 73d308d). Restent un point d'architecture P1 et les bonus P2.

Acteur : **Employé d'accueil**. Le projet actuel contient une réservation publique 3D
(Symfony + aperçu Next.js) qui couvre déjà : recherche de disponibilité par date/créneau,
contrôle de capacité, créneaux de 2 h sans chevauchement (avec verrou), validation des champs
et tests de réservation/conflit. Les points ci-dessous étaient **ce qu'il manquait** pour
respecter le cahier des charges.

## P0 — Indispensable (fonctionnalités demandées)

### 1. Authentification de l'employé (connexion / déconnexion) ✅
- [x] Créer l'entité `User` : `id`, `identifiant`, `mot de passe haché` (modèle de données du cahier).
- [x] Installer/configurer `symfony/security-bundle` (ajouté à `composer.json` + `bundles.php` ; CSRF inclus car dépendance directe du bundle).
- [x] Page de connexion + déconnexion, firewall sur les routes d'administration (`/admin` protégé par `ROLE_EMPLOYEE` ; les futures API de gestion y seront ajoutées).
- [x] Commande pour créer le premier compte employé (`app:create-user`, mot de passe haché via le hasher Symfony).
- [x] Tests : accès refusé sans connexion, connexion/déconnexion fonctionnelles (`tests/AuthTest.php`).

### 2. Entité Client + lien Réservation → Client ✅
- [x] Créer l'entité `Client` : `id`, `nom`, `contact` (téléphone + e-mail), migration Doctrine.
- [x] Ajouter la relation `Reservation.client` (ManyToOne NOT NULL) et migrer les données existantes — migrations 00003 (création table + colonne), 00004 (transfert des contacts dénormalisés), 00005 (client obligatoire + suppression des anciennes colonnes).
- [x] Modifier `ReservationService` : réutilise la fiche client existante (e-mail insensible à la casse, sinon téléphone) ou crée le client à la volée depuis le formulaire.
- [x] Tests : réservation liée à un client, fiche réutilisée sans doublon, nouvelle fiche si contact inédit.

### 3. Statut de la réservation (confirmée / honorée / annulée) ✅
- [x] Ajouter le champ `statut` à `Reservation` : enum PHP `ReservationStatus` (`confirmee` par défaut, `honoree`, `annulee`) + migration 00006.
- [x] **Règle métier** : une réservation `annulée` ne bloque plus la table — exclue de `takenTableIds()` (Symfony) et des requêtes de conflit de l'aperçu Next.js (colonne `status` ajoutée au schéma Drizzle).
- [x] Transitions autorisées : confirmée → honorée ou annulée ; honorée et annulée sont définitives.
- [x] API pour changer le statut : `PATCH /admin/reservations/{référence}/status` (employé connecté via `^/admin` ; boutons UI « Marquer honorée » / « Annuler » à venir avec les modules étapes 6-7). Colonne Statut dans `app:reservations`.
- [x] Tests : annulation libère la table, honorée bloque toujours, transitions invalides rejetées, accès employé requis.

### 4. CRUD des tables (numéro + capacité) ✅
- [x] Endpoints d'administration : lister (`GET /admin/tables` avec compteur de réservations), créer (`POST`), modifier partiellement (`PATCH`), supprimer (`DELETE`) — sous `/admin`, réservés aux employés.
- [x] Validation : numéro unique (1-999, immuable), capacité 1-30, forme whitelist (`round`/`square`/`rect`), positions bornées, zone 1-40 caractères.
- [x] Suppression **interdite si des réservations sont liées** — même annulées (clé étrangère), refus 409 avec compteur.
- [x] Champs 3D (`shape`, `x`, `z`, `zone`) conservés : facultatifs à la création (valeurs par défaut), modifiables ensuite ; la scène 3D lit le plan depuis la base, donc le CRUD s'y reflète instantanément.
- [x] Tests : accès protégé, CRUD complet, validations, doublon 409, suppression bloquée, API publique mise à jour.

### 5. CRUD des fiches clients ✅
- [x] Endpoints d'administration : lister (`GET /admin/clients`, tri par nom + compteur de réservations), créer (`POST`), consulter (`GET /admin/clients/{id}` avec les réservations de la fiche), modifier (`PATCH`), supprimer (`DELETE`) — sous `/admin`, réservés aux employés.
- [x] Recherche par nom/contact : `GET /admin/clients?q=…` (nom, téléphone ou e-mail, insensible à la casse).
- [x] Validation du contact (formats téléphone/e-mail identiques à l'API publique), nom 2-80 caractères, au moins un contact obligatoire ; unicité du contact (pas de doublon de fiche, cohérent avec la réutilisation de l'étape 2).
- [x] Suppression **interdite si le client a des réservations** — même annulées (clé étrangère), refus 409 avec compteur ; la fiche reste modifiable.
- [x] Tests : accès protégé, CRUD complet, recherche nom/téléphone/e-mail, validations, doublons 409, suppression bloquée.

### 6. Modifier / annuler une réservation ✅
- [x] API sous `/admin` (employé) : `GET /admin/reservations/{référence}` (détail + fiche client), `PATCH` (modification partielle : date, créneau, table, convives, clientId, notes), `DELETE` (annulation logique, idempotent) + `PATCH …/status` de l'étape 3. La référence remplace l'id interne, plus parlant pour l'accueil.
- [x] Re-validation à chaque modification : capacité de la table finale, chevauchement 2 h **en excluant la réservation elle-même du contrôle de conflit**, date/créneau valides (slotErrors). Types de payload invalides rejetés (pas d'ignorance silencieuse).
- [x] Annulation : passage au statut `annulée` via DELETE (aucune suppression physique, historique conservé) ; réservation annulée définitive → 422 sur toute modification ultérieure.
- [x] Interface : endpoints consommés par la page planning de l'étape 7 (les pages UI arrivent avec le module planning).
- [x] Tests : modification partielle valide, changement de client, conflit rejeté / soi-même exclu, validations (capacité, date passée, créneau hors service, types), annulation logique + créneau libéré.

### 7. Planning journalier + filtres ✅
- [x] API `GET /admin/planning?date=…&tableId=…&status=…` : journée par défaut (heure de Paris), jours passés consultables, réservations triées par créneau puis table, client et zone inclus (fetch-join).
- [x] Filtres par **table** et par **statut** (combinables, exigés par le cahier) ; résumé du jour (confirmées/honorées/annulées/total) indépendant des filtres ; validation des paramètres (date, statut, table inconnue → 404).
- [x] **Interface employé `/admin`** : page à trois onglets (Planning / Tables / Clients) en JS vanilla sans bundler — planning avec filtres et résumé, actions « Honorée », « Annuler », « Modifier » par réservation ; CRUD tables et clients avec boîtes de dialogue, recherche client instantanée, toasts d'erreur.
- [x] Tests : accès protégé, tri, filtres table/statut/combinés, résumé indépendant, jour courant par défaut, jours passés, paramètres invalides, rendu de l'UI.

### 8. Recherche de disponibilité par nombre de personnes ✅
- [x] `GET /api/availability` accepte le paramètre `guests` : renvoie alors uniquement les tables **libres avec une capacité suffisante** (recherche du cahier des charges). Sans `guests`, toutes les tables sont renvoyées avec leur état — la vue 3D garde son comportement (salle complète, marqueur « Trop petite »).
- [x] Validation de `guests` (entier 1-30, 422 sinon) et exclusion des réservations annulées, cohérente avec la règle de l'étape 3.
- [x] Aperçu Next.js (`src/app/api/availability/route.ts`) aligné sur le même comportement.

## P1 — Consignes communes et robustesse

- [x] **Contrôle des accès** : toutes les routes de gestion sont sous `/admin`, protégées par `ROLE_EMPLOYEE` (security.yaml) ; l'API publique de réservation reste ouverte, par conception.
- [x] **CSRF** : toutes les API d'administration exigent `Content-Type: application/json` (anti-CSRF par conception, aucun formulaire HTML croisé) ; le formulaire de login utilise un token CSRF.
- [x] **Validation des champs** partout (tables, clients, réservations, statut, planning) avec messages d'erreur clairs par champ.
- [x] **Mots de passe hachés** : argon2id/bcrypt via le hasher Symfony, jamais en clair (étape 1).
- [x] Tests d'intégration pour chaque fonctionnalité (auth, CRUD tables/clients, statut, modification, planning, filtres, recherche par convives) : 6 suites, ~30 tests.
- [ ] Clarifier la stack : le dossier `src/` (Next.js) est un aperçu qui duplique la logique Symfony.
      Règles métier alignées à ce jour (statut, annulation, guests) ; décider à terme de le supprimer
      ou de le maintenir en synchronisation.

## P2 — Bonus (non demandé par le cahier, mais utile)

- [ ] E-mail de confirmation au client lors de la réservation.
- [ ] Limitation du nombre de requêtes sur l'API publique (rate limiting).
- [ ] Export du planning (CSV/PDF) pour l'accueil.
- [ ] Historique des modifications d'une réservation (`updatedAt`, journal d'audit).

## Hors cahier des charges (demandes utilisateur)

- [x] **Écran d'accueil animé** avant la scène 3D : « Bienvenue dans notre restaurant »
      (orbes dorés, étincelles, apparition décalée, `prefers-reduced-motion` respecté),
      bouton **Réserver une table** (la 3D se charge à la demande au clic) et bouton
      **Voir la carte**.
- [x] **Page Carte `/carte`** : onglets par catégorie (Entrées, Plats, Desserts,
      Boissons, Menus & Formules) avec navigation clavier ; filtres rapides cumulables
      (Végétarien, Sans gluten, Épicé, Nouveau) avec état vide explicite ; **une photo
      pour chaque plat** (image dédiée ou photo de catégorie, repli automatique si
      l'URL est cassée, `assets/images/menu/`) ; prix affichés en **DH** ;
      bouton « Réserver une table » toujours accessible (en-tête collant + bas de page,
      lien `/#reserver` qui saute l'accueil) ; amélioration progressive sans
      JavaScript. Tests : `tests/CarteTest.php`.
- [x] **Gestion de la carte dans `/admin`** (4ᵉ onglet « Carte ») : entité
      `MenuItem` (migrations 00007/00008 qui créent la table et sèment la carte
      initiale depuis `data/menu.json`), API CRUD `/admin/menu[items/{id}]`
      protégée par le rôle employé (catégories et étiquettes normalisées, prix
      validé, suppression toujours autorisée), interface : ajout via formulaire,
      modification via boîte de dialogue (intitulé, prix, catégorie, description,
      image, étiquettes, « Signature »), suppression avec confirmation, vignettes
      dans la liste — la page publique `/carte` reflète les changements
      immédiatement. Tests : `tests/MenuAdminTest.php`.
- [x] **Thème clair / sombre** : le style sombre d'origine est conservé et un
      style clair ivoire/crème est ajouté ; bouton ☀️/🌙 sur toutes les pages
      (accueil, carte, admin, login, vue 3D), choix persisté en `localStorage`,
      appliqué avant le premier rendu (`assets/theme/theme.css` + `theme.js`).
      Tests : présence du sélecteur (CarteTest, PlanningTest).
- [x] **Documentation** : `docs/RAPPORT.md` (rapport de projet), `docs/CODE_PHP.md`
      (explication de chaque fichier PHP : entités, services, contrôleurs, DTO,
      commandes, migrations), `docs/Presentation-La-Table-dOr.pptx` (13
      diapositives) et le rapport publié dans Google Docs.

## Ordre d'implémentation suggéré

1. Entité `User` + sécurité + connexion/déconnexion (point 1) — débloque le contrôle des accès.
2. Entité `Client` + lien `Reservation.client` (point 2) — base des CRUD et du planning.
3. Champ `statut` + règle « annulée ne bloque plus » (point 3).
4. CRUD tables et clients (points 4 et 5).
5. Modification/annulation de réservation (point 6).
6. Planning journalier + filtres (point 7).
7. Paramètre `guests` sur la disponibilité (point 8).
8. Tests, documentation, puis décision sur l'aperçu Next.js (P1/P2).
