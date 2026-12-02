# Covoiturage régional

Plateforme de covoiturage entre les villes d'une région marocaine. Projet de fin d'études, Challenge EMC, sujet 3.

Un conducteur publie un trajet avec des étapes, par exemple Agadir → Essaouira → Safi → Casablanca, et fixe le prix de chaque tronçon. Un passager cherche un trajet entre deux villes, qui peuvent être des étapes intermédiaires, et voit le prix et les places de sa portion.

- Spécifications métier (user stories US-01 à US-32) : [docs/PLAN.md](docs/PLAN.md)
- Décisions et hypothèses prises en cours de route : [docs/DECISIONS.md](docs/DECISIONS.md)
- Énoncé : [docs/enonce/](docs/enonce/)
- Diagrammes draw.io, à jour avec le code : [docs/diagrams/](docs/diagrams/). Ils couvrent les cas d'utilisation, les classes du domaine, les services, le modèle de données, les états du trajet et de la réservation, et la séquence d'une réservation sans surréservation.

## Ce qui fonctionne aujourd'hui

| Domaine | User stories |
|---|---|
| Comptes : inscription, connexion, contrôle d'accès | US-01 à US-04 |
| Back-office EasyAdmin : villes, utilisateurs, véhicules, trajets, réservations, factures, avis | US-05, US-06 |
| Véhicules : devenir conducteur, modifier, supprimer ou archiver | US-07 |
| Trajets : publier avec étapes, prix par tronçon, espace conducteur, modifier, annuler | US-08 à US-12 |
| Passagers : rechercher un trajet, consulter sa fiche et le prix d'une portion | US-13, US-14 |
| Réservation : une portion, 1 à 4 places, sans survente ni doublon, passagers visibles par le conducteur | US-15, US-16, US-18, US-19, US-20 |
| Paiement simulé par carte, remboursement à l'annulation du trajet | US-17 |
| Mes réservations : à venir et historique, état vu par le passager, remboursement | US-21 |
| Annulation par le passager : barème selon le délai avant la montée, places rendues, remboursement | US-22 |
| Clôture automatique des trajets terminés et de leurs réservations (Scheduler, toutes les 5 minutes) | US-23 |
| Avis : le passager note le conducteur, le conducteur note ses passagers (14 jours), note moyenne affichée | US-24, US-25 |
| Profil public : notes conducteur et passager, trajets effectués et annulés, avis reçus | US-26 |
| Back-office : bouton « Localiser » qui trouve la position d'une ville (Nominatim, avec cache et une demande par seconde) | US-27 |
| Prix suggéré par tronçon selon la distance routière (OSRM, 0,70 DH par km), distance et durée du trajet enregistrées | US-28 |
| Carte du trajet : tracé routier et étapes (Leaflet, tuiles OpenStreetMap), sur la fiche et dans l'espace conducteur | US-29 |
| Sans service de carte : distance estimée à vol d'oiseau × 1,3 et signalée, prix suggéré sur estimation, jamais de page d'erreur | US-30 |
| Emails aux passagers : réservation confirmée, horaires décalés, trajet annulé, annulation confirmée (envoi asynchrone) | US-31 |
| Facture PDF du passager après le paiement, avoir après un remboursement, jointes aux emails et téléchargeables | US-32 |

Toutes les user stories de [docs/PLAN.md](docs/PLAN.md) sont faites.

## Stack

- Symfony 7.4, PHP 8.5, MySQL 8.4, Doctrine ORM et migrations
- Twig, Turbo et Stimulus (AssetMapper, sans Node)
- EasyAdmin pour le back-office
- PHPUnit, Foundry, PHPStan niveau 6, PHP-CS-Fixer
- Docker Compose : MySQL, Mailpit, PHP-FPM et nginx

## Lancer le projet avec Docker Compose

### Prérequis

- Docker et Docker Compose v2 (`docker compose version`)
- Git
- Les ports **8080** (application), **3307** (MySQL) et **8025** (Mailpit) libres sur la machine

### 1. Récupérer le code et créer le fichier `.env`

