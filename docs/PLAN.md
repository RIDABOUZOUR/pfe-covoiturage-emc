# Plan — PFE Challenge EMC : Sujet 3 « Covoiturage régional »

## Context

Le challenge EMC demande de réaliser **un des 4 sujets** avec **Symfony 7.4 + MySQL 8**, avant le **mercredi 2 décembre 2026 à 22h00** (heure du Maroc). L'énoncé utilisé est copié dans [`enonce/`](enonce/) : [`00-demarche.md`](enonce/00-demarche.md) (cadre, livrables, barème) et [`sujet-3-covoiturage.md`](enonce/sujet-3-covoiturage.md).

Nous sommes le **lundi 30 novembre** : il reste **~2,5 jours**. La notation (100 pts + 15 bonus IA) pèse autant la méthode (historique Git 15, note conceptuelle 10, modèle + décisions 10, tests 10) que le résultat (N1 15, N2 15, N3 10, N4 7, N5 8).

### Pourquoi le Sujet 3 (covoiturage) ?

Les 4 sujets, vus sous l'angle « celui que personne n'a envie de faire » :

| Sujet | Difficulté réelle | Verdict |
|---|---|---|
| 1 Billetterie | Plan de salle + anti-double-vente : classique, beaucoup de tutoriels | Sera le plus choisi |
| 4 Médiathèque | CRUD + file d'attente, rien de vraiment algorithmique | Sera très choisi |
| 2 Restaurant | Recettes récursives, conversions d'unités, stocks : long et ingrat mais pas profond | Moyen |
| **3 Covoiturage** | **Disponibilité par intervalles (portions de trajet) + concurrence + 2 API externes avec contraintes d'usage (Nominatim, OSRM) + carte** | **Le plus dur, donc le plus différenciant** |

Le cœur difficile : *« les places restent justes quand des passagers réservent des portions différentes d'un même trajet, sans surréservation en cas de réservations simultanées »*. C'est un problème d'intervalles + verrouillage transactionnel, que la plupart des candidats évitent ou bâclent. Bien traité, il donne des points sur N2, tests, modèle et note conceptuelle.

### Réalisme du calendrier

Cible honnête : **N1 + N2 impeccables, N3 solide, N4 et N5 fonctionnels mais sobres**. L'énoncé le dit : « trois niveaux solides valent mieux que cinq bâclés ».

Environnement réel de la machine de dev (Fedora 45) : **PHP 8.5 + Composer + Symfony CLI installés en local**, Docker disponible, et un **MySQL 9.7 local qui occupe déjà le port 3306**. On développe donc avec PHP en local (`symfony serve`), MySQL 8.4 et Mailpit tournent dans Docker, et le même `compose.yaml` lance l'application complète pour le niveau 5.

### Ce que demande la démarche, et où le plan y répond

| Exigence de [`00-demarche.md`](enonce/00-demarche.md) | Réponse du plan |
|---|---|
| Symfony 7.4, PHP ≥ 8.2, MySQL 8, Doctrine ORM + migrations ; front libre | § 0 : Symfony 7.4, PHP 8.5, MySQL 8.4, Twig + Turbo/Stimulus |
| 5 niveaux cumulatifs ; 3 solides valent mieux que 5 bâclés | §§ 2 à 6 ; ordre de coupe en annexe A |
| Sujet ouvert : trancher, noter l'hypothèse, avancer ; répondre aux « Questions à trancher » | § 7.1 : `docs/DECISIONS.md` daté avec les 5 réponses justifiées |
| N5 : une commande (`docker compose up`) installe et lance PHP/Symfony, serveur web, MySQL ; migrations + données de démo automatiques ; `INSTALL.md` ; testé sur machine propre | § 1.2 (même `compose.yaml` dès le départ) et § 6 |
| Dépôt GitHub **public**, sur ton compte, créé **dès le premier jour**, premier commit dès le squelette | § 1.4 : à faire **aujourd'hui**, juste après la mise en place |
| `README.md` : sujet, niveaux atteints, ce qui marche, ce qui reste, comment lancer | § 7.2 |
| `docs/MODELE.md` : modèle de données (diagramme Mermaid **ou image**) + explication des choix | § 2.6 : diagrammes draw.io exportés en PNG |
| `docs/DECISIONS.md`, `tests/`, `.env.example` sans secret, `INSTALL.md` | §§ 1.3, 3.4, 6, 7.1 |
| Historique Git : commits fréquents et ciblés, code IA commité au fil de l'eau et signalé, **jamais** de squash, `rebase` ou `push --force` | § 1.5 |
| Note conceptuelle d'**une page** (PDF) | § 7.3 |
| Traces IA (bonus) : ZIP + `LISEZMOI.md` (outils, contenu, 3 enseignements), sans clé ni donnée personnelle | § 7.4 |
| Email à `pfe@educationmedia.ma` avant mercredi 22h : lien du dépôt, sujet, note PDF, ZIP des traces | § 8 (envoi visé avant 20h) |

Et pour le [sujet 3](enonce/sujet-3-covoiturage.md) : villes, conducteurs, véhicules, trajets avec étapes et réservations en données de démo + back-office (N1) ; places justes par portion, zéro surréservation simultanée, annulation conducteur/passager, avis après trajet, tests (N2) ; comptes conducteur/passager (une même personne peut être les deux), recherche, espace conducteur, profils avec notes (N3) ; Nominatim + OSRM pour un prix suggéré et une carte, en respectant leurs conditions d'utilisation (N4) ; Docker + `INSTALL.md` (N5).

---

## 0. Décisions techniques (figées)

| Sujet | Choix | Pourquoi |
|---|---|---|
| Framework | Symfony **7.4** (LTS), PHP **8.5** en local **et** dans l'image Docker | Imposé (PHP ≥ 8.2) ; même version partout, donc pas de dépendance installée en local qui casserait dans Docker |
| Environnement de dev | PHP local + `symfony serve` ; MySQL 8.4 et Mailpit via `docker compose up -d db mailpit` (MySQL sur `127.0.0.1:3307`) | Boucle de dev rapide ; le port 3306 est déjà pris par le MySQL 9.7 de la machine |
| BDD | MySQL **8.4** (CHECK constraints appliquées depuis 8.0.16) | Énoncé : MySQL 8 ; filet de sécurité DB sur les places |
| Back-office | **EasyAdmin 4** | N1 « back-office » en ~1h au lieu de 1 jour |
| Front | Twig + **Turbo/Stimulus** (AssetMapper, pas de Node requis) | Rapide, sans build |
| Carte | **Leaflet** (via importmap) + tuiles OSM (attribution obligatoire) | Gratuit, simple |
| États | `symfony/workflow` (state machine) pour Trip et Booking | Cycles de vie explicites et testables |
| Temps | `symfony/clock` (`MockClock` en test) | Tester annulation/avis sans `sleep` |
| Tests | PHPUnit + Foundry + DAMA doctrine-test-bundle | Fixtures de test lisibles, rollback auto |
| Qualité | PHPStan (niveau 6) + PHP-CS-Fixer | Signal « pro » dans le dépôt |
| Mail dev | Mailpit (conteneur) | Voir les mails d'annulation |
| Monnaie | **Dirham marocain (MAD)**, seule devise. Montants stockés en **entiers, en centimes de dirham** (1 MAD = 100 centimes ; colonnes `*_cents INT`). Affichage « 120,00 DH » avec `format_currency('MAD')`, locale `fr_MA` | Jamais de float pour l'argent ; pas de colonne devise tant qu'il n'y a qu'une monnaie |
| Dates | **UTC en base**, affichage `Africa/Casablanca` | Évite les bugs de fuseau |
| Diagrammes | **draw.io** : un fichier `.drawio` versionné par diagramme dans [`diagrams/`](diagrams/) + export PNG | GitHub n'affiche pas draw.io, donc l'image est livrée aussi ; la démarche accepte « Mermaid ou image » |

---

## 1. Phase 0 — Mise en place (lundi soir, ~1h30)

### 1.1 Déjà fait : projet créé avec Git

```bash
cd ~/Documents
symfony new pfe-covoiturage --version="7.4.*"   # crée le dépôt Git (branche main) et le 1er commit = squelette
cd pfe-covoiturage
composer config extra.symfony.docker false     # les recettes ne génèrent pas de compose.yaml PostgreSQL
composer require webapp                        # twig, orm, migrations, security, form, validator, mailer, messenger, asset-mapper, turbo, stimulus
```

Résultat : Symfony **7.4.25** sur PHP **8.5.13**, dans `~/Documents/pfe-covoiturage`. Historique de départ :
1. `Add initial set of files` : le squelette Symfony, commité par `symfony new` (exigence « premier commit dès le squelette ») ;
2. `chore: pack webapp sans configuration Docker des recettes` ;
3. `chore: base MySQL 8.4 sur 127.0.0.1:3307 au lieu de PostgreSQL` (`.env` : `DATABASE_URL="mysql://app:app@127.0.0.1:3307/covoiturage?serverVersion=8.4&charset=utf8mb4"`) ;
4. `docs: …` : ce plan (`PLAN.md`), les 7 diagrammes (`diagrams/*.drawio`) et l'énoncé (`enonce/00-demarche.md`, `enonce/sujet-3-covoiturage.md`).

### 1.2 Docker : un seul `compose.yaml` pour le dev et pour le N5

En dev, on ne lance que `db` et `mailpit`. Pour le N5, `docker compose up --build` lance tout.

