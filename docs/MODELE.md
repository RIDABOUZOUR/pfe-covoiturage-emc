# Modèle de données

Schéma MySQL 8.4 géré par les migrations Doctrine ([migrations/](../migrations/)).

Les montants sont en centimes de dirham (`*_cents`), et les dates sont stockées en UTC puis affichées à l'heure de Casablanca. Les diagrammes draw.io complets se trouvent dans [docs/diagrams/](diagrams/), en particulier [04-modele-donnees-er.drawio](diagrams/04-modele-donnees-er.drawio) et [02-classes-domaine.drawio](diagrams/02-classes-domaine.drawio).

## Diagramme

```mermaid
erDiagram
    USER ||--o{ VEHICLE : "possède"
    USER ||--o{ TRIP : "conduit"
    USER ||--o{ BOOKING : "réserve"
    USER ||--o{ REVIEW : "écrit / reçoit"
    USER ||--o{ INVOICE : "destinataire"
    VEHICLE ||--o{ TRIP : "utilisé pour"
    TRIP ||--|{ TRIP_STOP : "étapes (2..n)"
    TRIP ||--|{ TRIP_SEGMENT : "tronçons (1..n)"
    TRIP ||--o{ BOOKING : "réservations"
    CITY ||--o{ TRIP_STOP : "localise"
    TRIP_STOP ||--o{ TRIP_SEGMENT : "début / fin"
    TRIP_STOP ||--o{ BOOKING : "montée / descente"
    BOOKING ||--|{ PAYMENT : "débit, puis remboursement"
    BOOKING ||--o{ REVIEW : "avis (0..2)"
    PAYMENT ||--o| INVOICE : "facture ou avoir"

    USER {
        bigint id PK
        varchar email UK
        varchar password "haché"
        varchar first_name
        varchar last_name
        varchar phone "E.164"
        json roles "ROLE_ADMIN seulement"
        datetime created_at
    }
    VEHICLE {
        bigint id PK
        bigint owner_id FK
        varchar brand
        varchar model
        varchar color
        varchar plate UK
        smallint seats "1 à 8"
        datetime archived_at "nullable"
    }
    CITY {
        int id PK
        varchar name
        varchar slug UK
        varchar region
        decimal latitude
        decimal longitude
    }
    TRIP {
        bigint id PK
        bigint driver_id FK
        bigint vehicle_id FK
        varchar status "published, cancelled, completed"
        smallint total_seats
        datetime departure_at
        int distance_m "nullable"
        int duration_s "nullable"
        tinyint distance_estimated "US-30"
        longtext route_geometry "GeoJSON, nullable"
        datetime cancelled_at "nullable"
        varchar cancellation_reason "nullable"
        datetime created_at
    }
    TRIP_STOP {
        bigint id PK
        bigint trip_id FK
        int city_id FK
        smallint position "0..n"
        datetime arrival_at
        datetime departure_at
        datetime planned_at "horaire annoncé"
    }
    TRIP_SEGMENT {
        bigint id PK
        bigint trip_id FK
        bigint from_stop_id FK
        bigint to_stop_id FK
        smallint position "0..n-1"
        int price_cents
        smallint capacity
        smallint seats_booked "CHECK <= capacity"
        int distance_m "nullable"
        tinyint distance_estimated
    }
    BOOKING {
        bigint id PK
        varchar reference UK "CV-XXXXXXXX"
        bigint trip_id FK
        bigint passenger_id FK
        bigint from_stop_id FK
        bigint to_stop_id FK
        smallint from_position
        smallint to_position
        smallint seats "1 à 4"
        int total_price_cents "figé"
        varchar status "workflow"
        char idempotency_key UK
        datetime created_at
        datetime cancelled_at "nullable"
        int refund_cents "nullable"
    }
    PAYMENT {
        bigint id PK
        bigint booking_id FK
        varchar type "charge, refund"
        int amount_cents "CHECK > 0"
        varchar provider_ref
        char card_last4 "nullable"
        datetime created_at
    }
    INVOICE {
        int id PK
        varchar number UK "FA-2026-000001"
        bigint payment_id FK "unique"
        bigint recipient_id FK
        varchar type "invoice, credit_note"
        int amount_cents
        datetime issued_at
        json snapshot "figé"
    }
    INVOICE_SEQUENCE {
        varchar series PK "FA, AV"
        int year PK
        int last_number
    }
    REVIEW {
        bigint id PK
        bigint booking_id FK
        bigint author_id FK
        bigint target_id FK
        varchar direction "passager vers conducteur, ou l'inverse"
        smallint rating "1 à 5"
        longtext comment "nullable"
        datetime created_at
    }
    GEOCODE_CACHE {
        bigint id PK
        char query_hash UK
        varchar query
        decimal lat "nullable"
        decimal lng "nullable"
        datetime fetched_at
    }
    ROUTE_CACHE {
        bigint id PK
        char key_hash UK
        int distance_m "nullable"
        int duration_s "nullable"
        longtext geometry "nullable"
        datetime fetched_at
    }
```

