# Contexte
PFE Challenge EMC, sujet 3 « Plateforme de covoiturage régional ». Rendu : mercredi 2 décembre 2026, 22h00 (Maroc).
Spécifications métier : docs/PLAN.md (user stories US-01 à US-30). Énoncé : docs/enonce/. Diagrammes draw.io : docs/diagrams/.

# Stack
Symfony 7.4, PHP 8.5, MySQL 8.4, Doctrine ORM + migrations. Front : Twig + Turbo/Stimulus (AssetMapper, pas de Node).
Back-office EasyAdmin. Carte Leaflet + tuiles OpenStreetMap.
Dev : PHP 8.5 et Symfony CLI en local (`symfony serve`, `php bin/console …`, `composer …`).
MySQL 8.4 et Mailpit dans Docker (`docker compose up -d db mailpit`) ; MySQL sur 127.0.0.1:3307 (le 3306 est pris par un MySQL local).
Le même compose.yaml lance l'application complète (php-fpm + nginx) pour le niveau 5. Volumes Docker avec :z (Fedora, SELinux).

# Modèle clé
Un trajet = étapes ordonnées (trip_stop, position 0..n) + tronçons (trip_segment) entre étapes consécutives,
avec price_cents, distance_m, capacity, seats_booked. Une réservation de la position i à j couvre les tronçons i..j-1.
Places disponibles = min(capacity - seats_booked) sur ces tronçons. Prix = somme des price_cents × places, figé sur la réservation.

# Règles de code
- Argent : entiers en centimes de dirham (*_cents) ; affichage format_currency('MAD'), locale fr_MA.
- Dates en UTC en base, affichage Africa/Casablanca ; le temps passe par ClockInterface (MockClock en test), jamais new \DateTime() dans le domaine.
- Logique métier dans des services sous src/Domain, pas dans les contrôleurs ni les entités. Enums PHP pour les statuts, symfony/workflow pour les cycles de vie.
- Concurrence : verrou PESSIMISTIC_WRITE sur le Trip dans wrapInTransaction, relecture des tronçons après le verrou,
  CHECK MySQL seats_booked <= capacity, clé d'idempotence unique sur la réservation.
- Un test PHPUnit par règle métier (Foundry, DAMA) ; PHPStan niveau 6 ; PHP-CS-Fixer. Aucun test n'appelle Internet.
- Aucun secret ni donnée personnelle dans le dépôt.

# Git
Petits commits fréquents, conventional commits en français (feat:, fix:, test:, docs:, chore:, refactor:).
Code produit avec l'IA signalé par le trailer Co-Authored-By. Jamais de squash, de rebase, d'amend ni de push --force.

# Façon de travailler
Petites étapes : montre le diff, lance les tests, propose le message de commit, cite l'US concernée.
Si une règle est ambiguë, propose une hypothèse à consigner dans docs/DECISIONS.md. Dis-le quand tu n'es pas sûr.