`compose.yaml`
```yaml
services:
  db:
    image: mysql:8.4
    environment: { MYSQL_DATABASE: covoiturage, MYSQL_USER: app, MYSQL_PASSWORD: app, MYSQL_ROOT_PASSWORD: root }
    ports: [ "127.0.0.1:3307:3306" ]       # accès depuis le PHP local ; 3306 est pris par le MySQL de la machine
    volumes: [ "dbdata:/var/lib/mysql" ]
    healthcheck: { test: ["CMD","mysqladmin","ping","-h","localhost","-uroot","-proot"], interval: 5s, retries: 20 }
  mailpit:
    image: axllent/mailpit
    ports: [ "127.0.0.1:8025:8025", "127.0.0.1:1025:1025" ]
  php:                                     # N5 : application complète dans Docker
    build: ./docker/php
    volumes: [ ".:/var/www/html:z" ]       # :z obligatoire sous Fedora (SELinux)
    depends_on: { db: { condition: service_healthy } }
    environment:
      DATABASE_URL: "mysql://app:app@db:3306/covoiturage?serverVersion=8.4&charset=utf8mb4"
      MAILER_DSN: "smtp://mailpit:1025"
  web:
    image: nginx:1.27-alpine
    ports: [ "8080:80" ]
    volumes: [ ".:/var/www/html:z", "./docker/nginx/default.conf:/etc/nginx/conf.d/default.conf:z" ]
    depends_on: [ php ]
volumes: { dbdata: {} }
```

