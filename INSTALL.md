# Installation

Ce guide installe et lance l'application complète avec Docker : PHP-FPM et Symfony, nginx, MySQL et Mailpit. Une seule commande suffit. La première fois, comptez quelques minutes, le temps de télécharger les images et les dépendances.

## 1. Prérequis

- **Docker** et **Docker Compose v2**. Vérifiez avec `docker compose version`.
- **Git**.
- Une connexion Internet pour la première installation : images Docker, paquets Composer, bibliothèques JavaScript.
- Les ports **8080** (application), **3307** (MySQL) et **8025** (Mailpit) libres sur la machine. Si l'un d'eux est pris, voir le [dépannage](#6-dépannage).

Rien d'autre n'est nécessaire : ni PHP, ni Composer, ni MySQL sur la machine.

## 2. Installer et lancer

```bash
git clone https://github.com/RIDABOUZOUR/pfe-covoiturage-emc.git
cd pfe-covoiturage-emc
docker compose up -d --build
```

Au premier démarrage, le conteneur `php` fait tout, sans autre commande ([docker/php/entrypoint.sh](docker/php/entrypoint.sh)) :

1. il crée `.env` à partir de `.env.example` ;
2. il génère un `APP_SECRET` dans `.env.local`, qui n'est pas commité ;
3. il installe les dépendances (`composer install`, puis les bibliothèques JavaScript) ;
4. il applique les migrations Doctrine ;
5. il charge les données de démonstration : 18 villes, 4 comptes, 6 trajets et 5 réservations.

Les conteneurs `web` et `worker` ne démarrent qu'une fois cette installation finie. Pour suivre sa progression :

```bash
docker compose logs -f php      # « [install] prêt » marque la fin
docker compose ps               # php doit être « healthy »
```

Relancer `docker compose up -d` plus tard ne recrée rien : ni le `.env`, ni les données déjà chargées.

| Service | Rôle | Adresse |
|---|---|---|
| `web` | nginx | http://127.0.0.1:8080 |
| `php` | PHP-FPM 8.5, Composer et installation automatique | interne |
| `worker` | Messenger : clôture des trajets terminés toutes les 5 minutes (US-23) et envoi des emails (US-31) | interne |
| `db` | MySQL 8.4 (bases `covoiturage` et `covoiturage_test`) | 127.0.0.1:3307 |
| `mailpit` | boîte mail de test : aucun email ne sort de la machine | http://127.0.0.1:8025 |

## 3. Comptes de démonstration

Ouvrez http://127.0.0.1:8080. Tous les comptes ont le mot de passe **`demo-covoiturage`** :

| Compte | Profil |
|---|---|
| `youssef.alaoui@example.test` | conducteur, 2 trajets dont Agadir → Essaouira → Safi → Casablanca, et passager d'une réservation |
| `salma.bennani@example.test` | conductrice, 2 trajets, et passagère d'une réservation |
| `karim.idrissi@example.test` | conducteur, 2 trajets, et passager d'une réservation |
| `nadia.chraibi@example.test` | passagère seule, sans véhicule, 2 réservations |

Ces adresses sont fictives (le domaine `example.test` est réservé), comme les numéros de téléphone.

Les trajets sont datés à partir du jour du chargement, de 1 à 5 jours plus tard.

**Paiement simulé** : la carte **4242 4242 4242 4242** est acceptée, avec une date d'expiration future et un CVC quelconque à 3 chiffres. Une carte qui se termine par **0002** est refusée.

### Parcours conseillé
1. Sur l'accueil, cherchez **Essaouira → Casablanca** à la date du premier trajet de Youssef, puis ouvrez le trajet. La portion coûte 265,00 DH par place.
2. Connectez-vous comme Salma et réservez cette portion. La réservation reçoit une référence `CV-…`, et une facture PDF est disponible.
3. Ouvrez Mailpit (http://127.0.0.1:8025) : l'email de confirmation contient la facture en pièce jointe.
4. Connectez-vous comme Youssef, puis ouvrez **Mes trajets** pour voir vos passagers, décaler un horaire ou annuler un trajet.
5. Connectez-vous comme Nadia : elle est passagère seulement, et le menu propose « Devenir conducteur ».

### Compte administrateur (back-office)
Aucun compte de démonstration n'est administrateur. Donnez ce rôle à un compte existant :

```bash
docker compose exec php php bin/console app:user:promote youssef.alaoui@example.test
```

Le lien « Back-office » apparaît alors dans le menu, vers http://127.0.0.1:8080/admin. On y trouve les villes, les utilisateurs, les véhicules, les trajets, les réservations, les factures et les avis.

### Facultatif
```bash
# Tracés routiers des cartes (US-29) : environ 30 s, une demande au serveur OSRM public toutes les 2 s
docker compose exec php php bin/console app:trips:route
# Factures des réservations qui n'en auraient pas (US-32)
docker compose exec php php bin/console app:invoices:issue
```

## 4. Lancer les tests

Les tests utilisent la base `covoiturage_test`, créée au premier démarrage de MySQL. Aucun test n'appelle Internet, et le temps y est simulé.

```bash
docker compose exec php php -d memory_limit=512M bin/phpunit
docker compose exec php php vendor/bin/phpstan analyse --memory-limit=512M
docker compose exec php php vendor/bin/php-cs-fixer fix --dry-run --diff
```

> **Limite connue.** Dans le conteneur, la bibliothèque ICU d'Alpine a des données de fuseaux horaires plus anciennes que celles de PHP. Pour décembre 2026, Casablanca n'y a pas le même décalage, et **2 tests fonctionnels échouent dans le conteneur**. Hors conteneur, avec les données à jour de la machine, toute la suite passe. Voir [docs/DECISIONS.md](docs/DECISIONS.md), section « image Docker et données ICU ».

## 5. Arrêter, relancer

```bash
docker compose stop        # arrêter (les données sont gardées)
docker compose up -d       # relancer
docker compose down -v     # tout supprimer, base de données comprise
```

## 6. Dépannage

- **Port déjà utilisé**
  - Créez un fichier `compose.override.yaml`, que Docker Compose lit automatiquement, et changez le port à gauche des `:` :
    ```yaml
    services:
      web:
        ports: !override
          - "127.0.0.1:18080:80"
    ```
  - Si vous changez le port de l'application, mettez aussi `DEFAULT_URI` (dans l'`environment` de `php` et `worker`) à la nouvelle adresse. Sinon, les liens des emails créés hors d'une page web pointeront vers l'ancienne.
- **L'application répond 502 juste après le démarrage** : l'installation n'est pas finie. Attendez « [install] prêt » dans `docker compose logs php`.
- **`composer install` échoue** : la première installation a besoin d'Internet. Vérifiez la connexion, puis relancez `docker compose up -d`. L'installation reprend où elle s'est arrêtée.
- **Fichiers appartenant à `root` (Linux)** : les fichiers créés par le conteneur (`vendor/`, `var/`, `.env`, `.env.local`) appartiennent à `root`. Pour travailler ensuite hors du conteneur :
  ```bash
  sudo chown -R "$(id -u):$(id -g)" vendor var assets/vendor public/bundles .env .env.local
  ```
- **SELinux (Fedora)** : les volumes sont montés avec l'option `:z`. Il n'y a rien à faire.
- **Repartir de zéro** : `docker compose down -v`, puis `docker compose up -d --build`. Pour régénérer aussi le secret, supprimez `.env` et `.env.local` avant.

Pour développer hors du conteneur PHP (PHP 8.5 et Symfony CLI en local), voir le [README](README.md#développement-en-local-sans-le-conteneur-php).