`messenger_messages`, la file des emails et des tâches du Scheduler, et `doctrine_migration_versions` sont des tables techniques. Elles n'apparaissent pas dans le diagramme.

## Choix

### Un trajet est une suite d'étapes et de tronçons
Un trajet Agadir → Essaouira → Safi → Casablanca a 4 étapes (`trip_stop`, positions 0 à 3) et 3 tronçons (`trip_segment`, positions 0 à 2). Chaque tronçon porte son prix, sa distance, sa capacité et ses places réservées.

Une réservation de l'étape i à l'étape j couvre les tronçons i à j-1. Ce modèle répond directement aux questions du sujet :

- **Places disponibles d'une portion** : le minimum de `capacity - seats_booked` sur ses tronçons. Une place libérée à Essaouira peut donc être revendue pour Essaouira → Casablanca.
- **Prix d'une portion** : la somme des `price_cents` de ses tronçons, multipliée par le nombre de places. Il est **figé** dans `booking.total_price_cents` au moment de la réservation.
- `from_position` et `to_position` sont copiés dans la réservation. On compare ainsi des entiers sans jointure, et l'étape physique reste liée par `from_stop_id` et `to_stop_id`.

### Pas de surréservation, garantie par la base
- La règle est appliquée par le service (verrou `PESSIMISTIC_WRITE` sur le trajet, relecture des tronçons après le verrou) **et** par MySQL avec `CHECK (seats_booked <= capacity)`.
- `booking.idempotency_key` est unique : un formulaire envoyé deux fois retrouve la réservation existante au lieu d'en créer une autre (US-19).
- Un test de concurrence lance 10 processus PHP sur le même trajet ([tests/Concurrency/](../tests/Concurrency/)).

### Statuts en enums, cycles de vie en workflows
`trip.status` et `booking.status` sont des enums PHP stockés en `varchar`. Leurs transitions passent par `symfony/workflow` ([config/packages/workflow.yaml](../config/packages/workflow.yaml)). Les diagrammes d'états sont [05](diagrams/05-etats-trajet.drawio) et [06](diagrams/06-etats-reservation.drawio).

### Un seul compte, statut de conducteur calculé
`roles` ne contient que `ROLE_ADMIN`. Un utilisateur est conducteur dès qu'il possède un véhicule non archivé. Ce statut est calculé à la demande (voter `IS_DRIVER`) et jamais stocké : il ne peut donc pas se désynchroniser quand le dernier véhicule est supprimé (US-03).

### Horaires annoncés
`trip_stop.planned_at` garde l'horaire publié. Après des réservations, le conducteur ne peut décaler un horaire que de 30 minutes au plus par rapport à cet horaire annoncé. Sans cette référence, une série de petits décalages permettrait de dériver sans limite (US-11).

### Paiements et pièces comptables
- `payment` enregistre chaque mouvement : le débit à la réservation, puis éventuellement un remboursement. On n'écrase jamais un statut, ce qui donne un historique lisible.
- `invoice` associe une pièce à chaque paiement : une facture pour un débit, un avoir pour un remboursement. Une seule pièce par paiement (`payment_id` unique).
- Les numéros sont continus et sans trou par série et par année (`FA-2026-000001`), attribués sous verrou dans `invoice_sequence`.
- `snapshot` fige le nom, les lignes et les montants au moment de l'émission. Le PDF est recalculé à la demande, à partir de cet instantané (US-32).

### Caches des API externes
`geocode_cache` (Nominatim) et `route_cache` (OSRM) conservent les réponses par empreinte de la requête. Ils n'ont pas de clé étrangère : ce sont des tables techniques que l'on peut vider à tout moment.

Quand OSRM est indisponible, la distance est estimée et marquée `distance_estimated` sur le trajet et sur ses tronçons (US-30), pour être recalculée plus tard.

### Dates et argent
- Les dates sont en UTC (`datetime_immutable`), et le temps passe toujours par `ClockInterface` (`MockClock` en test).
- Les montants sont des entiers en centimes, jamais des flottants, et sont affichés avec `format_currency('MAD')`.