`docker/php/Dockerfile` (PHP 8.5, comme en local ; OPcache est intégré à PHP 8.5, inutile de l'installer)
```dockerfile
FROM php:8.5-fpm-alpine
RUN apk add --no-cache git unzip icu-dev libzip-dev oniguruma-dev bash mysql-client $PHPIZE_DEPS \
 && docker-php-ext-install pdo_mysql intl zip pcntl \
 && apk del $PHPIZE_DEPS
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /var/www/html
```

`docker/nginx/default.conf` : `root /var/www/html/public;` + `fastcgi_pass php:9000;` + `try_files $uri /index.php$is_args$args;` (configuration Symfony standard).

Démarrer l'environnement de dev :
```bash
docker compose up -d db mailpit
php bin/console doctrine:database:create --if-not-exists
php bin/console dbal:run-sql "SELECT VERSION()"     # doit afficher 8.4.x
symfony serve -d                                    # https://127.0.0.1:8000 ; Mailpit : http://localhost:8025
```

### 1.3 Dépendances et configuration de base

```bash
composer require symfony/workflow symfony/clock symfony/http-client symfony/rate-limiter \
  symfony/lock symfony/scheduler symfony/uid easycorp/easyadmin-bundle twig/intl-extra
composer require --dev symfony/maker-bundle symfony/test-pack doctrine/doctrine-fixtures-bundle \
  zenstruck/foundry dama/doctrine-test-bundle phpstan/phpstan phpstan/phpstan-symfony \
  phpstan/phpstan-doctrine friendsofphp/php-cs-fixer
php bin/console importmap:require leaflet                 # carte (N4)
```

Configuration :
- `.env.dev` : `MAILER_DSN=smtp://127.0.0.1:1025` (Mailpit) ;
- `.env.example` (exigé par la démarche) : la liste des variables (`APP_SECRET`, `DATABASE_URL`, `MAILER_DSN`, `NOMINATIM_USER_AGENT`, `PRICE_PER_KM_CENTS`) avec des valeurs d'exemple, **sans aucun secret** ;
- `.gitignore` généré : vérifier qu'il contient `/.env.local`, `/vendor/`, `/var/` ;
- `phpstan.neon` (niveau 6) et `.php-cs-fixer.dist.php`.

### 1.4 Dépôt GitHub public : à faire aujourd'hui

La démarche exige un dépôt **créé dès le premier jour, avec un premier commit dès le squelette Symfony**, et un historique complet est une **condition pour être évalué**. Le dépôt Git local existe déjà et son premier commit est le squelette (§ 1.1). Il reste à le publier sur GitHub, **avant d'écrire la moindre ligne de code métier** :

```bash
cd ~/Documents/pfe-covoiturage
gh auth status                                   # vérifier qu'on est connecté au bon compte
gh repo create pfe-covoiturage-emc --public --source=. --remote=origin --push
```

Puis un commit par étape de la phase 0 (`chore: compose.yaml MySQL 8.4 + Mailpit`, `chore: dépendances du projet`, `chore: PHPStan + PHP-CS-Fixer`…), poussé au fil de l'eau.

### 1.5 Convention de commits (l'historique est noté : 15 pts)

Commits **petits et fréquents** (~35-50 au total), jamais de squash/rebase/force-push. Préfixes : `feat:` `fix:` `test:` `docs:` `chore:` `refactor:`. Le code généré par l'IA est signalé par le trailer `Co-Authored-By: Claude …` (ou préfixe `[ai]`). Un commit par étape cochée ci-dessous.

---

## 2. Phase 1 — Niveau 1 : Modéliser (lundi nuit → mardi matin, ~5h)

### 2.1 Idée directrice : le trajet est une **chaîne de segments atomiques**

Un trajet Agadir → Marrakech → Casablanca a des **étapes** (stops) numérotées `0,1,2` et des **segments** `0→1`, `1→2`. Chaque segment porte son propre **prix**, sa **distance** et son compteur `seats_booked`. Une réservation `A→C` couvre les segments `i … j-1`.

- **Places disponibles** pour `A→C` = `min` sur les segments couverts de `(capacité − seats_booked)`.
- **Réservation** = `seats_booked += n` sur chaque segment couvert.
- **Prix d'une portion** = somme des prix des segments couverts → `prix(A→C) = prix(A→B) + prix(B→C)` : cohérent, aucun arbitrage possible.
- **Place libérée à une étape intermédiaire** : un passager `A→B` n'occupe que le segment `A→B`. Sa place reste donc libre sur `B→C`, où un autre passager peut la réserver sans aucun traitement particulier : le compteur `seats_booked` de `B→C` ne l'a jamais comptée.

### 2.2 Diagramme de cas d'utilisation (draw.io)

Diagramme **draw.io** « Cas d'utilisation » : [`diagrams/01-cas-utilisation.drawio`](diagrams/01-cas-utilisation.drawio).

Sources éditables : un fichier `.drawio` par diagramme dans [`diagrams/`](diagrams/) (à ouvrir sur app.diagrams.net ou avec l'extension VS Code « Draw.io Integration »).

- Acteurs : Passager, Conducteur, Administrateur, Système (scheduler).
- Relations : `«include»` (réserver → payer) et `«extend»` (publier un trajet → prix suggéré).

### 2.3 Diagramme de classes UML (draw.io)

Diagramme **draw.io** « Classes du domaine » : [`diagrams/02-classes-domaine.drawio`](diagrams/02-classes-domaine.drawio).

- Multiplicités entre parenthèses sur chaque association.
- Losange plein = composition : un trajet possède ses étapes et ses segments.

Services (couche domaine, hors entités) :

Diagramme **draw.io** « Services du domaine » : [`diagrams/03-services-domaine.drawio`](diagrams/03-services-domaine.drawio).

- Flèches en pointillés = dépendances ; triangle creux = implémentation de `PaymentGateway`.

### 2.4 Modèle de base de données

Diagramme **draw.io** « Modèle de données (ER) » : [`diagrams/04-modele-donnees-er.drawio`](diagrams/04-modele-donnees-er.drawio).

- Notation « pattes de corbeau ». Dans chaque table : PK (clé primaire), FK (clé étrangère), UK (unique).
- Les tables de cache sont isolées (pas de clé étrangère). Contraintes CHECK et index : tableau ci-dessous.

#### Contraintes et index clés (à traduire en attributs Doctrine + migration)

```sql
-- Filet de sécurité ultime : la base refuse toute surréservation
ALTER TABLE trip_segment
  ADD CONSTRAINT chk_seats CHECK (seats_booked >= 0 AND seats_booked <= capacity);
ALTER TABLE vehicle      ADD CONSTRAINT chk_vseats  CHECK (seats BETWEEN 1 AND 8);
ALTER TABLE booking      ADD CONSTRAINT chk_bseats  CHECK (seats BETWEEN 1 AND 8),
                         ADD CONSTRAINT chk_bpos    CHECK (from_position < to_position);
ALTER TABLE review       ADD CONSTRAINT chk_rating  CHECK (rating BETWEEN 1 AND 5);

CREATE UNIQUE INDEX uq_stop_pos     ON trip_stop (trip_id, position);
CREATE UNIQUE INDEX uq_stop_city    ON trip_stop (trip_id, city_id);      -- une ville une seule fois par trajet
CREATE UNIQUE INDEX uq_segment_pos  ON trip_segment (trip_id, position);
CREATE UNIQUE INDEX uq_review       ON review (booking_id, author_id);    -- 1 avis par auteur et par réservation
CREATE UNIQUE INDEX uq_booking_idem ON booking (idempotency_key);         -- anti double-clic
CREATE INDEX idx_stop_city_trip     ON trip_stop (city_id, trip_id);      -- recherche
CREATE INDEX idx_trip_status_dep    ON trip (status, departure_at);
CREATE INDEX idx_booking_passenger  ON booking (passenger_id, status);
CREATE INDEX idx_booking_trip       ON booking (trip_id, status);
```

#### Requête de recherche (départ, arrivée, date, nb de places)

```sql
SELECT t.id
FROM trip t
JOIN trip_stop sa ON sa.trip_id = t.id AND sa.city_id = :from
JOIN trip_stop sb ON sb.trip_id = t.id AND sb.city_id = :to AND sb.position > sa.position
WHERE t.status = 'PUBLISHED'
  AND sa.departure_at >= :dayStart AND sa.departure_at < :dayEnd      -- sargable (pas de DATE())
  AND sa.departure_at > :now
  AND (SELECT MIN(s.capacity - s.seats_booked) FROM trip_segment s
        WHERE s.trip_id = t.id AND s.position >= sa.position AND s.position < sb.position) >= :seats
ORDER BY sa.departure_at;
```

### 2.5 Machines à états

Diagramme **draw.io** « États du trajet » : [`diagrams/05-etats-trajet.drawio`](diagrams/05-etats-trajet.drawio).

Diagramme **draw.io** « États de la réservation » : [`diagrams/06-etats-reservation.drawio`](diagrams/06-etats-reservation.drawio).
(Si le paiement échoue, la transaction est annulée : aucune réservation n'existe, aucune place n'est consommée.)

### 2.6 Étapes concrètes N1

1. Entités via `sf make:entity` (ou à la main avec attributs PHP 8) : `User`, `City`, `Vehicle`, `Trip`, `TripStop`, `TripSegment`, `Booking`, `Payment`, `Review`. Enums PHP 8.1 (`TripStatus`, `BookingStatus`, `PaymentType`, `PaymentStatus`, `ReviewDirection`) mappées en `enumType`.
2. Migration : `sf make:migration && sf doctrine:migrations:migrate -n`, puis **migration manuelle supplémentaire** pour les `CHECK` (Doctrine ne les génère pas) via `$this->addSql(...)`.
3. Fixtures réalistes (`doctrine/doctrine-fixtures-bundle` + Foundry) : ~12 villes marocaines avec lat/lng réelles (Agadir, Tiznit, Taroudant, Essaouira, Safi, Marrakech, Casablanca, Rabat, El Jadida, Ouarzazate, Fès, Tanger), ~10 utilisateurs (dont 1 admin, 1 « les deux rôles »), ~8 véhicules, ~15 trajets avec 2 à 4 étapes, segments pré-calculés, ~25 réservations dont certaines sur des portions qui se chevauchent, des trajets passés avec avis. Mot de passe de démo documenté dans `INSTALL.md`.
4. Back-office EasyAdmin : `sf make:admin:dashboard` puis `make:admin:crud` pour `City`, `User`, `Vehicle`, `Trip`, `Booking`, `Review`. Route `/admin` réservée à `ROLE_ADMIN`.
5. Docs : `docs/MODELE.md` (diagrammes draw.io exportés en PNG + explication du modèle segmenté) et début de `docs/DECISIONS.md`.

Commits attendus : `feat: entités User/City/Vehicle`, `feat: entités Trip/TripStop/TripSegment`, `feat: entités Booking/Payment/Review`, `feat: migration + contraintes CHECK`, `feat: fixtures`, `feat: back-office EasyAdmin`, `docs: modèle de données`.

---

## 3. Phase 2 — Niveau 2 : Règles métier (mardi matin → mardi début d'après-midi, ~6h) — LE CŒUR

### 3.1 Réservation sans surréservation (`BookingService::book`)

Diagramme **draw.io** « Séquence : réservation sans surréservation » : [`diagrams/07-sequence-reservation.drawio`](diagrams/07-sequence-reservation.drawio).

- Les lignes pointillées sont les réponses ; les `[...]` indiquent la branche prise.

Règles d'implémentation :
- **Un verrou par trajet** : `$em->find(Trip::class, $id, LockMode::PESSIMISTIC_WRITE)` à l'intérieur de `$em->wrapInTransaction(...)`. Plus simple et sans deadlock que verrouiller N segments ; la sérialisation par trajet est largement suffisante.
- **Relire les segments après le verrou** : si le trajet et ses segments ont déjà été chargés dans la requête (par exemple par la conversion automatique du paramètre de route), Doctrine garde leurs anciennes valeurs en mémoire et le verrou ne les rafraîchit pas. Les compteurs sont donc relus par une requête faite **après** le verrou (ou avec `$em->refresh()`).
- **Défense en profondeur** : la `CHECK (seats_booked <= capacity)` de MySQL fait échouer toute écriture fautive, même si un bug applicatif contournait le verrou.
- **Idempotence** : `idempotency_key` unique (UUID généré à l'affichage du formulaire) → un double-clic ne crée pas deux réservations.
- **Prix figé** (`total_price_cents` copié sur la réservation) : une modification ultérieure du prix du trajet ne touche pas les réservations existantes.
- **Interdictions** : réserver son propre trajet, un trajet passé ou annulé, `seats` hors `[1, min(4, dispo)]`, `from_position >= to_position`.

### 3.2 Annulation

Politique de remboursement (`RefundPolicy`, entièrement déterministe via `ClockInterface`) :

| Cas | Délai avant le départ (à l'étape de montée du passager) | Remboursement |
|---|---|---|
| Passager annule | ≥ 24 h | 100 % |
| Passager annule | ≥ 2 h et < 24 h | 50 % |
| Passager annule | < 2 h | 0 % |
| Passager annule | trajet déjà parti | **refusé** |
| Conducteur annule le trajet | avant le départ, toujours | 100 % pour tous + compteur `cancelledTripsCount` visible sur son profil |
| Conducteur annule | trajet déjà parti | **refusé** |

Effets : `seats_booked -= n` sur les segments couverts (dans la même transaction, avec le même verrou trajet) ; ligne `Payment` de type `REFUND` ; mail (Mailpit) ; annuler le trajet passe **toutes** ses réservations `CONFIRMED` en `CANCELLED_BY_DRIVER`.

### 3.3 Fin de trajet et avis

- `TripCompletionService` + commande `app:trips:complete` planifiée par **Symfony Scheduler** (toutes les 15 min) : trajet `PUBLISHED` dont la dernière `arrival_at` < now → `COMPLETED`, ses réservations `CONFIRMED` → `COMPLETED`.
- **Avis** (`ReviewService`) : autorisé seulement si `booking.status = COMPLETED`, dans les 14 jours, une fois par auteur et par réservation (unique en base). Le passager note le conducteur ; le conducteur note chaque passager de ses réservations. Pas d'auto-avis.

### 3.4 Plan de tests (N2 + 10 pts « tests »)

Tests unitaires (rapides, sans DB) :
- `RefundPolicyTest` : toutes les tranches (> 24 h, 24 h pile, 2 h pile, < 2 h) avec `MockClock`.
- `SegmentPricerTest` : prix portion = somme des segments ; arrondi.

Tests d'intégration (kernel + DB, DAMA rollback) :
- **Portions** : trajet A→B→C, capacité 3. Réserver A→B ×2, B→C ×3 → OK (aucun conflit) ; puis A→C ×2 → refusé (B→C plein) ; A→B ×1 → OK.
- **Place libérée à l'étape** : trajet A→B→C de capacité 1. Un passager réserve A→B, un autre réserve B→C → les deux sont acceptés (la même place sert deux fois). Si le passager A→B annule, seul le compteur de A→B redescend : A→B redevient réservable, B→C reste complet.
- Réserver 0 place, > 4, son propre trajet, un trajet passé/annulé → exceptions.
- Paiement refusé (carte de test `4000 0000 0000 0002` simulée) → rollback : `seats_booked` inchangé, aucune réservation.
- Idempotence : même clé deux fois → une seule réservation.
- Annulation passager (3 tranches) → remboursement + places rendues ; annulation conducteur → toutes réservations annulées + remboursées ; annulation après départ refusée.
- Avis : refusé avant fin de trajet, refusé hors délai de 14 jours, refusé en double, refusé par un tiers, accepté dans les 2 sens.
- `CHECK` en base : `UPDATE trip_segment SET seats_booked = capacity + 1` → exception DBAL.

Test de **concurrence réelle** (groupe `@group concurrency`, sans DAMA car il faut de vraies transactions committées) :
- Script `tests/Concurrency/ParallelBookingTest.php` : crée un trajet de 3 places, lance **10 processus** `symfony/process` exécutant `bin/console app:test:book` en parallèle, puis assert : exactement 3 réservations `CONFIRMED`, `seats_booked = 3`, 7 rejets propres.
- Variante déterministe : deux connexions DBAL ; A prend le verrou, B tente avec `innodb_lock_wait_timeout=1` → B échoue/attend.

Commandes :
```bash
php bin/phpunit
php bin/phpunit --group concurrency
vendor/bin/phpstan analyse src tests --level=6
```
Mise en place CI (optionnelle, 20 min) : `.github/workflows/ci.yml` avec service MySQL 8.4 + `phpunit` — badge vert dans le README.

---

## 4. Phase 3 — Niveau 3 : Produit (mardi après-midi → soir, ~6h)

1. **Auth** : `sf make:user`, `sf make:auth`, `sf make:registration-form` (inscription ouverte). Une seule entité `User` : « conducteur » = utilisateur ayant ≥ 1 véhicule (une même personne est les deux). `ROLE_USER`, `ROLE_ADMIN`. Voters : `TripVoter` (éditer/annuler = conducteur propriétaire), `BookingVoter` (annuler = passager propriétaire).
2. **Recherche** (`/`) : formulaire départ / arrivée (select de villes) / date / places → requête SQL ci-dessus → cartes de résultats : horaires aux étapes de montée/descente, prix de la portion, places restantes, note du conducteur.
3. **Réservation** : page trajet (étapes, carte), formulaire (montée, descente, nb de places, carte de test pour le paiement simulé), page de confirmation avec référence.
4. **Espace passager** (`/mes-reservations`) : à venir / passées, bouton annuler (affiche le remboursement qui sera appliqué avant confirmation), bouton « laisser un avis ».
5. **Espace conducteur** (`/conducteur`) : mes véhicules (CRUD), publier un trajet (formulaire dynamique d'étapes avec Stimulus : ajout/suppression/ordre ; prix par segment), liste des trajets, passagers par trajet, historique, annuler un trajet.
6. **Profil public** (`/profil/{id}`) : note moyenne conducteur et passager, nb de trajets, nb d'annulations, avis reçus.
7. **Règle de modification d'un trajet** : une fois ≥ 1 réservation existe, les étapes sont verrouillées ; horaires modifiables d'au plus ±30 min (mail aux passagers) ; au-delà, le conducteur doit annuler.
8. UI : Twig + Turbo, CSS sobre (Pico.css ou Tailwind via CDN, pas de build). Flash messages, pages d'erreur 403/404 propres.

---

## 5. Phase 4 — Niveau 4 : Nominatim + OSRM (mercredi matin, ~3h)

Clients dans `src/Infrastructure/` basés sur `HttpClientInterface` :

- **`GeocodingClient`** — `GET https://nominatim.openstreetmap.org/search?q=<ville>, Maroc&format=jsonv2&limit=1`
  - En-tête **`User-Agent` identifiant l'application** (obligatoire) — nom d'app générique, pas d'email personnel dans le dépôt.
  - **Max 1 requête/seconde** : `symfony/rate-limiter` (`sliding_window`, 1/s) + **cache en table `geocode_cache`** (on ne géocode jamais deux fois la même chaîne). Pas d'autocomplétion à la frappe (interdite). Utilisé à la création d'une ville (admin) ou d'une étape libre ; les villes de fixtures ont déjà lat/lng.
- **`RoutingClient`** — `GET https://router.project-osrm.org/route/v1/driving/{lng1},{lat1};{lng2},{lat2};…?overview=full&geometries=geojson&steps=false`
  - Serveur de démonstration public : usage raisonnable, timeouts courts (3 s), **cache `route_cache`** par hash des coordonnées, pas de rafales.
  - Retourne `distance` (m), `duration` (s), `geometry` GeoJSON, **et les distances par jambe** (`legs[].distance`) = distance de chaque segment.
- **Prix suggéré** : `SegmentPricer::suggest(distanceM)` = distance (km) × 0,70 DH/km, arrondi aux 5 dirhams supérieurs, renvoyé en centimes de dirham (taux en paramètre `config/services.yaml`), proposé par segment dans le formulaire de publication ; le conducteur peut le modifier.
- **Dégradation gracieuse** : si OSRM est indisponible → distance à vol d'oiseau (Haversine) × 1,3, bandeau « estimation approximative », jamais d'erreur 500.
- **Carte** : contrôleur Stimulus `map_controller.js` avec Leaflet : tuiles `https://tile.openstreetmap.org/{z}/{x}/{y}.png` avec attribution « © OpenStreetMap contributors », polyline GeoJSON du trajet, marqueurs aux étapes, `fitBounds`.
- **Tests** : `MockHttpClient` pour Nominatim/OSRM (cas succès, timeout, réponse vide, cache hit = 0 appel réseau). Aucun test n'appelle l'Internet réel.
- `docs/DECISIONS.md` : section « Respect des CGU Nominatim/OSRM » (User-Agent, 1 req/s, cache, pas de bulk).

---

## 6. Phase 5 — Niveau 5 : Livrer (mercredi midi, ~1h30 : l'essentiel existe déjà)

- Ajouter `docker/php/entrypoint.sh` : attend MySQL → `composer install --no-interaction` si `vendor/` absent → `doctrine:migrations:migrate -n` → `doctrine:fixtures:load -n` **uniquement si** la table `user` est vide → `exec php-fpm`.
- `Makefile` : `make up` (= `docker compose up -d --build`), `make test`, `make reset` (drop + migrate + fixtures), `make logs`.
- Commande unique documentée : **`docker compose up --build`** → http://localhost:8080 (app), http://localhost:8025 (Mailpit), `/admin`.
- `INSTALL.md` : prérequis (Docker ≥ 24, Compose v2, ports 8080/8025/3306 libres), installation en 3 commandes, comptes de démonstration (admin / conducteur / passager / mixte + mot de passe), lancer les tests, dépannage (port occupé, `:z` SELinux sous Fedora, `docker compose down -v` pour repartir de zéro, droits sur `var/`).
- **Test sur machine propre** : `git clone` dans un dossier neuf + `docker compose down -v --rmi local` puis `docker compose up --build` ; vérifier login et une réservation de bout en bout. Si possible, 2e machine/VM.

---

## 7. Livrables « méthode » (en continu, dernière ligne droite mercredi après-midi)

### 7.1 `docs/DECISIONS.md` — journal daté + réponses pré-rédigées aux 5 questions

1. **Place libérée à une étape intermédiaire revendue ?** Oui : le modèle par segments l'implique naturellement (seul le segment concerné est libéré) ; avantage commercial, pas de gestion spéciale.
2. **Prix d'une portion ?** Somme des prix des segments couverts (distance OSRM × taux, arrondi aux 5 dirhams, éditable par le conducteur). Additivité garantie, pas d'arbitrage ; prix total figé à la réservation.
3. **Conducteur modifie horaire / supprime une étape après réservations ?** Étapes verrouillées dès la 1re réservation ; horaires ±30 min avec notification mail ; au-delà ou suppression d'étape → annulation du trajet (remboursement 100 % + compteur d'annulations).
4. **Plusieurs places en une fois ?** Oui, 1 à 4, atomique (tout ou rien), vérifié sur *tous* les segments couverts.
5. **Qui note qui, et quand ?** Passager ↔ conducteur, dans les 2 sens, uniquement après `COMPLETED`, sous 14 jours, un avis par auteur et par réservation ; passager ne note pas les autres passagers.

Hypothèses à noter aussi : une seule monnaie, le dirham (MAD), stocké en centimes de dirham ; UTC en base ; pas de paiement réel (`FakePaymentGateway`) ; un trajet = un sens, pas de récurrence ; une ville par trajet au plus une fois ; pas de hold temporaire de place (paiement synchrone dans la transaction).

### 7.2 `README.md`
Sujet choisi, niveaux atteints (honnête), ce qui marche / reste à faire, commande de lancement, lien vers `docs/`.

### 7.3 Note conceptuelle (1 page PDF)
Plan : pourquoi le sujet 3 (le plus difficile, problème d'intervalles) → compréhension/découpage (chaîne de segments) → choix d'architecture (verrou par trajet + CHECK + idempotence, workflow, services) → ordre de travail (modèle → règles → produit → API → Docker, avec Docker dès J1) → place de l'IA → « avec une semaine de plus » (hold temporaire de place, paiement asynchrone Messenger, trajets récurrents, notifications temps réel, tests de charge). Génération : écrire en Markdown puis `pandoc note.md -o note-conceptuelle.pdf` (ou impression PDF du navigateur) ; **vérifier qu'elle tient sur 1 page**.

### 7.4 Traces IA (bonus +15)
- Sessions Claude Code : `~/.claude/projects/*/` (fichiers `.jsonl`) — copier les sessions du projet (ce dossier d'énoncé et le dépôt covoiturage), plus `CLAUDE.md`, configs d'agents/skills utilisés, extraits de prompts.
- **Nettoyer avant envoi** : `grep -rniE "(api[_-]?key|secret|password|token|@gmail)" trace/` ; retirer emails/données personnelles.
- `LISEZMOI.md` dans l'archive : outils et usages, contenu du ZIP, **3 enseignements** (où l'IA a fait gagner du temps ; où elle s'est trompée et comment je l'ai repéré — ex. un test de concurrence qui passait à tort car exécuté dans une transaction DAMA ; comment j'ai corrigé).
- Esprit critique visible : garder des exemples où vous avez **refusé ou corrigé** une proposition de l'IA.
- `zip -r traces-ia.zip traces-ia/`

---

## 8. Calendrier détaillé (fuseau Maroc)

| Créneau | Travail | Livrable / commit clé |
|---|---|---|
| **Lun 30/11 soir** (1h30) | Phase 0 : projet créé avec Git (fait) ; dépôt GitHub public ; `compose.yaml` MySQL 8.4 + Mailpit ; dépendances ; PHPStan | 1er commit (squelette) poussé |
| **Lun nuit** (3h) | N1 : entités, migrations (+CHECK), enums | `feat: modèle + migrations` |
| **Mar matin** (3h) | N1 : fixtures, EasyAdmin, `MODELE.md` ; démarrage N2 : `AvailabilityService`, `SegmentPricer` | N1 complet |
| **Mar mi-journée** (4h) | N2 : `BookingService` (verrou, idempotence, paiement fake) + `CancellationService` + `RefundPolicy` + tests | tests verts |
| **Mar après-midi** (2h) | N2 : workflow, scheduler fin de trajet, avis, test de concurrence parallèle | N2 complet |
| **Mar soir** (4h) | N3 : auth, recherche, réservation, espaces passager/conducteur, profils | parcours bout en bout |
| **Mer 8h-11h** | N4 : Nominatim, OSRM, caches, carte Leaflet, prix suggéré, tests `MockHttpClient` | N4 |
| **Mer 11h-13h** | N5 : entrypoint, Makefile, `INSTALL.md`, test sur clone propre | N5 |
| **Mer 14h-17h** | Docs : DECISIONS, README, note PDF, traces IA nettoyées + ZIP, PHPStan/CS-Fixer, passe finale | tout poussé |
| **Mer 17h-19h** | Test d'installation à froid, relecture, tag `v1.0` | gel du code |
| **Mer ≤ 20h** | **Envoi à `pfe@educationmedia.ma`** (marge de 2h avant 22h) | lien dépôt + sujet + PDF + ZIP |

Règle d'or : **si N3 ou N4 prend du retard, couper** (ex. profil public, scheduler) mais ne jamais sacrifier N2, les tests, Docker et la documentation.

---

## 9. Structure cible du dépôt

```
pfe-covoiturage/
├── compose.yaml · Makefile · .env.example · INSTALL.md · README.md
├── docker/{php/Dockerfile,php/entrypoint.sh,nginx/default.conf}
├── docs/
│   ├── PLAN.md · MODELE.md · DECISIONS.md
│   ├── diagrams/   (*.drawio + export *.png)
│   └── enonce/     (00-demarche.md, sujet-3-covoiturage.md)
├── migrations/
├── src/
│   ├── Entity/ Enum/ Repository/
│   ├── Domain/{Booking,Trip,Pricing,Review}/   (services métier + exceptions)
│   ├── Infrastructure/{Geocoding,Routing,Payment}/
│   ├── Controller/ (Web, Driver, Passenger) · Controller/Admin/ (EasyAdmin)
│   ├── Security/Voter/ · Command/ · Scheduler/ · DataFixtures/
├── templates/ · assets/controllers/{map,stops-collection}_controller.js
└── tests/{Unit,Integration,Concurrency,Infrastructure}/
```

---

## 10. Vérification de bout en bout

1. `docker compose down -v && docker compose up --build` → l'appli répond sur http://localhost:8080 avec données de démo sans autre commande.
2. `docker compose exec php bin/phpunit` → tout vert (unitaires + intégration) ; `--group concurrency` → vert (3 places, 10 requêtes parallèles ⇒ exactement 3 confirmées).
3. Scénario manuel : se connecter en passager → chercher Agadir→Marrakech → réserver 2 places sur Agadir→Essaouira → se connecter avec un 2e passager → réserver Essaouira→Marrakech : places correctes ; annuler → remboursement affiché conforme à la politique ; vérifier le mail dans Mailpit.
4. Conducteur : publier un trajet à 3 étapes → prix suggérés OSRM + carte Leaflet affichée ; couper le réseau → dégradation Haversine sans erreur.
5. Admin : `/admin` accessible, interdit aux non-admin (403).
6. `vendor/bin/phpstan analyse` sans erreur ; `git log --oneline | wc -l` ≥ ~35 commits, aucun force-push, `.env.example` sans secret, aucune clé dans le dépôt ni dans le ZIP des traces.
7. Dernière relecture de la checklist d'envoi : lien dépôt public ✔ · sujet choisi ✔ · note PDF 1 page ✔ · ZIP traces + `LISEZMOI.md` ✔ · envoyé **avant 22h00 le 2 décembre** ✔.

---
---

# ANNEXE A — Toutes les User Stories

Légende : **Prio** = M (Must) / S (Should) / C (Could — à couper en premier). **Niv.** = niveau du challenge. Chaque story a des critères d'acceptation (CA) vérifiables ; les CA deviennent directement des tests.

Acteurs : **Visiteur** (non connecté), **Passager**, **Conducteur** (même compte qu'un passager qui possède ≥ 1 véhicule), **Admin**, **Système** (scheduler).

## Epic 1 — Comptes et accès (N3)

| ID | Story | CA | Niv. | Prio |
|---|---|---|---|---|
| US-01 | En tant que **visiteur**, je veux créer un compte (email, mot de passe, nom, téléphone) afin de réserver ou publier. | Email unique ; mot de passe ≥ 8 car. hashé ; redirection vers l'accueil connecté ; erreur claire si email déjà pris. | 3 | M |
| US-02 | En tant qu'**utilisateur**, je veux me connecter / me déconnecter afin d'accéder à mon espace. | Mauvais mot de passe → message générique ; session persistante optionnelle (remember-me) ; protection CSRF. | 3 | M |
| US-03 | En tant qu'**utilisateur**, je veux être à la fois conducteur et passager avec un seul compte afin de ne pas me réinscrire. | Aucun choix de rôle à l'inscription ; devenir conducteur = ajouter un véhicule ; mêmes identifiants. | 3 | M |
| US-04 | En tant que **système**, je veux restreindre l'accès (`/admin`, `/conducteur`, `/mes-reservations`) afin de protéger les données. | Anonyme → redirection login ; non-admin sur `/admin` → 403 ; on ne peut pas modifier le trajet/la réservation d'autrui (voters). | 3 | M |

## Epic 2 — Référentiel et back-office (N1)

| ID | Story | CA | Niv. | Prio |
|---|---|---|---|---|
| US-05 | En tant qu'**admin**, je veux gérer les villes (nom, région, lat/lng) afin d'alimenter les trajets. | CRUD EasyAdmin ; slug unique ; coordonnées validées (lat −90..90, lng −180..180). | 1 | M |
| US-06 | En tant qu'**admin**, je veux consulter/modifier utilisateurs, véhicules, trajets, réservations, avis afin de superviser la plateforme. | CRUD ou lecture seule selon l'objet ; filtres et recherche ; pagination. | 1 | M |
| US-07 | En tant que **développeur/évaluateur**, je veux des données de démonstration réalistes afin de voir l'application vivre dès le démarrage. | ≥ 12 villes réelles, ≥ 10 utilisateurs, ≥ 8 véhicules, ≥ 15 trajets multi-étapes, ≥ 25 réservations dont des portions qui se chevauchent, des trajets passés avec avis ; chargées par une seule commande, idempotentes. | 1 | M |
| US-08 | En tant que **développeur**, je veux que la base refuse les données incohérentes afin de garantir l'intégrité. | CHECK (`seats_booked ≤ capacity`, notes 1..5, `from < to`) ; clés uniques (avis, idempotence, position d'étape) ; testé. | 1/2 | M |

## Epic 3 — Conducteur : véhicules et publication (N1/N3)

| ID | Story | CA | Niv. | Prio |
|---|---|---|---|---|
| US-09 | En tant que **conducteur**, je veux enregistrer mes véhicules (marque, modèle, couleur, plaque, places) afin de les associer à mes trajets. | Plaque unique ; places 1..8 ; je ne vois/modifie que mes véhicules ; suppression refusée si utilisé par un trajet à venir. | 3 | M |
| US-10 | En tant que **conducteur**, je veux publier un trajet avec départ, arrivée, étapes intermédiaires, horaires, nombre de places et prix par portion afin d'être trouvé. | ≥ 2 étapes ; positions ordonnées ; horaires strictement croissants ; une ville max une fois ; places ≤ places du véhicule ; segments créés automatiquement ; départ dans le futur. | 1/3 | M |
| US-11 | En tant que **conducteur**, je veux un prix suggéré par portion basé sur la distance routière et voir le trajet sur une carte afin de fixer un prix juste. | OSRM appelé (ou cache) ; prix = distance × taux arrondi aux 5 dirhams ; modifiable ; carte Leaflet avec tracé + marqueurs ; repli Haversine si OSRM KO. | 4 | S |
| US-12 | En tant que **conducteur**, je veux voir mes trajets publiés avec les passagers, places restantes et historique afin de m'organiser. | Liste à venir/passés ; par trajet : passagers, portion, nb de places, téléphone ; places libres par segment. | 3 | M |
| US-13 | En tant que **conducteur**, je veux modifier un trajet dans des limites claires afin de gérer les imprévus. | Sans réservation : tout modifiable ; avec réservation : étapes verrouillées, horaires ±30 min + mail aux passagers ; au-delà → message « annulez le trajet ». | 2/3 | S |
| US-14 | En tant que **conducteur**, je veux annuler un trajet afin de gérer un empêchement. | Avant départ uniquement ; toutes les réservations passent `CANCELLED_BY_DRIVER`, remboursées à 100 % ; mails ; compteur d'annulations +1 sur mon profil ; trajet absent des recherches. | 2 | M |

## Epic 4 — Passager : recherche et réservation (N2/N3)

| ID | Story | CA | Niv. | Prio |
|---|---|---|---|---|
| US-15 | En tant que **passager**, je veux rechercher par départ, arrivée et date afin de trouver un trajet. | Trouve aussi les trajets où départ/arrivée sont des étapes intermédiaires (ordre respecté) ; exclut passés, annulés, complets pour le nb de places demandé ; tri par heure ; affiche prix de la portion et places restantes. | 3 | M |
| US-16 | En tant que **passager**, je veux réserver tout ou partie du parcours afin de ne payer que ma portion. | Montée < descente ; prix = somme des segments × places ; places dispo = min sur les segments ; prix figé sur la réservation ; référence unique. | 2/3 | M |
| US-17 | En tant que **passager**, je veux réserver 1 à 4 places en une fois afin de voyager à plusieurs. | Atomique : tout ou rien ; refus clair si pas assez de places ; max 4. | 2 | M |
| US-18 | En tant que **système**, je veux qu'aucune surréservation ne soit possible, même simultanée, afin de ne jamais vendre une place deux fois. | N requêtes parallèles sur un trajet de 3 places → exactement 3 confirmées ; test automatisé multi-processus ; filet CHECK en base. | 2 | M |
| US-19 | En tant que **passager**, je veux qu'un double-clic ne crée pas deux réservations afin d'éviter un double débit. | Même clé d'idempotence → même réservation renvoyée. | 2 | M |
| US-20 | En tant que **passager**, je veux payer par un module simulé afin de finaliser la réservation. | Carte test OK → CONFIRMED + `Payment` ; carte `…0002` refusée → aucune réservation, aucune place consommée, message clair. | 2 | M |
| US-21 | En tant que **passager**, je veux voir mes réservations (à venir / passées) afin de suivre mes voyages. | Statuts lisibles, trajet, portion, prix, remboursement éventuel ; lien vers conducteur. | 3 | M |
| US-22 | En tant que **passager**, je veux voir les places d'un trajet se libérer quand quelqu'un annule afin de réserver la portion restante. | Après annulation de A→B, A→B redevient réservable ; B→C inchangé. | 2 | M |

## Epic 5 — Annulation et remboursement (N2)

| ID | Story | CA | Niv. | Prio |
|---|---|---|---|---|
| US-23 | En tant que **passager**, je veux annuler ma réservation avec une règle de remboursement claire afin de savoir ce que je récupère. | Avant l'annulation, je vois le montant remboursé : > 24 h 100 % ; 2–24 h 50 % ; < 2 h 0 % ; après départ refusé ; places rendues ; ligne `REFUND` ; mail. | 2 | M |
| US-24 | En tant que **conducteur**, je veux que mon annulation soit encadrée afin de ne pas léser les passagers. | Voir US-14 ; annulation après départ refusée. | 2 | M |
| US-25 | En tant que **système**, je veux calculer les remboursements de façon déterministe afin de pouvoir les tester. | `RefundPolicy` pure, testée aux bornes (24 h pile, 2 h pile) avec `MockClock`. | 2 | M |

## Epic 6 — Fin de trajet et avis (N2/N3)

| ID | Story | CA | Niv. | Prio |
|---|---|---|---|---|
| US-26 | En tant que **système**, je veux clore automatiquement les trajets terminés afin de débloquer les avis. | Commande/scheduler : dernier `arrival_at` < now → trajet `COMPLETED`, réservations `CONFIRMED` → `COMPLETED` ; idempotent. | 2 | M |
| US-27 | En tant que **passager**, je veux noter le conducteur (1..5 + commentaire) après le trajet afin d'aider la communauté. | Seulement si `COMPLETED`, ≤ 14 jours, une fois par réservation ; refus sinon avec message explicite. | 2 | M |
| US-28 | En tant que **conducteur**, je veux noter chacun de mes passagers après le trajet. | Mêmes règles que US-27 ; uniquement mes passagers ; un avis par passager et par trajet. | 2 | S |
| US-29 | En tant que **visiteur**, je veux consulter le profil d'un conducteur/passager (note moyenne, nb de trajets, nb d'annulations, avis) afin de choisir en confiance. | Moyennes séparées conducteur/passager ; avis récents paginés ; aucune donnée privée (email, téléphone) exposée. | 3 | S |

## Epic 7 — Carte et API externes (N4)

| ID | Story | CA | Niv. | Prio |
|---|---|---|---|---|
| US-30 | En tant que **admin**, je veux géocoder une ville via Nominatim afin de ne pas saisir lat/lng à la main. | User-Agent applicatif ; ≤ 1 req/s ; résultat mis en cache ; pas d'appel en doublon ; erreur gérée proprement. | 4 | S |
| US-31 | En tant que **conducteur**, je veux que l'itinéraire réel (distance, durée, tracé) soit calculé via OSRM afin d'afficher le trajet. | Appel avec timeout ; cache par coordonnées ; distances par jambe stockées dans les segments. | 4 | S |
| US-32 | En tant que **passager**, je veux voir le trajet sur une carte afin de comprendre le parcours. | Tuiles OSM avec attribution ; tracé + marqueurs aux étapes ; zoom ajusté. | 4 | S |
| US-33 | En tant que **système**, je veux survivre à une panne des API externes afin de ne jamais bloquer l'utilisateur. | OSRM KO → estimation Haversine × 1,3 + bandeau ; Nominatim KO → saisie manuelle ; jamais d'erreur 500 ; testé avec `MockHttpClient`. | 4 | S |

## Epic 8 — Livraison et qualité (N5 + méthode)

| ID | Story | CA | Niv. | Prio |
|---|---|---|---|---|
| US-34 | En tant qu'**évaluateur**, je veux lancer tout avec `docker compose up --build` afin de tester sans rien installer. | PHP-FPM + nginx + MySQL + Mailpit ; migrations et fixtures auto ; http://localhost:8080 opérationnel ; fonctionne sur clone propre. | 5 | M |
| US-35 | En tant qu'**évaluateur**, je veux un `INSTALL.md` pas à pas afin d'installer sans aide. | Prérequis, 3 commandes, comptes de démo, lancer les tests, dépannage (ports, SELinux, reset). | 5 | M |
| US-36 | En tant qu'**évaluateur**, je veux lire le modèle et les décisions afin de juger la conception. | `docs/MODELE.md` (diagrammes draw.io exportés en PNG + justifications) ; `docs/DECISIONS.md` daté, 5 questions tranchées, hypothèses listées. | méthode | M |
| US-37 | En tant qu'**évaluateur**, je veux une suite de tests automatisés lisible afin de vérifier les règles. | `phpunit` vert ; couvre portions, concurrence, annulation, avis, API mockées ; PHPStan niveau 6 propre. | méthode | M |
| US-38 | En tant qu'**évaluateur**, je veux un historique Git fidèle afin de comprendre la démarche. | ≥ 35 commits ciblés, messages explicites, code IA signalé, aucun squash/force-push, 1er commit = squelette Symfony. | méthode | M |
| US-39 | En tant qu'**évaluateur**, je veux la note conceptuelle et les traces IA afin d'évaluer la méthode et l'esprit critique. | Note PDF 1 page ; ZIP avec sessions, `LISEZMOI.md` (outils, contenu, 3 enseignements), secrets retirés. | méthode/bonus | M |

**Ordre de coupe si le temps manque** (du premier à sacrifier) : US-29 → US-28 → US-13 → US-30 → US-26 en scheduler (garder la commande manuelle) → CI GitHub Actions.

---

# ANNEXE B — Les prompts pour réaliser le projet

Mode d'emploi :
- Utilise **un prompt à la fois**, dans l'ordre. À la fin de chaque étape : lance les tests, **relis le diff**, puis `git commit` (code IA signalé). Les corrections que tu fais à l'IA = matière pour tes « 3 enseignements » (bonus +15).
- Les `<…>` sont des variables à adapter. Commence **toute nouvelle session** par le prompt P-00 (ou mets-le dans un `CLAUDE.md` à la racine du dépôt).
- Si une réponse de l'IA est mauvaise, **garde la trace du refus/correction** : c'est ce que les évaluateurs veulent voir.

## P-00 — Contexte permanent (à coller dans `CLAUDE.md`)

```
Tu m'aides à réaliser le PFE Challenge EMC, sujet 3 « Plateforme de covoiturage régional ».
Stack imposée : Symfony 7.4, PHP 8.5, MySQL 8.4, Doctrine ORM + migrations. Front : Twig + Turbo/Stimulus (AssetMapper, pas de build Node).
Dev en local : PHP 8.5 + Symfony CLI (`symfony serve`), commandes `php bin/console ...` et `composer ...`. MySQL 8.4 et Mailpit tournent dans Docker (`docker compose up -d db mailpit`, MySQL sur 127.0.0.1:3307, le 3306 étant pris par un MySQL local). Le même compose.yaml lance l'application complète pour le niveau 5. Le plan est dans docs/PLAN.md, l'énoncé dans docs/enonce/, les diagrammes dans docs/diagrams/.
Modèle clé : un trajet = chaîne de segments atomiques entre étapes ordonnées ; chaque segment a price_cents, distance_m, capacity, seats_booked. Une réservation A→C couvre les segments [from_position, to_position[. Places dispo = min(capacity - seats_booked) sur ces segments.
Règles : la monnaie est le dirham marocain (MAD) ; montants en entiers, en centimes de dirham (1 MAD = 100 centimes), affichés « 120,00 DH » avec format_currency('MAD') en locale fr_MA ; dates en UTC en base, temps via ClockInterface (jamais new \DateTime() dans le domaine), pas de logique métier dans les contrôleurs (services dédiés dans src/Domain), enums PHP pour les statuts.
Concurrence : verrou pessimiste par trajet (PESSIMISTIC_WRITE) dans une transaction + contraintes CHECK en base + clé d'idempotence.
Qualité : PHPStan niveau 6, PHP-CS-Fixer, tests PHPUnit pour chaque règle métier. Aucun secret dans le dépôt.
Mode de travail : fais de petites étapes, montre-moi le diff, lance les tests, propose un message de commit (conventional commits). Si une exigence est ambiguë, pose la question ou propose une hypothèse que je consignerai dans docs/DECISIONS.md. Ne réécris jamais l'historique Git.
Dis-moi explicitement quand tu n'es pas sûr ou quand tu fais une hypothèse.
```

## Phase 0 — Environnement

**P-01 — compose.yaml (dev + niveau 5)**
```
Le projet Symfony 7.4 existe déjà (créé avec symfony new, pack webapp, sans configuration Docker des recettes). Écris compose.yaml selon docs/PLAN.md § 1.2 : db (mysql:8.4, healthcheck, port 127.0.0.1:3307:3306), mailpit (8025 et 1025 sur 127.0.0.1), php (build ./docker/php) et web (nginx, 8080). Écris docker/php/Dockerfile (php:8.5-fpm-alpine + pdo_mysql, intl, zip, pcntl, composer ; pas d'opcache, intégré à PHP 8.5) et docker/nginx/default.conf. Volumes avec le flag :z (SELinux Fedora). Lance `docker compose up -d db mailpit`, crée la base, et vérifie avec `php bin/console dbal:run-sql "SELECT VERSION()"` que Symfony en local parle à MySQL 8.4. Explique chaque choix en une ligne.
```

**P-02 — Dépendances et configuration**
```
Le squelette Symfony 7.4 et le pack webapp sont déjà installés. Installe en local (composer) : symfony/workflow, symfony/clock, symfony/http-client, symfony/rate-limiter, symfony/lock, symfony/scheduler, symfony/uid, easycorp/easyadmin-bundle, twig/intl-extra ; en dev : maker-bundle, test-pack, doctrine-fixtures-bundle, zenstruck/foundry, dama/doctrine-test-bundle, phpstan (+ symfony, doctrine), php-cs-fixer. Configure .env.example sans secret (liste des variables de docs/PLAN.md § 1.3), MAILER_DSN vers Mailpit dans .env.dev, vérifie .gitignore, et vérifie que la page d'accueil répond avec `symfony serve`. Ajoute phpstan.neon (niveau 6) et .php-cs-fixer.dist.php. Propose le message du premier commit.
```

## Phase 1 — Niveau 1 : modèle

**P-03 — Entités et enums**
```
Crée les entités Doctrine (attributs PHP 8, typage strict) : User (email unique, roles, password, firstName, lastName, phone, createdAt), City (name, slug unique, region, latitude/longitude DECIMAL(9,6)), Vehicle (owner, brand, model, color, plate unique, seats), Trip (driver, vehicle, status enum TripStatus{PUBLISHED,CANCELLED,COMPLETED}, totalSeats, departureAt, distanceM, durationS, routeGeometry nullable, version @Version, createdAt), TripStop (trip, city, position, arrivalAt, departureAt ; uniques (trip,position) et (trip,city)), TripSegment (trip, fromStop, toStop, position, distanceM, priceCents, capacity, seatsBooked ; unique (trip,position)), Booking (reference unique, trip, passenger, fromStop, toStop, fromPosition, toPosition, seats, totalPriceCents, status enum BookingStatus{CONFIRMED,CANCELLED_BY_PASSENGER,CANCELLED_BY_DRIVER,COMPLETED}, idempotencyKey unique, cancelledBy, cancelledAt, refundCents, version, createdAt), Payment (booking, amountCents, type enum{PAYMENT,REFUND}, status enum, providerRef, createdAt), Review (booking, author, target, direction enum, rating, comment, createdAt ; unique (booking,author)). Ajoute les validations Symfony (Assert) et les index de docs/MODELE.md. Pas de logique métier dans les entités sauf des accesseurs simples (ex. Trip::getStopAt(position)). Génère aussi les repositories. Ne génère pas la migration encore.
```

**P-04 — Migration + CHECK**
```
Génère la migration Doctrine à partir des entités, vérifie le SQL produit, puis crée une seconde migration manuelle qui ajoute les contraintes CHECK : trip_segment (seats_booked >= 0 AND seats_booked <= capacity), vehicle.seats BETWEEN 1 AND 8, booking.seats BETWEEN 1 AND 8, booking from_position < to_position, review.rating BETWEEN 1 AND 5, avec down() symétrique. Applique-les, puis écris un test d'intégration qui prouve que MySQL refuse un UPDATE seats_booked = capacity + 1. Montre-moi la sortie de `doctrine:schema:validate`.
```

**P-05 — Fixtures de démonstration**
```
Écris les DataFixtures (Foundry + Faker locale fr_FR, mais données marocaines) : 12 villes marocaines réelles avec latitude/longitude correctes (Agadir, Tiznit, Taroudant, Essaouira, Safi, Marrakech, Casablanca, Rabat, El Jadida, Ouarzazate, Fès, Tanger), 1 admin, 9 utilisateurs dont un conducteur+passager, 8 véhicules, 15 trajets à 2-4 étapes (horaires réalistes, prix par segment cohérents en dirhams (≈ 0,70 DH/km, ex. Agadir→Marrakech ≈ 175 DH), capacités variables) dont 4 trajets passés, et 25 réservations dont des portions qui se chevauchent, en respectant strictement les compteurs seats_booked (les fixtures doivent passer par le même service que l'application, pas par des INSERT bruts, une fois le service écrit ; en attendant, calcule les compteurs). Ajoute quelques avis sur les trajets passés. Mot de passe de démo unique « demo1234 » (documenté). La commande doctrine:fixtures:load doit être idempotente.
```

**P-06 — Back-office EasyAdmin**
```
Installe et configure EasyAdmin : dashboard sur /admin réservé à ROLE_ADMIN, et un CRUD pour City, User (mot de passe hashé à l'édition), Vehicle, Trip (avec ses stops en lecture), Booking (lecture + statut), Review. Colonnes utiles, filtres, recherche. Pas de CRUD qui permette de casser les invariants (ex. Booking.seats en lecture seule). Ajoute un test fonctionnel : anonyme → redirection, ROLE_USER → 403, ROLE_ADMIN → 200.
```

**P-07 — Documentation du modèle**
```
Rédige docs/MODELE.md : diagramme ER draw.io (`docs/diagrams/04-modele-donnees-er.drawio`, exporté en PNG) fidèle aux entités réelles (relis les entités, ne recopie pas aveuglément), diagramme de classes des services prévus, explication du modèle « chaîne de segments » avec un exemple chiffré (A→B→C, capacité 3), tableau des contraintes/index et pourquoi chacun existe. Initialise docs/DECISIONS.md avec le format « ## 2026-11-30 — Titre / Contexte / Décision / Conséquences » et consigne les décisions déjà prises (argent en centimes de dirham, UTC, segments, verrou par trajet).
```

## Phase 2 — Niveau 2 : règles métier

**P-08 — Disponibilité et prix (domaine pur)**
```
Dans src/Domain/Trip et src/Domain/Pricing, crée : AvailabilityService (freeSeats(Trip,fromPos,toPos): int ; search(SearchCriteria): iterable<Trip> via une requête DQL/SQL optimisée — pars de la requête de docs/MODELE.md) et SegmentPricer (priceFor(Trip,from,to): int = somme des priceCents des segments ; suggest(int distanceM): int = distanceKm × taux paramétrable (0,70 DH/km), arrondi aux 5 dirhams supérieurs, en centimes de dirham). Valide les entrées (from<to, positions existantes) avec des exceptions de domaine typées. Écris d'abord les tests unitaires/intégration (TDD) : portions qui se chevauchent, trajet à 4 étapes, bornes, trajet complet, nb de places > dispo.
```

**P-09 — BookingService (le cœur)**
```
Implémente BookingService::book(BookingRequest $r): Booking selon docs/MODELE.md : $em->wrapInTransaction + verrou pessimiste PESSIMISTIC_WRITE sur le Trip, recherche d'une réservation existante par idempotencyKey (la renvoyer), validations (propre trajet interdit, trajet non PUBLISHED ou passé interdit, seats 1..4, from<to), calcul des places via AvailabilityService, incrément seats_booked sur chaque segment couvert, prix figé = SegmentPricer, référence unique lisible (ex. CV-XXXXXX), appel à l'interface PaymentGateway (implémentation FakePaymentGateway : carte se terminant par 0002 = refus), création du Payment. Si le paiement échoue, tout est annulé (exception) : aucune réservation, aucun compteur modifié. Exceptions de domaine typées (NotEnoughSeats, PaymentDeclined, InvalidBooking…). Utilise les workflows Symfony pour les transitions de statut. Explique-moi pourquoi le verrou est pris sur le Trip plutôt que sur chaque segment, et ce qui se passerait sans la transaction.
```

**P-10 — Tests de réservation**
```
Écris les tests d'intégration de BookingService (Foundry + DAMA) couvrant : le scénario de portions A→B ×2 / B→C ×3 / A→C ×2 refusé / A→B ×1 accepté (capacité 3) ; réserver 0, 5 places ; son propre trajet ; trajet passé/annulé ; paiement refusé → aucune trace ; idempotence (même clé deux fois) ; prix figé après modification ultérieure du prix du segment. Chaque test porte un nom qui décrit la règle (ex. test_a_seat_freed_at_an_intermediate_stop_can_be_resold). Lance la suite et corrige les vrais bugs trouvés (pas les tests).
```

**P-11 — Test de concurrence réelle**
```
Crée un test de concurrence qui ne peut PAS être faussé par une transaction englobante : groupe @group concurrency, sans DAMA, base de test dédiée. Crée un trajet de 3 places, puis lance 10 processus parallèles (symfony/process) exécutant une commande app:test:book (à créer, réservée à l'env test) qui tente de réserver 1 place avec des utilisateurs différents. Assert : exactement 3 CONFIRMED, seats_booked = 3 sur chaque segment, 7 échecs NotEnoughSeats, aucune exception SQL inattendue, aucun deadlock. Ajoute un second test déterministe à 2 connexions DBAL. Puis : désactive volontairement le verrou pour prouver que le test détecte la surréservation (et remets-le). Documente ce que tu as prouvé.
```

**P-12 — Annulation et remboursement**
```
Implémente RefundPolicy (pure, dépend de ClockInterface : >24h 100%, 2-24h 50%, <2h 0%, trajet parti = refus) et CancellationService : cancelByPassenger(Booking, User) et cancelByDriver(Trip, User). Même verrou par trajet, décrément des seats_booked sur les segments couverts, Payment de type REFUND, transitions via workflow, envoi d'un mail (Symfony Mailer, template Twig) au passager/conducteur concerné. L'annulation d'un trajet annule toutes ses réservations CONFIRMED, rembourse 100 % et incrémente un compteur d'annulations conducteur (ajoute le champ via migration). Tests : bornes exactes avec MockClock (24h00 pile, 2h00 pile, 1h59), annulation après départ refusée, mauvais utilisateur refusé, places réellement rendues, double annulation refusée.
```

**P-13 — Fin de trajet et avis**
```
Implémente TripCompletionService + la commande app:trips:complete (idempotente) et sa planification via Symfony Scheduler (toutes les 15 min). Implémente ReviewService : submit() autorisé seulement si booking COMPLETED, dans les 14 jours après la fin, par le passager (vers le conducteur) ou le conducteur (vers un de ses passagers), un seul avis par auteur et par réservation, note 1..5. Calcul des moyennes conducteur/passager dans un service dédié. Tests : refus avant fin, refus après 14 jours (MockClock), refus en doublon, refus par un tiers, acceptation des deux sens, moyennes exactes.
```

**P-14 — Revue critique du cœur (génère des traces d'esprit critique)**
```
Fais une revue adversariale de BookingService, CancellationService et AvailabilityService : cherche race conditions, deadlocks possibles (ordre de verrous), cas où seats_booked pourrait devenir négatif ou dépasser capacity, problèmes de fuseau horaire, arrondis d'argent, double remboursement, N+1 queries. Pour chaque problème : scénario concret reproductible, gravité, correctif proposé. Ne corrige rien avant mon accord ; j'écrirai d'abord un test qui échoue pour chaque problème retenu.
```

## Phase 3 — Niveau 3 : produit

**P-15 — Authentification**
```
Mets en place la sécurité : form login, inscription (RegistrationType avec validations, email unique), logout, remember-me, CSRF. Rôles ROLE_USER/ROLE_ADMIN. Voters TripVoter (EDIT/CANCEL = conducteur propriétaire) et BookingVoter (CANCEL/VIEW = passager propriétaire ou conducteur du trajet). access_control : /admin ROLE_ADMIN, /conducteur et /mes-reservations ROLE_USER. Layout Twig de base (navbar adaptée au statut, flash messages). Tests fonctionnels : inscription, login, accès interdit, vote.
```

**P-16 — Recherche et page trajet**
```
Crée la page d'accueil avec formulaire de recherche (départ, arrivée, date, nombre de places) et la page de résultats appelant AvailabilityService::search. Chaque résultat : horaire à la montée et à la descente, durée, prix de la portion, places restantes, conducteur + note, véhicule. Page détail d'un trajet : liste des étapes avec horaires, prix par segment, formulaire de réservation (select montée/descente restreint aux étapes valides, nb de places, champ carte de test). Pagination et état « aucun résultat ». Tests fonctionnels de la recherche (trajet avec étape intermédiaire trouvé, complet exclu, passé exclu).
```

**P-17 — Réservation et espace passager**
```
Implémente le contrôleur de réservation (POST avec jeton CSRF + idempotencyKey généré à l'affichage), la page de confirmation, et /mes-reservations (à venir/passées). Sur chaque réservation à venir : bouton Annuler qui affiche d'abord le remboursement exact calculé par RefundPolicy dans une confirmation Turbo. Gère proprement les erreurs de domaine (messages flash lisibles, pas de 500). Bouton « Laisser un avis » visible seulement quand ReviewService l'autorise. Tests fonctionnels du parcours complet.
```

**P-18 — Espace conducteur**
```
Crée /conducteur : CRUD véhicules (limité au propriétaire), liste des trajets (à venir/passés), détail d'un trajet avec passagers et places libres par segment, annulation de trajet (confirmation montrant le nombre de passagers remboursés). Formulaire de publication de trajet avec collection dynamique d'étapes via un contrôleur Stimulus (ajouter/supprimer/réordonner), choix de ville, horaires, prix par segment, génération automatique des segments à l'enregistrement dans un service TripFactory (validations : ≥2 étapes, horaires croissants, ville unique, départ futur, places ≤ véhicule). Règle de modification (US-13). Tests du TripFactory et du formulaire.
```

**P-19 — Profils publics**
```
Crée /profil/{id} : note moyenne conducteur et passager, nombre de trajets réalisés, nombre d'annulations conducteur, avis reçus paginés. Aucun email/téléphone exposé. Optimise les requêtes (agrégats SQL, pas de N+1) et vérifie avec le profiler. Test fonctionnel.
```

## Phase 4 — Niveau 4 : API externes

**P-20 — Clients Nominatim et OSRM**
```
Crée src/Infrastructure/Geocoding/GeocodingClient (Nominatim) et src/Infrastructure/Routing/RoutingClient (OSRM) via HttpClientInterface, derrière des interfaces. Contraintes à respecter et documenter : Nominatim = User-Agent applicatif générique (paramètre d'env, sans email personnel), 1 requête/seconde max (symfony/rate-limiter), pas d'autocomplétion, cache en base (table geocode_cache, hash de la requête) ; OSRM public = timeouts de 3 s, cache en base (route_cache) par hash des coordonnées, geometries=geojson, récupération des distances par jambe. Repli Haversine × 1,3 si OSRM échoue (retourne un objet Route avec flag approximate=true). Tests avec MockHttpClient : succès, timeout, réponse vide, 429, cache hit (zéro appel réseau). Aucun test ne doit joindre Internet.
```

**P-21 — Prix suggéré et carte**
```
Branche RoutingClient dans TripFactory/le formulaire de publication : à la saisie des étapes, le conducteur obtient la distance et le prix suggéré de chaque segment (SegmentPricer::suggest), modifiable. Stocke distanceM, durationS, routeGeometry sur le Trip. Crée le contrôleur Stimulus map_controller.js avec Leaflet (importmap) : tuiles OSM avec attribution obligatoire, polyline GeoJSON, marqueurs sur les étapes, fitBounds ; affiche la carte sur la page détail du trajet et dans le formulaire. Bandeau « estimation approximative » si approximate=true. Ajoute la section « Respect des CGU Nominatim/OSRM » dans docs/DECISIONS.md.
```

## Phase 5 — Niveau 5 : livraison

**P-22 — Docker prêt à l'emploi**
```
Transforme l'environnement de dev en livraison « une commande » : docker/php/entrypoint.sh (attend MySQL, composer install si vendor absent, migrations, fixtures seulement si la table user est vide, puis php-fpm), Makefile (up, down, test, reset, logs, shell), compose.yaml fiabilisé (healthchecks, depends_on condition, volumes nommés). Objectif : sur une machine vierge, `git clone` puis `docker compose up --build` suffit. Écris INSTALL.md : prérequis, installation en 3 commandes, URLs (8080, 8025, /admin), comptes de démo, lancer tests/PHPStan, dépannage (ports occupés, SELinux :z, droits sur var/, repartir de zéro avec down -v). Puis exécute toi-même le scénario de clone propre dans un dossier neuf et montre-moi la sortie.
```

**P-23 — CI (optionnel)**
```
Ajoute .github/workflows/ci.yml : service MySQL 8.4, PHP 8.5, composer install avec cache, migrations sur base de test, phpunit (unit + integration, sans le groupe concurrency si instable), phpstan, php-cs-fixer --dry-run. Ajoute le badge au README.
```

## Phase 6 — Livrables méthode

**P-24 — Qualité finale**
```
Lance PHPStan niveau 6, php-cs-fixer, toute la suite de tests, et `doctrine:schema:validate`. Corrige ce qui est réellement faux, sans masquer d'erreurs (pas de baseline sauf justification écrite). Cherche aussi : secrets ou emails personnels dans le dépôt, TODO oubliés, routes non protégées, requêtes N+1 sur les pages recherche/profil/espace conducteur. Donne-moi un rapport court des problèmes trouvés et corrigés.
```

**P-25 — README, DECISIONS, note conceptuelle**
```
1) Rédige README.md : sujet choisi, niveaux atteints (sois honnête sur ce qui manque), fonctionnalités, architecture en 10 lignes, commande de lancement, lien vers docs/ et INSTALL.md, comptes de démo. 2) Complète docs/DECISIONS.md avec mes réponses justifiées aux 5 questions du sujet (pars de l'annexe du plan mais adapte à ce que j'ai vraiment implémenté — relis le code) et la liste des hypothèses. 3) Rédige la note conceptuelle d'UNE page (Markdown, ~450 mots, voix à la première personne) : pourquoi ce sujet, découpage du besoin, choix d'architecture, ordre d'avancement et pourquoi, place de l'IA, ce que je ferais avec une semaine de plus. Puis donne la commande pandoc pour générer le PDF et vérifie qu'il tient sur 1 page.
```

**P-26 — Traces IA et LISEZMOI**
```
Aide-moi à préparer l'archive des traces IA : liste où se trouvent les sessions Claude Code de ce projet (~/.claude/projects/…), propose un script qui les copie dans traces-ia/ avec les fichiers de configuration d'agent (CLAUDE.md, skills utilisés), puis un grep de détection de secrets/emails/données personnelles (clés d'API, mots de passe, tokens, emails) et liste ce qu'il faut anonymiser. Rédige le LISEZMOI.md de l'archive : outils utilisés et à quoi, contenu du ZIP, et mes 3 enseignements (où l'IA m'a fait gagner du temps, où elle s'est trompée et comment je l'ai repéré, comment je vérifie) — ne l'invente pas : propose un brouillon à partir des corrections que j'ai réellement faites dans l'historique Git et les sessions, et je le corrigerai. Termine par `zip -r traces-ia.zip traces-ia/`.
```

**P-27 — Checklist d'envoi**
```
Vérifie point par point avant l'envoi à pfe@educationmedia.ma : dépôt public accessible sans authentification, dernier commit poussé, historique non réécrit (git log + reflog), .env.example sans secret, installation à froid réussie, tests verts, note PDF d'une page, ZIP nettoyé avec LISEZMOI.md, sujet mentionné. Rédige l'email (objet, 4 éléments demandés, ton professionnel) ; je l'enverrai moi-même avant 20h le mercredi 2 décembre.
```

## Prompts « de secours » (à utiliser selon les besoins)

- **Débogage** : `Voici l'erreur et le code concerné. Avant de proposer un correctif, explique la cause racine avec les éléments qui le prouvent ; propose ensuite le correctif minimal et un test qui reproduisait le bug.`
- **Refus d'une mauvaise idée** : `Ta proposition ajoute <X> (dépendance / complexité). Justifie par rapport à une solution plus simple dans le périmètre du challenge ; si tu ne peux pas, reviens à l'approche simple.`
- **Vérification d'une affirmation** : `Tu affirmes que <comportement MySQL/Doctrine/Symfony>. Montre-moi comment le vérifier (commande ou test) plutôt que de me demander de te croire.`
- **Revue avant commit** : `Relis ce diff comme un relecteur sévère : bugs, cas limites, noms trompeurs, tests manquants, code mort. Liste par gravité, sans reformater le code existant.`
- **Rattrapage de retard** : `Il me reste <X> heures. Voici l'état (niveaux atteints, tests). Propose le plus petit ensemble de tâches qui maximise le barème, dans l'ordre, et dis ce que je dois couper.`