```bash
git clone https://github.com/RIDABOUZOUR/pfe-covoiturage-emc.git
cd pfe-covoiturage-emc
cp .env.example .env
```

Dans `.env`, renseignez `APP_SECRET`, laissé vide dans le modèle. Générez une valeur avec :

```bash
openssl rand -hex 16
```

Le fichier `.env` n'est jamais commité. `.env.example` sert de modèle et ne contient que des identifiants de développement.

### 2. Démarrer les conteneurs

```bash
docker compose up -d --build
```

| Service | Rôle | Adresse |
|---|---|---|
| `web` | nginx | http://127.0.0.1:8080 |
| `php` | PHP-FPM 8.5 et Composer | interne |
| `db` | MySQL 8.4 (bases `covoiturage` et `covoiturage_test`) | 127.0.0.1:3307 |
| `mailpit` | boîte mail de test | http://127.0.0.1:8025 |
| `worker` | Messenger : clôture des trajets terminés toutes les 5 minutes (US-23) et envoi des emails aux passagers (US-31) | interne |

Dans les conteneurs `php` et `worker`, `DATABASE_URL` et `MAILER_DSN` pointent déjà vers `db` et `mailpit`, et `DEFAULT_URI` vers http://127.0.0.1:8080 (liens des emails) : il n'y a rien à modifier dans `.env` pour ça.

### 3. Installer les dépendances, créer le schéma, charger les données de démonstration

```bash
docker compose exec php composer install
docker compose exec php php bin/console doctrine:migrations:migrate -n
docker compose exec php php bin/console app:demo:load
docker compose exec php php bin/console app:trips:route   # facultatif : tracés routiers des cartes (US-29)
```

`composer install` installe aussi les assets JavaScript (`importmap:install`). Vous pouvez relancer `app:demo:load` sans risque : la commande ne crée pas de doublons.

### 4. Ouvrir l'application

http://127.0.0.1:8080

Les données de démonstration contiennent les villes de la région, trois conducteurs avec leurs trajets à venir et une passagère. Tous ont le mot de passe `demo-covoiturage` :

- `youssef.alaoui@example.test` (conducteur)
- `salma.bennani@example.test` (conductrice)
- `karim.idrissi@example.test` (conducteur)
- `nadia.chraibi@example.test` : passagère seule, sans véhicule. On ne devient conducteur qu'en enregistrant son premier véhicule (US-03).

Ces adresses sont fictives (le domaine `example.test` est réservé) et les numéros de téléphone aussi.

Pour essayer :
1. Sur l'accueil, cherchez **Essaouira → Casablanca** à la date du premier trajet de Youssef, puis cliquez sur « Voir le trajet ». La portion coûte 265,00 DH par place.
2. Connectez-vous comme Salma, choisissez la portion et le nombre de places, puis « Réserver ». Payez avec la carte de test **4242 4242 4242 4242** (expiration future, CVC quelconque à 3 chiffres) : la réservation reçoit une référence `CV-…`. Une carte se terminant par **0002** (par exemple 4000 0000 0000 0002) est refusée, et rien n'est réservé.
3. Connectez-vous comme Youssef, puis ouvrez **Mes trajets** pour publier, modifier ou annuler un trajet, et voir vos passagers.
4. Connectez-vous comme Nadia : l'accueil indique « Vous êtes passager », sans badge Conducteur, et le menu propose « Devenir conducteur ». Ses réservations sont dans **Mes réservations**, avec leur facture PDF.
5. Ouvrez Mailpit (http://127.0.0.1:8025) pour lire les emails envoyés aux passagers, avec la facture en pièce jointe.

Les données de démonstration contiennent déjà cinq réservations entre ces comptes, dont deux de Nadia.

Pour le **back-office**, il faut un compte administrateur. Donnez ce rôle à un compte existant, par exemple un compte que vous venez de créer avec « Créer un compte » :

```bash
docker compose exec php php bin/console app:user:promote votre.email@example.test
```

Le lien « Back-office » apparaît alors dans le menu, vers http://127.0.0.1:8080/admin.

## Lancer les tests

Les tests utilisent la base `covoiturage_test`, créée automatiquement au premier démarrage de MySQL. Aucun test n'appelle Internet, et le temps y est simulé (`MockClock`).

```bash
# Suite complète. La limite mémoire par défaut de l'image (128M) est juste :
# un arrêt prématuré de PHP a été observé une fois sans cette option.
docker compose exec php php -d memory_limit=512M bin/phpunit

# Le test de concurrence (tests/Concurrency) lance 10 processus PHP : il prend quelques secondes.

# Ordre aléatoire, pour repérer les tests qui dépendent les uns des autres
docker compose exec php php -d memory_limit=512M bin/phpunit --order-by=random

# Analyse statique et style
docker compose exec php php vendor/bin/phpstan analyse --memory-limit=512M
docker compose exec php php vendor/bin/php-cs-fixer fix --dry-run --diff
```

> **Limite connue dans le conteneur.** La bibliothèque ICU de l'image Alpine embarque des données de fuseaux horaires plus anciennes (2025b) que celles de PHP (2026.6). Pour décembre 2026, elles ne donnent pas le même décalage pour Casablanca. Les dates écrites en toutes lettres (« mercredi 2 décembre à 09:00 ») sont donc décalées d'une heure par rapport aux horaires seuls (« 08:00 »), et 2 tests fonctionnels échouent dans le conteneur. En local, avec les données à jour de la machine, toute la suite passe. Voir [docs/DECISIONS.md](docs/DECISIONS.md).

## Développement en local, sans le conteneur PHP

C'est la façon de travailler au quotidien : seuls MySQL et Mailpit tournent dans Docker.

Prérequis : PHP 8.5 (extensions `intl`, `pdo_mysql`, `zip`) et la [Symfony CLI](https://symfony.com/download).

```bash
cp .env.example .env          # puis renseigner APP_SECRET
docker compose up -d db mailpit
composer install
php bin/console doctrine:migrations:migrate -n
php bin/console app:demo:load
symfony serve                 # http://127.0.0.1:8000
php bin/phpunit
```

Clôture des trajets terminés (US-23) et emails aux passagers (US-31) : ils passent par le service `worker` de Docker Compose. En local, lancez le worker en arrière-plan avec `symfony run -d php bin/console messenger:consume async scheduler_default` ; les emails arrivent alors dans Mailpit (http://127.0.0.1:8025). On peut aussi clôturer à la main avec `php bin/console app:trips:complete`. Un email qui a échoué (serveur d'emails en panne) se relance avec `php bin/console messenger:failed:retry`. Le lien « Voir ma réservation » d'un email créé hors d'une page web (par exemple par `app:demo:load`) part de `DEFAULT_URI`, qui vaut `http://127.0.0.1:8080` ; avec `symfony serve`, mettez dans `.env.local` l'adresse qu'il affiche, par exemple `DEFAULT_URI=http://127.0.0.1:8000`.

Factures (US-32) : chaque paiement donne une facture (`FA-2026-000001`), chaque remboursement un avoir (`AV-…`). Le passager les télécharge depuis sa réservation, et l'administrateur les retrouve dans le back-office (menu Factures). Les réservations de démonstration chargées avant US-32 n'en ont pas : `php bin/console app:invoices:issue` les émet (`--dry-run` pour voir combien). L'émetteur affiché (`app.company` dans `config/services.yaml`) est fictif.

Localisation des villes (US-27) : le bouton « Localiser » du back-office interroge Nominatim (OpenStreetMap). L'application s'identifie par la variable `NOMINATIM_USER_AGENT` ; pour un déploiement réel, mettez-y le nom de l'application et un contact, dans `.env.local`. Les réponses sont conservées dans la table `geocode_cache`, et les tests n'appellent jamais Nominatim.

Prix suggérés (US-28) : le bouton « Suggérer les prix » du formulaire de trajet interroge le serveur OSRM public (`OSRM_URL`), une demande par tronçon jamais vu, une par seconde au plus. Les itinéraires sont conservés dans la table `route_cache`, et les tests n'appellent jamais OSRM.

Carte des trajets (US-29) : les trajets de démonstration n'ont pas d'itinéraire, et leur carte relie donc les étapes en ligne droite. Pour afficher le tracé routier, lancez une fois `php bin/console app:trips:route` (ou `--dry-run` pour voir ce qui serait calculé). Cela prend environ 30 secondes, à raison d'une demande à OSRM toutes les 2 secondes.

Sans service de carte (US-30) : si OSRM ne répond pas, la distance est estimée à vol d'oiseau × 1,3 et signalée par un bandeau. Relancez `php bin/console app:trips:route` quand le service est revenu pour la remplacer par la distance routière.

`.env.example` pointe déjà vers MySQL sur `127.0.0.1:3307`. Pour recevoir les emails dans Mailpit, mettez `MAILER_DSN=smtp://127.0.0.1:1025` dans `.env` ou dans `.env.local`.

## Dépannage

- **Port déjà utilisé** : MySQL est publié sur le port 3307, parce que le 3306 est souvent pris par un MySQL local. Si 8080, 3307 ou 8025 est occupé, changez le port à gauche des `:` dans un fichier `compose.override.yaml`, que Docker Compose lit automatiquement.
- **Fichiers appartenant à `root` (Linux)** : les commandes lancées avec `docker compose exec php …` tournent en `root`. Les fichiers créés dans le dossier du projet (`vendor/`, `var/`, `.phpunit.cache/`) lui appartiennent alors. Si vous repassez ensuite au développement local, rendez-les à votre utilisateur :
  ```bash
  sudo chown -R "$(id -u):$(id -g)" vendor var assets/vendor public/bundles .phpunit.cache
  ```
- **SELinux (Fedora)** : les volumes sont montés avec l'option `:z` dans `compose.yaml`. Il n'y a rien à faire.
- **Repartir de zéro** : la commande suivante supprime les conteneurs et la base de données. Reprenez ensuite à l'étape 2.
  ```bash
  docker compose down -v
  ```

## Organisation du code

```
src/
  Domain/        logique métier par domaine : services, DTO, exceptions, événements
                 (Account, Fleet, Geography, Trip, Booking, Payment, Review, Routing, Notification, Invoicing, Money)
  Infrastructure/ clients HTTP avec cache : Nominatim (Geocoding) et OSRM (Routing)
  Entity/        entités Doctrine
  Repository/    requêtes Doctrine
  Controller/    contrôleurs fins, qui délèguent au domaine ; Admin/ pour EasyAdmin
  Form/          formulaires Symfony
  Security/      voters : conducteur, véhicules, trajets, réservations, factures
  Twig/          filtres et fonctions d'affichage (prix en DH, statut d'un trajet ou d'une réservation)
  Command/       commandes app:* (données de démo, clôture, itinéraires, factures, administrateur)
  Scheduler/     tâches récurrentes (clôture des trajets terminés)
  Demo/          données de démonstration
templates/       vues Twig, emails (email/) et factures PDF (invoice/)
assets/          contrôleurs Stimulus
migrations/      migrations Doctrine
tests/           Unit/, Integration/, Functional/
docker/          image PHP, configuration nginx, initialisation MySQL
```

Quelques règles du projet. Les règles complètes sont dans [CLAUDE.md](CLAUDE.md) et [docs/DECISIONS.md](docs/DECISIONS.md).
- **Argent** : les montants sont stockés en centimes de dirham (`*_cents`).
- **Dates** : elles sont stockées en UTC et affichées à l'heure de Casablanca. Le temps passe toujours par `ClockInterface`.
- **Logique métier** : elle se trouve dans `src/Domain`. Les statuts sont des enums PHP, et le cycle de vie d'un trajet passe par `symfony/workflow`.
- **Commits** : petits et fréquents, au format Conventional Commits en français. Le code produit avec l'IA est signalé par le trailer `Co-Authored-By`.
