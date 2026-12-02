# Journal des décisions

Décisions et hypothèses prises quand l'énoncé ou les user stories (docs/PLAN.md) laissent un point ouvert.
Les plus récentes en bas, sauf la synthèse des « Questions à trancher » ci-dessous.

---

## 2026-12-02 : réponses aux « Questions à trancher » du sujet

Synthèse des réponses aux cinq questions de l'énoncé ([docs/enonce/sujet-3-covoiturage.md](enonce/sujet-3-covoiturage.md)). Le détail et les cas limites sont dans les sections datées citées pour chacune.

### Une place libérée à une étape intermédiaire peut-elle être revendue pour la suite du trajet ?
- **Oui.** Les places sont comptées par tronçon (`trip_segment.seats_booked`), et non par trajet. Un passager Agadir → Essaouira n'occupe que le premier tronçon : la même place se vend pour Essaouira → Casablanca.
- Une portion est réservable si min(capacity − seats_booked) sur ses tronçons ≥ places demandées. Quand un passager annule, ses places sont rendues sur les seuls tronçons de sa portion, sous le même verrou que la réservation.
- **Pourquoi** : c'est tout l'intérêt d'un trajet à étapes. Un comptage par trajet laisserait des sièges vides sur la moitié du parcours.
- Voir « rechercher un trajet (US-13) », section « Places comptées sur la portion », et « annuler sa réservation (US-22) », section « Places rendues, sous le même verrou ».

### Comment se calcule le prix d'une portion de trajet ?
- **Somme des prix des tronçons couverts × nombre de places.** Le conducteur fixe un prix par tronçon à la publication. Un prix suggéré (0,70 DH/km, distance OSRM ou estimée) l'aide, sans s'imposer.
- Le montant est **figé** sur la réservation (`total_price_cents`). Un changement de prix ultérieur ne touche pas les réservations existantes, et après la première réservation les prix ne changent plus.
- **Pourquoi** : la somme est additive, prix(a, c) = prix(a, b) + prix(b, c). Réserver en deux morceaux ne coûte jamais moins cher, et le calcul est transparent pour le passager.
- Voir « fixer le prix de chaque tronçon (US-09) », section « Prix d'une portion = somme de ses tronçons ».

### Que se passe-t-il quand le conducteur modifie un horaire ou supprime une étape après des réservations ?
- **Sans réservation**, tout est modifiable : villes, ordre, prix, véhicule, places.
- **Après la première réservation**, seuls les horaires peuvent bouger, de **30 minutes au plus** par rapport à l'horaire annoncé (`planned_at`). Les villes, et donc les étapes, ne se suppriment plus, et les prix sont figés. Chaque passager dont la portion bouge reçoit un email (US-31).
- Pour un changement plus important, le conducteur **annule le trajet**. Toutes les réservations sont alors remboursées à 100 %, les passagers sont prévenus par email et reçoivent un avoir (US-12, US-32).
- **Pourquoi** : supprimer l'étape de montée ou de descente d'un passager le laisserait sans trajet. Le cadre « léger décalage ou annulation remboursée » protège le passager et reste simple à appliquer.
- Voir « modifier un trajet après des réservations (US-11) » et « annuler un trajet (US-12) ».

### Un passager peut-il réserver plusieurs places en une fois ?
- **Oui, de 1 à 4 places**, sur la même portion, en une réservation et un paiement. C'est **tout ou rien** : s'il manque une place sur un seul tronçon, rien n'est réservé, et le message indique combien il en reste.
- La base le garantit aussi (`CHECK seats BETWEEN 1 AND 4`). Le prix est celui de la portion multiplié par le nombre de places.
- **Pourquoi** : un passager voyage souvent avec un proche. La limite de 4 places évite qu'un seul compte bloque une voiture entière.
- Voir « réserver une portion (US-15, US-16, US-18, US-19) », section « 1 à 4 places, toutes ou aucune ».

### Qui note qui, et quand ?
- **Le passager note le conducteur** (US-24), et **le conducteur note chacun de ses passagers** (US-25). Un passager ne note pas un autre passager.
- Chaque note va de 1 à 5, avec un commentaire facultatif. Il y a un seul avis par réservation et par sens, définitif.
- **Quand** : une fois le trajet clos (réservation « effectuée », au plus 5 minutes après l'arrivée), et pendant **14 jours** après l'arrivée. Une réservation annulée ne se note pas.
- Les notes moyennes, conducteur et passager, sont affichées sur le profil public (US-26).
- **Pourquoi** : seuls ceux qui ont réellement voyagé ensemble peuvent se noter, et le délai garde des avis récents et fiables.
- Voir « noter le conducteur et ses passagers (US-24, US-25) ».

---

## 2026-11-30 : comptes (US-01)

### Téléphone : mobile marocain uniquement, enregistré au format E.164
- **Contexte** : US-01 demande un téléphone sans en préciser le format. Le conducteur s'en sert pour joindre ses passagers (US-10).
- **Décision** : seuls les mobiles marocains (06 et 07) sont acceptés.
  - Saisies acceptées : `0612345678`, `+212612345678`, `00212612345678`, `+212 0612345678`, avec espaces, points ou tirets.
  - Enregistrement en `+2126XXXXXXXX` ou `+2127XXXXXXXX`.
- **Pourquoi** : la plateforme est régionale. Un format unique simplifie l'affichage et un futur lien `tel:`.
- **Conséquence** : un numéro étranger ou un fixe (05) est refusé avec un message clair. À élargir si besoin.

### Email : unique sans tenir compte de la casse
- **Décision** : l'email est enregistré en minuscules, sans espaces autour. `Amina@Example.ma` et `amina@example.ma` sont donc le même compte.
- **Pourquoi** : en pratique, les fournisseurs ignorent la casse. Cela évite deux comptes pour une même personne.
- **Garantie** :
  - le service vérifie l'email avant l'insertion ;
  - l'index unique MySQL tranche si deux inscriptions arrivent en même temps ;
  - l'erreur est alors traduite en message clair.

### Nom : prénom et nom séparés
- **Décision** : US-01 dit « mon nom », mais le compte stocke `first_name` et `last_name`, comme le modèle de données (docs/diagrams/04).
- **Pourquoi** : on affiche le prénom seul dans les échanges, et le nom complet dans la liste des passagers.

### Mot de passe : un seul champ, 8 caractères minimum
- **Décision** : pas de champ de confirmation, conformément à l'US. Longueur de 8 à 4096 caractères, sans règle de complexité.
- **Pourquoi** : le minimum demandé est respecté. La limite haute est celle recommandée par Symfony pour les algorithmes de hachage.

### Authentification : socle posé dès US-01
- **Décision** : US-01 doit connecter l'utilisateur juste après son inscription. Elle installe donc :
  - le fournisseur d'utilisateurs Doctrine ;
  - `form_login` ;
  - une page `/connexion` minimale.
- **Reste pour US-02** : « rester connecté », la déconnexion et la vérification du message d'erreur neutre.

### Fuseau horaire : nom de zone, jamais de décalage codé en dur
- **Constat** : le tzdata 2026.6 donne `Africa/Casablanca` à UTC+0 le 30/11/2026, et non UTC+1 comme on le suppose souvent.
- **Décision** :
  - les dates sont stockées en UTC ;
  - l'affichage passe par le nom de zone `Africa/Casablanca`, jamais par un décalage fixe ;
  - les tests qui vérifient une conversion utilisent un décalage explicite (`+01:00`), indépendant de l'heure légale.

---

## 2026-11-30 : connexion et déconnexion (US-02)

### « Rester connecté » : 30 jours, sur demande
- **Décision** :
  - le cookie `REMEMBERME` n'est posé que si la case est cochée ;
  - il dure 30 jours ;
  - il est signé avec le hash du mot de passe : en changer invalide tous les cookies existants.
- **Pourquoi** : un passager cherche un trajet de temps en temps (chaque semaine ou chaque mois). 30 jours évite de se reconnecter à chaque visite.

### Message d'erreur neutre
- **Décision** : un mauvais mot de passe et un email inconnu affichent le même message, « Email ou mot de passe incorrect. ».
- **Pourquoi** : on ne révèle pas quels emails ont un compte.
- **Comment** : Symfony présente déjà un compte introuvable comme un mauvais mot de passe (`expose_security_errors: none`). Seule la traduction a été rendue plus explicite.
- **Garantie** : un test vérifie que les deux messages sont identiques.

### Email insensible à la casse, à la connexion aussi
- **Décision** : l'email saisi à la connexion est normalisé comme à l'inscription, avec `EmailAddress::normalize()`.
- **Pourquoi** : sans cela, le comportement dépendrait de la collation MySQL, ce qui est implicite et fragile.

### Limitation des tentatives (hors US)
- **Décision** : au plus 5 échecs par minute pour un même email et une même IP (`login_throttling`). Au-delà, la connexion est refusée même avec le bon mot de passe.
- **Pourquoi** : c'est une protection standard contre les attaques par force brute, pour trois lignes de configuration.

### Déconnexion en POST avec CSRF
- **Décision** : la déconnexion est un bouton qui envoie un formulaire POST sur `/deconnexion`, protégé par CSRF. Ce n'est pas un simple lien.
- **Pourquoi** : un lien en GET permettrait à un site tiers de déconnecter l'utilisateur à son insu.

### Retour à la page demandée après la connexion
- **Décision** :
  - après la connexion, l'utilisateur revient à la page protégée qu'il voulait ouvrir. Symfony l'enregistre en session, ce qui servira pour US-04 ;
  - sinon, il arrive sur l'accueil.
- **Ce qu'on ne fait pas** : le paramètre `_target_path` n'est pas repris depuis l'URL.
- **Pourquoi** : il permettrait une redirection vers un site externe (open redirect).

---

## 2026-11-30 : conducteur et passager avec le même compte (US-03)

### Statut de conducteur déduit des véhicules, sans rôle stocké
- **Décision** : est conducteur qui possède au moins un véhicule. Le statut est calculé par le voter `IS_DRIVER`, avec `VehicleRepository::ownerHasAny()`. Aucun `ROLE_DRIVER` n'est écrit dans `roles`.
- **Pourquoi** : il n'y a qu'une seule source de vérité. Un rôle stocké devrait être retiré à la suppression du dernier véhicule (US-07), et pourrait se désynchroniser.
- **Usage** : `is_granted('IS_DRIVER')` dans Twig et dans les contrôleurs. Il servira pour publier un trajet (US-08).
- **Coût** : une requête `SELECT 1 … LIMIT 1` par vérification, ce qui est négligeable.
- **Démo (2 décembre)** : les trois comptes de démonstration ont chacun un véhicule, donc tous apparaissaient conducteurs. Ajout de Nadia Chraibi, passagère sans véhicule avec deux réservations, pour montrer les deux statuts.

### Découpage US-03 / US-07
- **US-03** livre la création d'un véhicule, avec les règles de création d'US-07 : immatriculation unique, de 1 à 8 places passagers.
- **US-07** ajoutera :
  - la liste « Mes véhicules » ;
  - la modification et la suppression ;
  - le contrôle de propriété ;
  - l'interdiction de supprimer un véhicule prévu pour un trajet à venir.

### Immatriculation : format libre mais normalisé
- **Contexte** : une plaque marocaine s'écrit avec une lettre arabe (`12345-أ-6`), souvent translittérée (`12345-A-6`). Il existe aussi des plaques provisoires (`WW-123456`).
- **Décision** :
  - on accepte les chiffres et les lettres latines ou arabes, en groupes séparés par des espaces, des tirets ou `|` ;
  - on enregistre en majuscules, avec les groupes séparés par un seul tiret ;
  - la plaque fait de 4 à 20 caractères et contient au moins un chiffre.
- **Pourquoi** : sans normalisation, `12345 a 6` et `12345-A-6` pourraient être enregistrées deux fois, ce qui contournerait l'unicité.
- **Limite** : `12345-أ-6` et `12345-A-6` restent deux plaques différentes, car on ne translittère pas. Cette limite est acceptée.

### Places passagers garanties aussi par la base
- **Décision** : en plus de la validation du formulaire, un CHECK MySQL `chk_vehicle_seats` impose `seats BETWEEN 1 AND 8`.
- **Pourquoi** : c'est le même principe que le CHECK `seats_booked <= capacity` prévu pour les tronçons. La base refuse une donnée incohérente, même si l'application est contournée (back-office, SQL manuel).

---

## 2026-11-30 : ne pouvoir agir que sur ses propres données (US-04)

### Socle commun livré maintenant, voters ajoutés au fil des stories
- **Contexte** : US-04 protège des trajets, des réservations et un back-office qui n'existent pas encore.
- **Décision** : US-04 livre le socle commun, et chaque story ajoutera le voter de la ressource qu'elle crée. Le socle comprend :
  - l'invitation à se connecter ;
  - la page « Accès refusé » ;
  - le back-office réservé à l'admin ;
  - le voter de propriété des véhicules, qui sert de modèle.
- **Suite** :
  - trajets : modifier et annuler (US-11, US-12) ;
  - réservations : annuler (US-22) ;
  - véhicules : le voter est déjà prêt et sera branché sur les routes d'US-07.
- **Modèle** : pour chaque ressource qui a un propriétaire, on écrit :
  - un voter `XxxVoter` ;
  - `#[IsGranted(XxxVoter::EDIT, 'xxx')]` sur la route ;
  - un test fonctionnel « un autre utilisateur reçoit une 403 ».

### Ressource d'un autre utilisateur : 403, pas 404
- **Décision** : agir sur le véhicule, le trajet ou la réservation d'un autre renvoie une 403, avec la page « Accès refusé » en français.
- **Pourquoi** :
  - c'est le comportement standard de `#[IsGranted]`, donc sans code spécifique dans chaque contrôleur ;
  - le message est plus clair pour l'utilisateur.
- **Limite acceptée** : une 403 confirme qu'un identifiant existe. Les trajets sont publics de toute façon.

### Règles d'accès sur les contrôleurs, barrière centrale pour /admin
- **Décision** : chaque contrôleur déclare ses règles avec `#[IsGranted]`, au plus près du code.
- **Back-office** : `access_control` ne contient que `^/admin → ROLE_ADMIN`. C'est une seconde barrière : elle couvre aussi les routes ajoutées par EasyAdmin (`/admin/_ea_ui_kit…`).

### L'administrateur ne contourne pas la propriété côté site
- **Décision** : les voters de propriété refusent l'admin comme n'importe quel autre utilisateur.
- **Pourquoi** :
  - l'admin supervise et corrige depuis le back-office (US-06), un outil distinct ;
  - les pages des conducteurs et des passagers restent personnelles ;
  - un test le garantit.

### Créer un administrateur : commande `app:user:promote`
- **Décision** : `php bin/console app:user:promote <email>` donne `ROLE_ADMIN` à un compte existant.
- **Pourquoi** :
  - il n'y a pas d'inscription en tant qu'admin ;
  - la commande servira aussi à créer le compte admin des données de démo et du guide d'installation (niveau 5).

### Tests : cache applicatif vidé avant chaque test
- **Constat** : les compteurs de `login_throttling` sont dans un cache fichier, `var/share/test/pools/app` avec Symfony 7.4. Ce cache survit d'une requête à l'autre et d'une exécution à l'autre. Les échecs de connexion d'un test bloquaient donc les connexions des tests suivants.
- **Décision** : une extension PHPUnit (`tests/Support/ResetAppCacheExtension.php`) vide ce cache avant chaque test. La suite est vérifiée dans l'ordre normal, inverse et aléatoire.

---

## 2026-11-30 : gestion des villes (US-05)

### Région : liste fermée des 12 régions du Maroc
- **Décision** : la région est un enum PHP adossé à des chaînes (`App\Domain\Geography\Region`), qui reprend les 12 régions administratives du découpage de 2015. La base stocke la valeur technique (`souss-massa`), l'interface affiche le libellé (« Souss-Massa »).
- **Pourquoi** :
  - pas de faute de frappe, donc pas de « Souss Massa » et « Souss-Massa » comme deux régions distinctes ;
  - le filtre par région du back-office est fiable.

### Nom unique à la casse et aux accents près, porté par le slug
- **Décision** : le slug (`AsciiSlugger`, en minuscules) est unique en base. « Fès », « fes » et « FÈS » sont donc le même nom. Le formulaire affiche « Une ville porte déjà ce nom. ».
- **Pourquoi** : US-05 interdit deux villes de même nom. Deux graphies d'une même ville seraient des doublons pour les passagers qui cherchent un trajet.
- **Modification** : une ville peut corriger la casse ou les accents de son propre nom sans être signalée comme doublon.

### Coordonnées limitées à la zone de la plateforme
- **Décision** : latitude de 20,5 à 36, longitude de -17,5 à -0,9.
- **Pourquoi** : la plateforme est régionale. Ces bornes repèrent l'erreur de saisie la plus courante, des coordonnées inversées : le message le suggère explicitement.
- **Si besoin** : il suffira d'élargir les constantes de `City`.

### Suppression d'une ville utilisée : garantie par la base, testée avec US-08
- **Décision** : la suppression passe par `DeleteCity`, qui traduit une violation de clé étrangère en message clair. La clé `trip_stop.city_id` (`ON DELETE RESTRICT`) et le test de bout en bout arriveront avec US-08, quand les étapes de trajet existeront.
- **Pourquoi** : c'est la base qui garantit la règle, même hors du back-office, et sans risque de course entre la vérification et la suppression.

### Données de démonstration chargées par une commande, sans Foundry
- **Décision** : `php bin/console app:demo:load` crée les 18 villes de démo, avec leur région et les coordonnées de leur centre. Elle ne crée que les villes absentes et peut être relancée. Les trajets et réservations de démo s'y ajouteront.
- **Pourquoi** : Foundry n'est installé qu'en dev et en test. Le niveau 5 doit charger les données dans l'image Docker, potentiellement installée sans les dépendances de dev.

### PHPStan et entités éditées dans EasyAdmin
- **Décision** : `allowNullablePropertyForRequiredField: true` dans `phpstan.dist.neon`.
- **Pourquoi** : EasyAdmin part d'une entité vide, donc les propriétés de `City` sont nullables le temps du formulaire. La validation garantit qu'aucun `null` n'atteint une colonne `NOT NULL`. C'est une option documentée de phpstan-doctrine, préférée à des erreurs ignorées.

---

## 2026-12-01 : superviser la plateforme (US-06)

### Périmètre : comptes et véhicules maintenant, le reste avec chaque story
- **Décision** : US-06 livre la supervision des comptes et des véhicules, les deux seules entités existantes.
- **Suite** : les trajets (US-08), les réservations (US-15) et les avis (US-24) auront leur écran de back-office dans leur propre story. Ces écrans auront la même recherche, les mêmes filtres et la même pagination.

### Données de places en lecture seule dans le back-office
- **Règle**, à appliquer aux écrans des trajets et des réservations : l'admin ne peut jamais modifier :
  - `capacity` et `seats_booked` d'un tronçon ;
  - la portion d'une réservation (`from_position`, `to_position`) et son nombre de places.
- **Pourquoi** : ces valeurs garantissent qu'aucune place n'est vendue deux fois (US-18). Seuls les services de réservation et d'annulation les modifient, sous verrou.

### Comptes : corriger, jamais créer ni supprimer
- **Modifiables** : l'email (normalisé et unique), le prénom, le nom, le téléphone (mobile marocain, enregistré en E.164) et le rôle admin.
- **Jamais modifiables** : le mot de passe et la date d'inscription.
- **Pas de création** : un compte se crée par l'inscription.
- **Pas de suppression** : elle effacerait l'historique des trajets, des réservations et des avis. Les actions correspondantes sont désactivées (403).

### Un administrateur ne peut pas se retirer son propre rôle
- **Décision** : une tentative est refusée avec un message, et les changements du formulaire sont annulés. Un autre admin peut le faire.
- **Pourquoi** : sinon, le dernier admin pourrait s'enfermer hors du back-office.

### Véhicules : corriger, sans créer ni supprimer
- **Pas de création** : les véhicules sont créés par les conducteurs.
- **Pas de suppression pour l'instant** : elle attend la règle d'US-07, « pas de suppression d'un véhicule prévu pour un trajet à venir ».
- **Propriétaire non modifiable** : changer le propriétaire transférerait ses trajets.

### Validation partagée entre le site et le back-office
- **Décision** : l'unicité de l'email et de l'immatriculation est vérifiée sur la valeur normalisée, par les contraintes `UniqueEmail` et `UniquePlate`, sans signaler une entité comme son propre doublon. Les services `CorrectUser` et `CorrectVehicle` normalisent avant l'enregistrement, comme `RegisterUser` et `RegisterVehicle`.

## 2026-12-01 : enregistrer ses véhicules (US-07)

### Garde-fou `VehicleUsage` en attendant les trajets
- **Problème** : la règle « un véhicule prévu pour un trajet à venir ne peut pas être supprimé » dépend des trajets, qui n'arrivent qu'en US-08.
- **Décision** : les services consultent le port `App\Domain\Fleet\VehicleUsage` :
  - `hasUpcomingTrip()` protège la suppression ;
  - `maxSeatsOfferedOnUpcomingTrips()` protège la réduction des places.
- **Aujourd'hui** : `NoTripsYet` répond « aucun trajet ». Les règles sont testées avec un garde-fou simulé (`StubVehicleUsage`).
- **US-08 doit** :
  - fournir l'implémentation qui interroge les trajets dont le départ n'est pas passé, et supprimer `NoTripsYet` ;
  - ajouter les tests des deux règles avec de vrais trajets.

### Véhicule qui n'a que des trajets passés : archivé (à coder en US-08)
- **Décision** : demander sa suppression l'archive au lieu de l'effacer. Il disparaît de « Mes véhicules » et des choix de publication, mais reste lié aux anciens trajets et réservations.
- **Pourquoi** : l'historique des trajets, des réservations et des avis doit rester complet.
- **Aujourd'hui** : sans trajets, la suppression efface le véhicule.

### Pas de réduction des places sous une offre à venir
- **Décision** : un véhicule ne peut pas passer sous le plus grand nombre de places proposées sur l'un de ses trajets à venir. Les autres champs restent modifiables.
- **Pourquoi** : sinon, un trajet publié proposerait plus de places que son véhicule n'en a (règle de publication d'US-08).

### L'administrateur suit les mêmes règles
- **Décision** : le back-office supprime un véhicule via `DeleteVehicle` et le corrige via `CorrectVehicle`, avec les mêmes refus que pour le propriétaire.
- La suppression groupée reste désactivée, car chaque véhicule doit passer la règle.
- **Remplace** la décision d'US-06 « pas de suppression de véhicule pour l'instant ».

### Parcours du conducteur
- **Après création** : on revient à « Mes véhicules », et non plus à l'accueil.
- **Menu** : le lien conducteur du menu devient « Mes véhicules ».
- **Suppression** :
  - en POST, avec un jeton CSRF propre à chaque véhicule et une confirmation ;
  - supprimer son dernier véhicule redonne le statut de simple passager, que le voter `IS_DRIVER` déduit des véhicules ; un message le signale.
- **Formulaire de modification** : il travaille sur une copie (`VehicleData::fromVehicle`). Une saisie invalide ne touche donc jamais l'entité.

## 2026-12-01 : publier un trajet avec étapes (US-08)

### Modèle : étapes, tronçons et copie de l'heure de départ
- **Décision** : un trajet a des étapes `trip_stop` (positions 0..n) et un tronçon `trip_segment` entre deux étapes consécutives, avec ces colonnes :
  - `price_cents` : le prix ;
  - `capacity` : les places offertes, égales aux places proposées ;
  - `seats_booked` : les places réservées, 0 au départ.
- **Copie de l'heure de départ** : `trip.departure_at` reprend l'horaire de la première étape, pour trier et filtrer les trajets à venir sans jointure.
- **Garanties de la base** :
  - une ville une seule fois par trajet (unique `trip_id, city_id`) ;
  - une position unique par trajet ;
  - `0 <= seats_booked <= capacity` ;
  - `price_cents > 0` ;
  - de 1 à 8 places ;
  - une ville utilisée ne peut pas être supprimée (clé étrangère RESTRICT, ce qui ferme le point en attente d'US-05).
- **Niveau 4** : les colonnes distance, durée et tracé restent vides en attendant OSRM (remplies depuis US-28).

### Un horaire par étape
- **Décision** : le conducteur saisit une seule heure par étape : le départ, le passage, puis l'arrivée. `arrival_at` et `departure_at` reçoivent la même valeur.
- **Pourquoi** : le formulaire reste court. Les deux colonnes sont gardées pour permettre plus tard une pause à une étape.
- **Ordre** : les horaires doivent être *strictement* croissants. Deux étapes à la même minute sont refusées.

### Prix par tronçon saisi dès la publication
- **Décision** : chaque étape après le départ porte le prix par place du tronçon qui y mène. Il est saisi en DH avec deux décimales et enregistré en centimes.
- **Pourquoi** : un trajet publié sans prix ne pourrait pas être réservé.
- **US-09** ajoutera le prix d'une portion, c'est-à-dire la somme de ses tronçons.

### Règles de publication
- **Où** : dans la contrainte `ValidTripPlan`, qui sert à deux endroits :
  - le formulaire, pour afficher les erreurs sur la bonne étape ;
  - `PublishTrip`, qui revalide et lève `InvalidTripPlan`, pour que la règle tienne même sans passer par le formulaire.
- **Départ dans le futur** : la comparaison utilise `ClockInterface`. Aucun délai minimum n'est imposé.
- **Nombre d'étapes** : de 2 à 8. Le maximum est une hypothèse, pour garder un trajet lisible et une recherche rapide.
- **Véhicule** : il doit appartenir au conducteur et ne pas être archivé. Sinon, la publication est refusée avec `VehicleNotAvailable`.
- **Fuseau horaire** : les horaires sont saisis à l'heure du Maroc et enregistrés en UTC. Twig affiche toutes les dates à l'heure de `Africa/Casablanca`.

### « Apparaît dans les recherches » avant US-13
- **Décision** : le trajet est publié dès sa création, sans brouillon. `TripRepository::findUpcomingPublished()` liste les trajets publiés dont le départ n'est pas passé, et l'accueil affiche les 10 prochains.
- **US-13** reprendra cette requête et y ajoutera les filtres de recherche.

### Cycle de vie avec symfony/workflow
- **Décision** : une machine à états `trip` avec trois statuts (publié, annulé, terminé), conformément au diagramme 05. Le statut est l'enum `TripStatus`, que le marquage par méthode de Symfony 7.4 gère directement.
- **Transitions** : `cancel` sert à US-12 et `complete` à la clôture automatique.

### Garde-fou des véhicules et archivage (suite d'US-07)
- **Décision** : `TripsUsingVehicle` remplace `NoTripsYet`.
- **Trajet « à venir »** : un trajet publié dont l'arrivée n'est pas encore passée. Un trajet en cours bloque donc aussi la suppression du véhicule et la réduction de ses places.
- **Archivage** : un véhicule qui n'a que des trajets passés ou annulés est archivé (`archived_at`). Il disparaît alors :
  - de « Mes véhicules » ;
  - des choix de publication ;
  - du calcul du statut de conducteur.

  Il n'est plus modifiable depuis le site. Le back-office affiche sa date d'archivage.
- **Limite connue** : un véhicule archivé garde son immatriculation, qui reste unique. Un véhicule revendu ne peut donc pas être réenregistré par un autre conducteur. Ce cas est jugé rare ; à revoir si besoin.

### Back-office des trajets en consultation seule
- **Décision** : l'écran des trajets permet de lister, rechercher par conducteur ou immatriculation, filtrer par statut, départ ou conducteur, et ouvrir une fiche qui montre l'occupation de chaque tronçon.
- **Désactivé** : la création, la modification et la suppression.
- **Pourquoi** : les places ne se modifient jamais à la main (décision d'US-06). La modification d'un trajet suivra les règles d'US-11, et l'annulation celles d'US-12.

### Données de démonstration
- **Décision** : `app:demo:load` ajoute :
  - 3 conducteurs, avec des adresses `@example.test` (domaine réservé), des numéros fictifs et le mot de passe commun `demo-covoiturage`, affiché par la commande ;
  - leur véhicule ;
  - 6 trajets datés à partir du jour du chargement.
- **Création** : tout passe par les services du domaine (inscription, véhicule, publication). La commande est relançable : un conducteur qui a déjà des trajets n'en reçoit pas de nouveaux.
- **Pas un secret** : ce mot de passe ne protège que des comptes fictifs, sur une base locale ou de soutenance.

## 2026-12-01 : fixer le prix de chaque tronçon (US-09)

### Prix d'une portion = somme de ses tronçons
- **Décision** : le prix par place d'une portion, de l'étape i à l'étape j, est la somme des `price_cents` des tronçons i..j-1. Le calcul est fait par `SegmentPricer`, que réutiliseront la recherche, la fiche et la réservation (US-13 à US-15).
- **Conséquence** : prix(a, c) = prix(a, b) + prix(b, c). Réserver en deux morceaux ne coûte donc jamais moins cher qu'en une fois. Un test le vérifie sur toutes les combinaisons a < b < c.
- `Trip::getFullPriceCents()` disparaît : le calcul de prix vit dans le domaine, pas dans l'entité.
- **Niveau 4** : le prix suggéré à partir de la distance (`suggest(distanceM)`) attend le calcul d'itinéraire par OSRM (fait par US-28, `PriceSuggester`).

### Affichage « 1 250,50 DH » au lieu de `format_currency('MAD')`
- **Décision** : les montants s'affichent avec `Dh::format()` et le filtre Twig `|dh`, par exemple « 1 250,50 DH ». Une espace fine insécable sépare les milliers, et une espace insécable précède « DH ».
- **Pourquoi** : PLAN.md demande « 120,00 DH ». En locale `fr_MA`, `format_currency('MAD')` affiche « 1.250,50 MAD », ce qui ne correspond ni au symbole attendu ni à l'usage en français.
- **Écart avec CLAUDE.md** : il prescrit `format_currency('MAD')`. Cette décision prend le pas, et CLAUDE.md reste à mettre à jour.
- Les montants restent en centimes partout ailleurs.

### Plafond de 2 000 DH par tronçon
- **Décision** : un tronçon coûte au plus 2 000 DH par place. Au-delà, la publication est refusée sur l'étape concernée, et la base le garantit aussi (`chk_segment_price BETWEEN 1 AND 200000`).
- **Pourquoi** : aucune place sur un trajet régional n'approche ce montant. Le plafond attrape les fautes de frappe, comme 12 500 au lieu de 125.

### Grille des prix dans le back-office
- **Décision** : la fiche d'un trajet affiche le prix par place de chaque portion, avec la montée en ligne et la descente en colonne.
- **Liste** : la colonne « Prix du trajet complet » est retirée. Le prix complet se lit dans la grille, sur la première ligne et la dernière colonne.

## 2026-12-01 : suivre ses trajets et ses passagers (US-10)

### Frontière entre « à venir » et l'historique
- **Décision** : l'onglet « À venir » contient les trajets publiés dont l'arrivée n'est pas encore passée, y compris un trajet en cours. Tout le reste va dans « Historique » : les trajets arrivés, annulés ou terminés.
- **Pourquoi** : c'est la même définition que le garde-fou des véhicules (US-07). Une seule condition, factorisée dans `TripRepository`, sert aux deux.
- **Tri et pagination** : « À venir » va du plus proche au plus lointain. L'historique va du plus récent au plus ancien, par pages de 10.

### Statut affiché en attendant la clôture automatique
- **Décision** : la fonction Twig `trip_state()` affiche :
  - « Annulé » pour un trajet annulé ;
  - « Effectué » pour un trajet terminé, ou publié avec une arrivée passée ;
  - « En cours » si le départ est passé mais pas l'arrivée ;
  - « À venir » sinon.
- **Pourquoi** : le statut `completed` sera posé par la clôture automatique, qui n'existe pas encore. L'affichage ne dépend pas d'elle.

### Passagers : section vide jusqu'à US-15
- **Décision** : la fiche d'un trajet a déjà sa section Passagers, qui affiche « Aucune réservation pour l'instant ».
- **US-15** y ajoutera, pour chaque passager, son nom, sa portion, son nombre de places et son téléphone, avec leurs tests.
- Les places restantes par tronçon (`capacity - seats_booked`) sont déjà affichées, et testées en simulant des places réservées.

### Accès à l'espace conducteur
- **Liste** : `/mes-trajets` demande seulement d'être connecté, sans véhicule actif, pour qu'un ancien conducteur dont le véhicule est archivé garde son historique. Le lien du menu n'apparaît que pour les conducteurs.
- **Fiche** : `/mes-trajets/{id}` est protégée par `TripVoter::MANAGE`, réservé au conducteur du trajet, sans exception pour l'admin, qui consulte depuis le back-office.
  - Le trajet d'un autre renvoie une 403.
  - Ce voter accueillera les attributs de modification (US-11) et d'annulation (US-12).

### Après publication, retour sur la fiche du trajet
- **Décision** : la publication redirige vers la fiche du trajet, et non plus vers l'accueil. Le conducteur y voit aussitôt ses tronçons, ses places et ses prix.
- **Recherche** : le trajet apparaît toujours dans les recherches dès sa publication (règle d'US-08, testée).

### Grille des prix partagée
- **Décision** : la grille des prix par portion est un partiel, `trip/_price_grid.html.twig`, utilisé à la fois par la fiche conducteur et par le back-office.

## 2026-12-01 : modifier un trajet après des réservations (US-11)

### « Réservé » en attendant US-15
- **Hypothèse** : un trajet est réservé dès qu'un de ses tronçons a `seats_booked > 0` (`Trip::hasBookings()`).
- **Pourquoi** : les réservations n'existent qu'à partir d'US-15. Les tests simulent une place vendue par une requête directe.

### Après réservation, seuls les horaires changent
- **Décision** : dès la première réservation, les villes, leur ordre, les prix, le véhicule et les places sont figés.
- **Pourquoi** : c'est la lecture stricte de l'énoncé, et elle évite des cas limites de capacité, comme des places réduites sous les places vendues.
- **Écran** : ces champs sont désactivés dans le formulaire.
- **Service** : `EditTrip` revérifie sous verrou. Si une réservation arrive entre l'affichage et l'envoi d'une modification qui touche autre chose que les horaires, il refuse avec « Une réservation vient d'arriver : seuls les horaires peuvent encore changer. ».

### Limite de 30 minutes mesurée depuis l'horaire annoncé
- **Décision** : chaque étape a un horaire annoncé, `trip_stop.planned_at`.
  - Tant qu'il n'y a pas de réservation, il suit chaque modification, puisque l'itinéraire est reconstruit.
  - Ensuite, il reste figé, et chaque étape doit rester à 30 minutes au plus de lui, en avance comme en retard.
- **Pourquoi** : comparer au dernier horaire enregistré permettrait de dériver par petits pas, par exemple trois décalages de 25 minutes.
- **Limite connue** : un passager qui a réservé après un premier décalage peut voir l'horaire bouger jusqu'à 30 minutes au-delà de ce qu'il a vu, soit au plus 60 minutes en tout. La référence reste celle de la première réservation.

### Emails aux passagers par événement
- **Décision** : quand les horaires d'un trajet réservé sont décalés, `EditTrip` déclenche `TripRescheduled` après l'enregistrement. L'événement contient le trajet et ses anciens horaires.
- **US-31** y abonne l'envoi d'un email à chaque passager dont la portion a bougé, via Mailer et Messenger.

### Modification possible jusqu'au départ
- **Décision** : un trajet se modifie s'il est publié et que son départ n'est pas passé (`TripVoter::EDIT`, revérifié par `EditTrip`). Un trajet en cours, annulé ou terminé ne se modifie plus.

### Reconstruction de l'itinéraire en deux flush
- **Décision** : sans réservation, la modification supprime les étapes et les tronçons, puis les recrée. Un `flush` sépare les deux opérations, dans la même transaction.
- **Pourquoi** : Doctrine exécute les insertions avant les suppressions, ce qui heurterait les clés uniques (trip_id, position) et (trip_id, city_id), par exemple quand deux villes échangent leur place.

## 2026-12-01 : annuler un trajet (US-12)

### Nombre d'annulations calculé, affiché dès maintenant
- **Décision** : pas de colonne compteur. `TripRepository::countCancelledByDriver()` compte les trajets du conducteur au statut `cancelled`.
- **Pourquoi** : la valeur ne peut pas se désynchroniser.
- **Affichage** : « Mes trajets » montre « Trajets annulés : N », et la page de confirmation annonce le nouveau total. US-26 reprendra ce compteur sur le profil public.

### Seul le conducteur annule
- **Décision** : le back-office des trajets reste en lecture seule.
- **Pourquoi** : l'énoncé parle du conducteur, et une annulation décidée par l'administrateur ne doit pas être comptée au conducteur.

### Confirmation et motif facultatif
- **Décision** : l'annulation passe par une page de confirmation.
  - Elle rappelle les conséquences : réservations remboursées à 100 %, passagers prévenus, trajet retiré des recherches, nouveau total d'annulations.
  - Elle propose un motif facultatif de 300 caractères au plus, enregistré sur le trajet (`cancellation_reason`, avec `cancelled_at`) et destiné à l'email aux passagers.
- **Motif vide** : un motif vide ou fait seulement d'espaces est enregistré comme absent.

### Annulation possible seulement avant le départ
- **Décision** : la règle est la même que pour la modification (US-11) : publié, et départ pas encore passé (`TripVoter::CANCEL`).
- **Service** : `CancelTrip` revérifie la règle sous verrou, puis passe par la transition `cancel` du workflow `trip`.

### Réservations, remboursements et emails
- **Réservations** : US-15 et US-17 ajouteront à `CancelTrip`, **dans la même transaction**, l'annulation de chaque réservation (« annulée par le conducteur ») et son remboursement à 100 %. Un trajet ne peut donc pas être annulé sans ses réservations.
- **Emails** : un abonné à `TripCancelled`, déclenché après l'enregistrement, les envoie (US-31).
- **Places** : `seats_booked` reste tel quel sur un trajet annulé, puisque personne ne peut plus y réserver.

## 2026-12-01 : rechercher un trajet (US-13)

### Le jour exact de la montée, à l'heure de Casablanca
- **Décision** : la date cherchée est celle de la montée du passager, et non celle du départ du trajet.
  - Le jour va de minuit à minuit à Casablanca, converti en UTC pour la requête.
  - En été (UTC+1), une montée à 23:30 heure locale compte donc bien pour ce jour-là. C'est testé.
- **Sans résultat** : la page propose « Prochain trajet disponible : le … », avec un lien vers la même recherche à cette date, pour ne pas laisser le passager devant une page vide.

### « Passé » mesuré à la montée
- **Décision** : un trajet est exclu quand l'heure de la montée du passager est passée.
- **Conséquence** : un trajet déjà parti d'Agadir reste trouvable depuis Safi tant qu'il n'y est pas arrivé.

### Places comptées sur la portion
- **Décision** : la recherche exige que chaque tronçon de la montée à la descente ait au moins le nombre de places demandé, c'est-à-dire min(capacity − seats_booked) ≥ places.
- **Conséquence** : un tronçon complet hors de la portion n'exclut pas le trajet. Cette règle prépare US-20.
- **Places restantes affichées** : ce même minimum.

### Les trajets du conducteur connecté sont exclus
- **Pourquoi** : on ne réserve pas son propre trajet (US-15). Ces résultats ne seraient que du bruit.

### Limites de la recherche
- **Places** : de 1 à 4, le maximum par réservation (US-16).
- **Nombre de résultats** : au plus 50 par jour, sans pagination. Sur une seule liaison et un seul jour, c'est largement suffisant à l'échelle régionale.
- **Index** : `trip_stop (city_id, departure_at)` sert la jointure sur la ville de montée.

### Écrans
- **Adresse** : `GET /recherche?depart=…&arrivee=…&date=AAAA-MM-JJ&places=…`, ouverte aux visiteurs, qu'on peut partager ou garder en favori.
- **Formulaire** : il est en tête de l'accueil et sur la page de résultats. Le menu a un lien « Rechercher ».
- **Note du conducteur** : « Pas encore d'avis » jusqu'aux avis (US-24), qui brancheront la vraie note.
- **Fiche d'un trajet** : le lien depuis un résultat arrivera avec US-14.

## 2026-12-01 : consulter un trajet (US-14)

### Une fiche publique pour chaque trajet
- **Décision** : `/trajets/{id}` est ouverte aux visiteurs et existe pour tous les trajets.
- **Trajet annulé ou parti** : la fiche affiche un bandeau (« Ce trajet a été annulé. » ou « Ce trajet est déjà parti. »), sans choix de portion.
- **Pourquoi** : un lien partagé ou gardé en favori ne mène jamais à une 404 sans explication.

### Portion choisie par l'adresse, Stimulus en complément
- **Décision** : la montée, la descente et les places passent par l'adresse (`?montee=i&descente=j&places=n`). Le serveur calcule le prix, le total et les places restantes avec `PortionQuoter`.
  - Sans paramètre, la portion est le trajet complet, depuis la première étape où l'on peut encore monter.
  - Une portion inversée affiche « Choisissez une descente après la montée. ».
- **Navigateur** : le contrôleur Stimulus `portion-select` masque les descentes situées avant la montée. Sans JavaScript, le serveur garantit la même règle.
- **Recherche** : un résultat ouvre la fiche avec sa portion et son nombre de places. US-15 ajoutera le bouton « Réserver ».

### Montées proposables
- **Décision** : on peut monter à toute étape sauf la dernière, si son horaire n'est pas passé et que le trajet est publié (`PortionQuoter::boardingOptions`).
- **Conséquence** : c'est la même idée que la recherche (« passé » se mesure à la montée). Un trajet en cours reste réservable depuis ses étapes suivantes.

### Vie privée du conducteur
- **Décision** : les pages publiques affichent le prénom et l'initiale du nom (`User::getPublicName`, par exemple « Youssef A. »), jamais l'email ni le téléphone.
- **Véhicule** : il est décrit par sa marque, son modèle et sa couleur. La plaque reste cachée jusqu'à la réservation (US-15). Un test vérifie que ni la plaque, ni l'email, ni le téléphone, ni le nom complet ne figurent dans le HTML.
- **Recherche** : elle affiche aussi désormais le nom public.

### PortionQuoter partagé
- **Décision** : le calcul du prix et des places restantes d'une portion est sorti de `SearchTrips` pour aller dans `PortionQuoter`. Il sert à la recherche, à la fiche, puis servira à la réservation (US-15), où le prix sera figé.

## 2026-12-01 : image Docker et données ICU

### Locales ICU complètes dans l'image PHP
- **Constat** : sur Alpine, `icu-libs` ne contient que les données de l'anglais. Dans le conteneur, `format_datetime(locale: 'fr')` affichait donc « Wednesday 2 December », et 4 tests fonctionnels échouaient.
- **Décision** : le Dockerfile installe aussi `icu-data-full`.

### Limite connue : fuseaux d'ICU plus anciens que ceux de PHP dans l'image
- **Constat** : dans l'image, ICU 78.1 embarque les fuseaux 2025b, alors que PHP utilise ceux du système (2026.6). Pour décembre 2026, ICU place Casablanca à UTC+1 et PHP à UTC+0.
  - Les dates écrites en toutes lettres (`format_datetime`, qui passe par ICU) sont donc décalées d'une heure par rapport aux horaires seuls (`|date`, qui passe par PHP).
  - 2 tests fonctionnels échouent dans le conteneur. En local, ICU et PHP ont les mêmes données (2026), et tout passe.
- **Pistes, à décider** :
  - (a) faire toutes les conversions de fuseau en PHP, et ne demander à ICU que les noms de jours et de mois, sur une date déjà convertie : une seule source de vérité ;
  - (b) fournir à ICU des données de fuseaux à jour dans l'image (`ICU_TIMEZONE_FILES_DIR`).
- **En attendant** : la limite est signalée dans le README.

## 2026-12-01 : réserver une portion (US-15, US-16, US-18, US-19)

### Confirmée sans paiement, en attendant US-17
- **Hypothèse provisoire, caduque depuis US-17** : une réservation était confirmée dès son enregistrement, sans paiement. Voir « payer la réservation (US-17) ».
- **US-17** ajoutera le paiement simulé dans la même transaction que la réservation, comme le prévoit `docs/diagrams/07-sequence-reservation.drawio`. Un paiement refusé annulera alors la transaction : aucune réservation, aucune place consommée.

### Parcours : fiche, récapitulatif, confirmation
- **Décision** : la fiche publique propose « Réserver » pour une portion valide qui a assez de places, sauf sur son propre trajet. Le bouton mène au récapitulatif `/trajets/{id}/reserver?montee&descente&places`, réservé aux utilisateurs connectés.
  - Un visiteur passe par la connexion, puis revient sur le récapitulatif.
  - Le récapitulatif annonce d'avance un refus (son trajet, trajet annulé ou parti, montée passée, places insuffisantes) et ne propose alors pas de confirmer.
- **Après confirmation** : redirection vers `/reservations/{référence}`, que seul le passager peut ouvrir (403 sinon).

### Référence
- **Décision** : `CV-` suivi de 8 caractères tirés au hasard dans un alphabet sans 0/O ni 1/I (`BookingReference`), par exemple `CV-7K3M9P2Q`.
- **Pourquoi** : elle se lit et se dicte au téléphone sans ambiguïté. Avec 32^8 combinaisons, une collision est improbable, et l'index unique de la base reste la garantie.

### Une clé d'idempotence par affichage du récapitulatif (US-19)
- **Décision** : le récapitulatif génère une clé UUID v4, envoyée avec le formulaire. `BookTrip` cherche cette clé après avoir posé le verrou :
  - si elle appartient au même passager et au même trajet, il renvoie la réservation existante, sans compter les places une seconde fois ;
  - si elle appartient à quelqu'un d'autre, il refuse.
- **Conséquence** : afficher à nouveau le récapitulatif, c'est vouloir une nouvelle réservation. Un passager peut donc réserver plusieurs fois le même trajet, par exemple pour d'autres proches.
- **Double clic** : Turbo désactive le bouton pendant l'envoi, mais c'est la clé, côté serveur, qui garantit l'unicité.

### Ne jamais vendre deux fois la même place (US-18)
- **Décision** : `BookTrip` pose un verrou `PESSIMISTIC_WRITE` sur le trajet, puis relit les étapes et les tronçons avant de compter les places libres. Le CHECK `seats_booked BETWEEN 0 AND capacity` reste le dernier filet.
- **Test** : `BookingConcurrencyTest` lance 10 vrais processus PHP qui réservent en même temps les 3 dernières places. Exactement 3 réservations sont confirmées et 7 refusées. Les données sont réellement écrites (`#[SkipDatabaseRollback]`) puis les tables sont vidées.
- **Contre-épreuve** : sans le verrou, les 10 réservations passent. Chaque processus écrit `seats_booked = 1` à partir d'une lecture périmée, ce qui ne viole même pas le CHECK. Le verrou n'est donc pas une précaution de principe.

### Refus métier sans fermer l'EntityManager
- **Décision** : `BookTrip` gère sa transaction lui-même au lieu de `wrapInTransaction`. Un refus métier (`BookingRefused`) survient avant toute écriture : la transaction est annulée, mais l'EntityManager reste ouvert pour réafficher le récapitulatif avec le message (422). Toute autre erreur ferme l'EntityManager, comme le ferait `wrapInTransaction`.

### 1 à 4 places, toutes ou aucune (US-16)
- **Décision** : le service refuse 0 ou plus de 4 places, et la base le vérifie aussi (`chk_booking_seats`). S'il manque une seule place sur un seul tronçon, rien n'est réservé et le message donne le nombre de places restantes (« Il ne reste que 2 places sur cette portion. »).

### Ce qui devient visible après la réservation
- **Passager** : sur sa réservation, il voit la plaque du véhicule et le téléphone du conducteur, cachés jusque-là (US-14).
- **Conducteur** : la section Passagers de sa fiche liste le nom complet, la portion, les places, le téléphone et la référence des réservations confirmées.
- **Back-office** : liste et détail des réservations, en lecture seule. Création, modification et suppression renvoient 403.

### Annulation du trajet par le conducteur
- **Décision** : `CancelTrip` fait passer chaque réservation confirmée à « annulée par le conducteur » (workflow `booking`), avec un remboursement de 100 %, dans la même transaction que le trajet. Les réservations déjà annulées ne changent pas.
- **Emails** : `BookingConfirmed`, `TripRescheduled` et `TripCancelled` sont déclenchés ; US-31 y abonne les emails aux passagers.

## 2026-12-01 : payer la réservation (US-17)

### Paiement simulé, cartes de test
- **Décision** : `FakePaymentGateway` est la seule banque. Elle refuse une carte qui se termine par 0002 et accepte toutes les autres. Les remboursements sont toujours acceptés. Rien ne sort de l'application.
- **Cartes affichées sur le récapitulatif** : 4242 4242 4242 4242 (acceptée) et « une carte se terminant par 0002 » (refusée), par exemple 4000 0000 0000 0002.
- **Contrôles avant la banque** (`CardDetails`) : numéro de 13 à 19 chiffres vérifié par l'algorithme de Luhn, expiration MM/AA valable jusqu'à la fin de son mois (heure du Maroc), CVC à 3 chiffres. Une carte invalide est refusée sans appel à la banque, avec un message précis.

### Aucune donnée de carte conservée
- **Décision** : seuls les 4 derniers chiffres sont enregistrés avec le paiement, ainsi que la référence de transaction `SIM-…`.
  - Le numéro et le CVC ne sont ni enregistrés, ni journalisés (`#[\SensitiveParameter]`, `__debugInfo` masqué), ni réaffichés : après une erreur, les champs de carte sont vides.
  - Des tests vérifient que le numéro complet n'apparaît ni dans la page ni dans la table `payment`.

### Le débit avant les écritures, avec compensation
- **Écart d'ordre avec `docs/diagrams/07-sequence-reservation.drawio`** : `BookTrip` débite sous le verrou, *après* le contrôle des places et *avant* toute écriture (places, réservation, paiement). Le diagramme débite après l'insertion.
- **Pourquoi** : un refus survient alors qu'aucune écriture n'a eu lieu. La transaction est annulée et l'EntityManager reste propre pour réafficher le récapitulatif. Le résultat pour le passager est celui du diagramme : ni réservation, ni place consommée. Les places sont protégées par le verrou pendant le débit.
- **Compensation** : si l'écriture échoue après un débit accepté, la banque rembourse aussitôt et une erreur est journalisée. Un test le vérifie avec une banque espion.
- **Double envoi** : la clé d'idempotence est cherchée avant le débit. Une demande répétée retrouve la réservation déjà payée, sans second débit.

### Un refus n'est pas enregistré
- **Décision** : un paiement refusé ne laisse aucune ligne en base. Un avertissement est journalisé avec le trajet, le passager et le montant, sans donnée de carte.
- **Conséquence** : la table `payment` ne contient que des paiements acceptés. La colonne `status` du diagramme 04 n'est donc pas créée : elle n'aurait qu'une seule valeur possible.
- **Réessayer** : après un refus ou une carte invalide, le récapitulatif garde la portion et le formulaire. La même clé d'idempotence peut resservir, puisqu'aucune réservation ne l'utilise.

### Remboursements par la banque
- **Décision** : quand le conducteur annule un trajet, chaque réservation confirmée est remboursée par `PaymentGateway::refund()`. Un paiement de type remboursement est enregistré, du montant total, sur la carte du débit, dans la transaction de l'annulation. US-22 réutilisera le même mécanisme avec le montant de `RefundPolicy`.

### Réservations antérieures au paiement
- **Décision** : la migration donne un débit `SIM-ANTERIEUR` à chaque réservation déjà en base, et un remboursement si elle a déjà été remboursée. Les 4 derniers chiffres, inconnus, restent vides. Ainsi, toute réservation a son débit.

## 2026-12-01 : suivre ses réservations (US-21)

### « À venir » se mesure à la descente du passager
- **Décision** : une réservation est « à venir » si elle est confirmée, sur un trajet publié, et que l'heure d'arrivée à **son** étape de descente n'est pas passée. Pendant le trajet, une fois monté, le passager la retrouve donc encore dans « À venir », avec le téléphone du conducteur.
- **Historique** : tout le reste, exactement le complément, si bien qu'une réservation n'apparaît que dans un onglet. Il est trié de la montée la plus récente à la plus ancienne, 10 par page.

### Une réservation annulée va dans l'historique
- **Décision** : même annulée avant la date du trajet, elle quitte « À venir », comme un trajet annulé dans « Mes trajets ». Sa ligne affiche le remboursement (« Remboursé 265,00 DH »).

### États formulés pour le passager
- **Décision** : la fonction Twig `booking_state` affiche « Confirmée », « Annulée par vous », « Annulée par le conducteur » ou « Effectuée ». Le back-office et le conducteur gardent les libellés neutres de `BookingStatus` (« Annulée par le passager »).
- **« Effectuée » calculée** : une réservation confirmée dont la descente est passée s'affiche « Effectuée », sans attendre la clôture automatique d'US-23. C'est le même choix que « Effectué » pour les trajets. La liste et la page d'une réservation utilisent la même fonction, donc le même état.

### La liste ne montre que la portion
- **Écart avec le plan** : une ligne de « Mes réservations » montre la portion du passager (montée → descente), pas l'itinéraire complet en petit. Ce dernier demanderait de charger toutes les étapes de chaque trajet. La page de la réservation garde le détail.

## 2026-12-01 : annuler sa réservation (US-22)

### Refus à la montée du passager, pas au départ du trajet
- **Décision** : l'annulation n'est refusée qu'une fois passée l'heure de **ma** montée. Un trajet déjà parti d'une étape précédente reste annulable pour un passager qui monte plus loin, avec le taux de son délai. C'est la même règle que pour réserver (US-15).
- **Pourquoi** : la story mesure le délai jusqu'à « mon » étape de montée. La ligne « trajet déjà parti » est lue du point de vue du passager.

### Barème : seuils inclusifs, arrondi à l'inférieur
- **Seuils** : 24 h tout juste donne 100 %, 2 h tout juste donne 50 %. Une seconde de moins fait passer à la tranche suivante.
- **Arrondi** : 50 % d'un montant impair en centimes est arrondi au centime inférieur (`intdiv`). Par exemple, 265,01 DH donne 132,50 DH.

### Le montant confirmé est celui affiché
- **Décision** : la page d'annulation envoie le montant qu'elle affiche. `CancelBooking` le recalcule sous le verrou. S'il a changé, parce qu'un seuil a été franchi pendant que la page était ouverte, rien n'est annulé et la page se réaffiche avec le nouveau montant. Le passager ne se voit donc jamais rembourser moins que ce qu'il a confirmé.

### Pas de ligne de paiement pour un remboursement nul
- **Décision** : à moins de 2 h, la réservation est annulée avec `refund_cents = 0`, sans appel à la banque ni ligne `payment`. Le CHECK `chk_payment_amount` impose un montant positif. La réservation affiche « Remboursé 0,00 DH ».

### Places rendues, sous le même verrou
- **Décision** : l'annulation prend le verrou du trajet, comme `BookTrip`. Les places sont rendues sur les seuls tronçons de la portion (`TripSegment::release`), donc aussitôt réservables par un autre passager (US-20). Une annulation par le conducteur, elle, ne rend pas les places : le trajet n'est plus réservable.

### Email de confirmation
- **Décision** : US-22 déclenche `BookingCancelledByPassenger` après l'enregistrement. L'email de confirmation est envoyé par US-31, avec ceux de `BookingConfirmed`, `TripRescheduled` et `TripCancelled`.

## 2026-12-01 : clore automatiquement les trajets terminés (US-23)

### Symfony Scheduler toutes les 5 minutes, et une commande pour relancer
- **Décision** : `MainSchedule` envoie `CompleteFinishedTrips` toutes les 5 minutes. Le service `worker` de Docker Compose le consomme (`messenger:consume scheduler_default`). La commande `app:trips:complete` fait la même chose à la main. Les deux appellent `CompleteTrips`.
- **Redémarrage** : l'état du planning est gardé en cache, et seule la dernière exécution manquée est rejouée (`processOnlyLastMissedRun`).
- **Pas de `symfony/lock`** : deux workers lancés par erreur ne clôturent pas deux fois. Chaque trajet est clos dans sa propre transaction, sous verrou `PESSIMISTIC_WRITE`, après relecture, et seulement s'il est encore publié.

### « Terminé » : la dernière arrivée est passée ou atteinte
- **Décision** : un trajet est clos quand toutes ses étapes ont une arrivée `<= maintenant`, comme l'affichage « Effectué ». Les trajets annulés ne sont jamais clos. Une relance ne reprend que des trajets publiés, donc ne change rien à un trajet déjà clos.

### Pas de clôture partielle des réservations
- **Décision** : les réservations confirmées passent à « effectuée » avec leur trajet, pas à leur propre descente. Une réservation dont la descente est passée reste confirmée en base jusqu'à la clôture du trajet entier. Les réservations annulées gardent leur statut.
- **Affichage** : `trip_state` et `booking_state` gardent leur calcul (« Effectué(e) » dès l'arrivée passée). Ils couvrent les 5 minutes entre deux passages et un worker arrêté.

### Événement pour la suite
- **Décision** : `TripCompleted` est déclenché après chaque clôture, une seule fois par trajet. Les avis (US-24) et les emails pourront s'y abonner.

## 2026-12-01 : noter le conducteur et ses passagers (US-24, US-25)

### Un modèle, deux sens
- **Décision** : une seule table `review`, d'après le diagramme 04, avec un sens : `passenger_to_driver` (US-24) ou `driver_to_passenger` (US-25). L'auteur et la cible se déduisent de la réservation et du sens. Personne ne peut donc noter un autre passager, ni le passager d'un autre trajet.
- **Unicité** : la clé unique `(booking_id, direction)` garantit un avis par réservation et par sens, donc 0 à 2. `SubmitReview` vérifie avant d'écrire et transforme une violation de la clé, en cas de double envoi simultané, en « Vous avez déjà laissé un avis. ». La base vérifie aussi la note de 1 à 5 et que l'auteur n'est pas la cible.

### Quand noter
- **Réservation effectuée** : il faut le statut `completed`, posé par la clôture d'US-23, donc au plus 5 minutes après l'arrivée. Une réservation confirmée dont l'arrivée est passée mais pas encore close ne se note pas encore. Une réservation annulée ne se note jamais.
- **14 jours** : mesurés à l'arrivée du trajet (sa dernière étape), bornes incluses. 14 × 24 h tout juste est encore accepté.

### Avis définitif, commentaire facultatif
- **Décision** : la note suffit. Le commentaire fait au plus 1000 caractères, il est échappé à l'affichage et un commentaire vide est enregistré comme null. Un avis ne se modifie pas et ne se supprime pas, même dans le back-office, qui ne fait que le consulter.

### Note moyenne affichée
- **Décision** : sur la recherche et la fiche d'un trajet, « ★ 4,5 (12 avis) » ne compte que les avis laissés par les passagers sur le conducteur, arrondis à une décimale. Pour la recherche, les moyennes de tous les conducteurs de la page sont chargées en une requête. La note comme passager attend le profil public (US-26).

### Passagers d'un trajet clos (correction)
- **Bug corrigé** : depuis la clôture d'US-23, la section Passagers de la fiche conducteur ne montrait que les réservations confirmées, si bien que les passagers d'un trajet clos disparaissaient. Elle liste maintenant les réservations confirmées et effectuées (`findPassengersForTrip`). L'annulation du trajet garde `findConfirmedForTrip`.

## 2026-12-01 : consulter un profil (US-26)

### Adresse et données exposées
- **Décision** : le profil est à `/membres/{id}`, ouvert aux visiteurs. Les identifiants se suivent, donc on peut parcourir les profils, mais un profil n'expose que des données publiques : le nom public (prénom et initiale), le mois d'inscription, le badge « Conducteur », les notes, les nombres de trajets et les avis reçus.
- **Jamais exposés** : l'email, le téléphone et le nom de famille complet, y compris pour soi-même ou pour un administrateur. La page reçoit un objet de lecture `PublicProfile` qui ne contient pas l'entité User. Un test vérifie que ni l'email, ni le téléphone, ni le nom de famille n'apparaissent dans la page.

### Chiffres affichés
- **Notes** : calculées séparément comme conducteur (avis passager → conducteur) et comme passager (avis conducteur → passager). Seuls les avis reçus comptent, pas ceux laissés.
- **Trajets effectués** : deux chiffres, comme conducteur et comme passager, avec la même définition qu'« Effectué(e) » à l'affichage. Cela comprend les trajets clos par US-23, ou publiés dont l'arrivée est passée. Comme passager, chaque réservation effectuée compte pour un trajet. Les réservations et les trajets annulés ne comptent pas.
- **Trajets annulés** : seulement ceux annulés en tant que conducteur (US-12), comme le dit la story. Les annulations du passager (US-22) n'y figurent pas.
- **Badge « Conducteur »** : le membre a un véhicule actif, ou a déjà conduit ou annulé un trajet.

### Avis reçus
- **Décision** : du plus récent au plus ancien, 10 par page. Chaque avis montre les étoiles, le commentaire, l'auteur (son nom public, avec un lien vers son profil), le rôle du membre noté, la portion et la date.

### Liens vers les profils
- **Décision** : le nom du conducteur mène à son profil sur la recherche, la fiche d'un trajet, le récapitulatif, la page d'une réservation et « Mes réservations ». Le nom d'un passager mène au sien depuis la fiche conducteur. La pastille du menu, avec le prénom, mène à son propre profil public.

## 2026-12-01 : localiser une ville automatiquement (US-27)

### Déclenchement
- **Décision** : un bouton « Localiser » sous le champ Nom du formulaire Ville du back-office. La demande part au clic seulement, jamais pendant la frappe : les conditions d'utilisation de Nominatim interdisent les suggestions à la frappe. Le bouton remplit latitude et longitude, que l'administrateur vérifie avant d'enregistrer.
- **Saisie manuelle toujours possible** : latitude et longitude restent des champs modifiables. Si la ville est introuvable ou si le service ne répond pas, un message le dit et invite à saisir la position à la main. Les bornes du Maroc restent vérifiées à l'enregistrement (US-05).
- **Sécurité** : la route `/admin/villes/localiser` est réservée aux administrateurs et demande un jeton CSRF en en-tête, pour qu'une page tierce ne puisse pas consommer le quota au nom d'un administrateur.

### Respect des conditions de Nominatim
- **Identification** : l'en-tête `User-Agent` vient de la variable `NOMINATIM_USER_AGENT`, par défaut « CovoiturageRegional/1.0 (projet PFE) ». Aucune adresse email ni donnée personnelle n'est dans le dépôt ; un déploiement réel y mettra son propre contact dans `.env.local`.
- **Une demande par seconde au plus** : limiteur `nominatim`, dont l'état est dans le cache de l'application, donc partagé entre les processus PHP. Une demande en trop **attend** son tour plutôt que d'être refusée. La fenêtre fait 2 secondes pour une demande (voir « Fenêtre des limiteurs » ci-dessous) : l'attente dure deux secondes au plus.
- **Recherche limitée au Maroc** : `countrycodes=ma`, un seul résultat, en français. Un point hors des bornes de `City` est traité comme introuvable.

### Cache
- **Décision** : chaque réponse est conservée sans limite de durée dans la table `geocode_cache`, sous l'empreinte SHA-256 du nom normalisé (espaces, minuscules, « , maroc »). « Tiznit » et «  tiznit  » ne font donc qu'une demande.
- **Introuvable conservé** : une ville introuvable est aussi conservée (latitude et longitude vides) et n'est pas redemandée.
- **Pannes non conservées** : un délai dépassé, une erreur 5xx ou une réponse illisible ne sont pas conservés, pour qu'un nouveau clic réessaie.
- **Hypothèse** : pas d'expiration. Les villes ne bougent pas ; un administrateur qui veut une autre position la saisit à la main.

## 2026-12-01 : prix suggéré selon la distance routière (US-28)

### Formule
- **Décision** : prix suggéré = distance en km × 0,70 DH, arrondi aux 5 DH supérieurs, calculé en entiers : `ceil(distance_m × 70 / 500 000) × 500` centimes. 173 km donnent 125 DH ; 100 km donnent exactement 70 DH, sans arrondi en plus. Le minimum est de 5 DH.
- **Pas de flottant sur l'argent** : la distance est en mètres et le prix en centimes, comme le reste du projet.

### Déclenchement et saisie
- **Décision** : un bouton « Suggérer les prix » dans le formulaire de publication et de modification. La demande part au clic seulement, pour tout le trajet, jamais pendant le choix des villes.
- **Un prix saisi n'est jamais écrasé** : la suggestion remplit les prix vides. Pour les autres, elle s'affiche dessous (« Suggéré : 125,00 DH (173 km, 2 h 05) »). Le conducteur reste libre du prix, qui n'est jamais imposé à la publication.
- **Trajet réservé** : pas de bouton, puisque les prix y sont figés (US-11).
- **Pas de règle en JavaScript** : le serveur renvoie la valeur du champ déjà formatée, avec le même convertisseur que le champ prix (`MoneyToLocalizedStringTransformer`). Le contrôleur Stimulus ne fait que l'insérer.
- **Accès** : la route `/trajets/prix-suggeres` est réservée aux conducteurs et demande un jeton CSRF en en-tête, pour qu'une autre page ne puisse pas consommer le quota OSRM.

### Usage mesuré d'OSRM
- **Cache par tronçon** : une demande par paire de villes consécutives, conservée sans limite de durée dans `route_cache` (diagramme 04). Agadir → Essaouira sert à tous les trajets qui y passent. Le sens compte : Essaouira → Agadir est un autre tronçon.
- **Clé** : l'empreinte SHA-256 des coordonnées des deux villes, à 6 décimales. Si l'administrateur déplace une ville, la clé change, et l'ancien itinéraire n'est plus utilisé.
- **« Pas d'itinéraire » conservé**, pannes non conservées, comme pour Nominatim (US-27).
- **Une demande par seconde au plus** : limiteur `osrm`, partagé entre les processus, avec attente, dans une fenêtre de 2 secondes (ci-dessous). Un trajet de 8 étapes jamais vu fait donc attendre jusqu'à 14 secondes ; les suivants passent par le cache.
- **Identification** : le client OSRM réutilise `NOMINATIM_USER_AGENT`. Une seule variable identifie l'application auprès des services OpenStreetMap.
- **Écriture du cache en SQL direct** (`INSERT … ON DUPLICATE KEY UPDATE`) plutôt que par l'EntityManager : un `flush()` enregistrerait aussi le trajet en cours de publication, et une violation de clé unique fermerait l'EntityManager.

### Distance et durée enregistrées
- **Décision** : à la publication (US-08) et à la modification des étapes (US-11), la distance de chaque tronçon, les sommes sur le trajet (`distance_m`, `duration_s`) et les tracés mis bout à bout (`route_geometry`, GeoJSON pour US-29) sont enregistrés.
- **Hors du verrou** : l'itinéraire est calculé avant la transaction. Aucune demande HTTP n'a lieu sous le verrou PESSIMISTIC_WRITE d'EditTrip, qui bloquerait les réservations.
- **Jamais bloquant** : si un seul tronçon manque (panne, pas d'itinéraire, ville sans position), rien n'est enregistré et le trajet est publié normalement, sans distance. *Remplacé par US-30* : un tronçon en panne ou sans itinéraire est estimé à vol d'oiseau × 1,3 ; seule une ville sans position laisse le trajet sans distance.
- **Modification** : un itinéraire reconstruit est recalculé. S'il ne peut pas l'être, l'ancienne distance est effacée plutôt que de rester fausse (depuis US-30, elle est remplacée par une estimation). Un simple décalage d'horaire ne recalcule rien.
- **Affichage** : « 461 km par la route, environ 5 h 10 de conduite » sur la fiche du trajet, la distance dans l'espace conducteur, et la distance de chaque tronçon. Rien quand elle est inconnue.
- **Hypothèse** : les trajets de démonstration ne sont pas recalculés, pour ne pas envoyer une rafale de demandes au serveur public. Ils restent sans distance tant que `app:trips:route` (US-29) n'a pas été lancée.

### Fenêtre des limiteurs : 2 secondes (correction, US-27 et US-28)
- **Bug constaté** pendant la vérification manuelle d'US-28 : deux demandes à OSRM sont parties à 0,44 s d'écart, malgré la limite d'une par seconde.
- **Cause** : l'état du limiteur est dans le cache fichiers, qui enregistre l'expiration à la seconde près (`time() + durée`). Une fenêtre d'une seconde ouverte à 57,8 s expirait dès 58,0 s. Un script l'a reproduit (écart minimal observé : 0,25 s). Le limiteur Nominatim d'US-27 avait le même défaut.
- **Correction** : une demande par fenêtre de **2 secondes**, pour `nominatim` comme pour `osrm`. L'expiration tombe alors au moins une seconde après la demande, quel que soit l'instant : l'écart entre deux demandes est toujours d'au moins une seconde (vérifié par le même script : 2,16 s au minimum).
- **Prix** : en rafale, une demande toutes les 2 secondes au lieu d'une par seconde. C'est plus strict que les conditions des services, donc conforme, et le cache rend les rafales rares.
- **Écarté** : un stockage précis à la milliseconde (Redis), qui ajouterait un service à faire tourner pour ce seul besoin.

## 2026-12-01 : voir le trajet sur une carte (US-29)

### Carte et fond de carte
- **Décision** : Leaflet 1.9.4, installé par AssetMapper (`importmap:require`), et tuiles OpenStreetMap (`app.map_tile_url`). La mention « © OpenStreetMap contributors », avec un lien vers la page de copyright, est affichée par le contrôle d'attribution de Leaflet. Elle reste aussi dans un `<noscript>`.
- **Chargement à la demande** : le contrôleur `trip-map` est « lazy ». Leaflet et sa feuille de style ne se chargent que sur les pages qui ont une carte.
- **Pages** : la fiche du trajet (passagers) et l'espace conducteur.
- **Pas d'entité dans le gabarit** : `TripMapReader` prépare un `TripMapView`, qui contient les étapes placées, leur rôle et le tracé décodé.

### Affichage
- **Repères dessinés** (`circleMarker`) : départ et arrivée pleins, étapes en anneau, comme la frise du site. Pas d'images, donc pas de chemin d'icône à résoudre sans outil de bundle.
- **Cadrage** : `fitBounds` sur le tracé et les repères, avec une marge et un pas de zoom d'un quart (`zoomSnap`), pour que le trajet remplisse la carte.
- **Molette coupée** : faire défiler la page ne zoome pas la carte. Les boutons + et − restent.
- **Accessibilité** : la carte est une région nommée (« Carte du trajet Agadir → … »). L'itinéraire en texte, juste à côté, en est l'équivalent.
- **Ville sans position** : ignorée sur la carte. Sans deux étapes placées, pas de carte.

### Sans tracé routier
- **Décision** : quand le trajet n'a pas de tracé enregistré (panne d'OSRM à la publication, trajet ancien), les étapes sont reliées par des lignes droites en pointillé, avec la note « Tracé routier indisponible ». Depuis US-30, la distance y est estimée et la note renvoie au bandeau d'avertissement.
- **Bug corrigé pendant la vérification** : le tracé absent était passé comme `null`, que le type Array des valeurs Stimulus refuse. La carte restait grise. Il est maintenant passé comme une liste vide, et un test le vérifie.

### Tracé simplifié
- **Décision** : le tracé `overview=simplified` d'OSRM (US-28) suffit à l'échelle d'une région : quelques dizaines de points par tronçon, fidèles à la route au zoom de la carte. Pas de tracé complet, qui serait plus lourd en base et dans la page.

### Commande `app:trips:route`
- **Décision** : elle calcule l'itinéraire des trajets publiés qui n'ont pas de distance (démonstration, panne). Options : `--dry-run` et `--limit`.
- **Lancement à la main seulement** : ni `app:demo:load` ni le Scheduler ne la lancent, parce que chaque tronçon jamais vu est une demande au serveur public.
- **Concurrence** : les demandes HTTP ont lieu avant le verrou. Le trajet est ensuite verrouillé et relu, et rien n'est écrit s'il a été modifié, annulé ou calculé entre-temps.
- **Constaté** : sur les données de démonstration, 6 trajets ont été calculés avec 13 demandes, espacées d'environ 2,1 s, ce qui confirme la correction du limiteur.

## 2026-12-01 : continuer à fonctionner sans les services de carte (US-30)

### Estimation de secours
- **Décision** : quand l'itinéraire d'un tronçon ne peut pas être calculé (OSRM en panne, pas d'itinéraire, erreur inattendue), sa distance est estimée à vol d'oiseau (formule de haversine, rayon terrestre moyen 6 371 008,8 m) × 1,3, arrondie au mètre (`DistanceEstimator`). Agadir → Essaouira : 121 km à vol d'oiseau, 157 km estimés.
- **Pas de durée, pas de tracé** : une durée tirée d'une distance approximative serait trompeuse. La carte relie les étapes en pointillé (US-29).
- **Jamais mise en cache** : l'estimation est faite par `RoutePlanner`, au-dessus du cache d'itinéraires. Une panne n'est pas conservée (US-28) ; la demande suivante réessaie donc OSRM.
- **Ceinture de sécurité** : `RoutePlanner` attrape aussi toute erreur inattendue (cache, base), la journalise et passe à l'estimation. Publier ou suggérer les prix ne donne jamais de page d'erreur.
- **Ville sans position** : rien à estimer. Le tronçon reste sans distance, et le prix est saisi à la main.

### Prix suggéré sur estimation
- **Décision** : le bouton « Suggérer les prix » propose aussi un prix pour un tronçon estimé, avec le même barème (0,70 DH par km), libellé « Suggéré : 95,00 DH (≈ 131 km, estimation à vol d'oiseau) ».
- Le message du formulaire passe en avertissement : « certains prix sont estimés à vol d'oiseau. Vérifiez-les. » Le conducteur reste libre du prix.

### Distance estimée enregistrée
- **Décision** : le trajet et chaque tronçon ont une colonne `distance_estimated`. Un trajet dont un tronçon est estimé enregistre la somme des distances, marquée estimée, sans durée ni tracé.
- **Bandeau** sur la fiche et dans l'espace conducteur : « Distance estimée à vol d'oiseau (≈ 289 km) : l'itinéraire routier n'a pas pu être calculé. Elle est approximative. » Les tronçons estimés sont marqués « ≈ » dans le tableau du conducteur.
- **Rattrapage** : `app:trips:route` reprend aussi les trajets estimés. Quand OSRM répond, la vraie distance remplace l'estimation et l'indicateur repasse à faux. S'il échoue encore, le trajet garde son estimation et compte comme « sans itinéraire » ; la commande se termine en échec pour être relancée.

### Fond de carte indisponible
- **Décision** : à la première tuile en erreur, le contrôleur `trip-map` affiche « Fond de carte indisponible : le tracé et les étapes restent affichés. » Leaflet est servi par l'application (AssetMapper), pas par un CDN : seule la disparition des tuiles est possible.

### Audit des services externes
- **Nominatim** (US-27) : la route renvoie déjà un 503 en JSON, le bouton affiche le message, et la saisie manuelle reste possible.
- **OSRM** (US-28) : erreurs HTTP transformées en panne par `OsrmRouter`, puis estimation (ci-dessus).
- **Tuiles OpenStreetMap** : chargées par le navigateur, voir ci-dessus.
- **Emails** : pas encore envoyés, rien à protéger pour l'instant.

### Constaté à la vérification manuelle
- Avec OSRM injoignable (`OSRM_URL` invalide, aucune vraie demande), Safi → El Jadida a été suggéré à 115 DH sur ≈ 162 km estimés et publié sans erreur. Une fois OSRM rétabli, `app:trips:route` a remplacé l'estimation par la distance routière (145 km, 1 h 39) en une seule demande. Sur ce tronçon côtier assez direct, le facteur 1,3 surestime d'environ 12 % : le conducteur est donc invité à vérifier le prix.

## 2026-12-02 : prévenir les passagers par email (US-31)

### Quatre emails, au passager seulement
- **Décision** : un email au passager quand sa réservation est confirmée, quand les horaires de sa portion sont décalés (US-11), quand le conducteur annule le trajet (US-12) et quand il annule lui-même (US-22).
- **Seuls les concernés** : un décalage ne prévient que les passagers dont la montée ou la descente a bougé. L'annulation du trajet ne prévient que les réservations qu'elle a annulées (« annulée par le conducteur ») : un passager qui avait déjà annulé ne reçoit rien.
- **Le conducteur n'est pas prévenu** : hors du périmètre choisi pour l'énoncé. Il voit ses passagers dans son espace.
- **Données personnelles** : la confirmation contient le téléphone du conducteur et la plaque, comme la page de réservation (US-15). Elle n'est adressée qu'au passager concerné, et aucun email ne mentionne les autres passagers.

### Envoi asynchrone, jamais bloquant
- **Décision** : `PassengerEmailListener` écoute les quatre événements, déjà déclenchés après l'enregistrement. L'email (`TemplatedEmail`) est rendu pendant la requête, puis mis en file Messenger sur le transport `async` (Doctrine). Le worker l'envoie, avec 3 réessais espacés, puis le place dans la file `failed`. `messenger:failed:retry` le relance.
- **Pourquoi** : une panne du serveur d'emails ne ralentit ni ne bloque une réservation, et l'email n'est pas perdu.
- **Ceinture de sécurité** : une erreur pendant le rendu ou la mise en file est journalisée et ne remonte pas. La réservation ou l'annulation, déjà enregistrée, reste valide.
- **Rendu pendant la requête** : le message mis en file ne contient plus d'entité, et les liens absolus utilisent l'adresse du site appelé.
- **Worker** : le service `worker` de Docker Compose consomme `async` et `scheduler_default`.
- **Test** : le transport `async` est `in-memory://`. Les tests lisent les emails mis en file, et rien n'est envoyé.

### Gabarits
- **Décision** : une mise en page commune de 600 px aux couleurs du site, avec les styles en ligne (beaucoup de messageries ignorent `<style>`), et une version texte pour chaque email. Horaires à l'heure du Maroc, montants en DH, lien « Voir ma réservation ».
- **Pas de vue entité** : `PassengerEmails` prépare un `BookingEmailView` ; les gabarits ne naviguent pas dans les entités.
- **Expéditeur** : `MAILER_FROM`, par défaut « Covoiturage régional <no-reply@covoiturage.test> ». À remplacer par une vraie adresse en production.

### Constaté à la vérification manuelle
- Les quatre emails sont arrivés dans Mailpit, en HTML et en texte.
- Mailpit arrêté pendant une annulation : l'annulation a réussi sans erreur, et l'email est passé dans `failed` après 3 réessais. Il est reparti avec `messenger:failed:retry` une fois Mailpit relancé.
- **Bug corrigé** : dans la version texte de « Horaires modifiés », les lignes de la montée et de la descente étaient collées. Le test vérifie maintenant les retours à la ligne.

### Lien « Voir ma réservation » hors requête web
- **Constat** : un email créé en ligne de commande (`app:demo:load`) pointait vers `http://localhost/reservations/…`, sans port, donc vers une page inexistante. Sans requête, le routeur prend `DEFAULT_URI`, qui valait `http://localhost`.
- **Décision** : `DEFAULT_URI=http://127.0.0.1:8080`, l'adresse de l'application Docker, dans `.env` et dans l'environnement des conteneurs `php` et `worker`. Avec `symfony serve`, il faut la changer dans `.env.local`. En test, `http://covoiturage.test:8080` vérifie que le port est bien repris.

## 2026-12-02 : facture et avoir du passager (US-32)

### Une pièce par paiement, pour le passager seulement
- **Décision** : chaque débit (US-17) donne une **facture**, et chaque remboursement supérieur à 0 (US-22, ou trajet annulé par le conducteur, US-12) donne un **avoir** du montant remboursé. Un index unique sur `invoice.payment_id` garantit une seule pièce par paiement.
- **Pourquoi l'avoir** : sans lui, une facture remboursée resterait due en comptabilité.
- **Pas de facture au conducteur** : la plateforme ne lui verse rien dans l'application (paiement simulé), et ce cas a été écarté du périmètre.
- **Pas de TVA** : la plateforme ne prélève aucun frais de service. La facture le mentionne.

### Numérotation continue, par série et par année
- **Décision** : `FA-2026-000001` pour les factures, `AV-2026-000001` pour les avoirs. L'année est celle du Maroc au moment de l'émission.
- **Sans trou ni doublon** : le numéro est pris dans `invoice_sequence` (série, année, dernier numéro). La ligne est créée par `INSERT IGNORE`, sans heurter une création concurrente, puis relue sous verrou `PESSIMISTIC_WRITE`, dans la même transaction que la facture.
- **Hors du verrou du trajet** : l'émission a lieu **après** l'enregistrement de la réservation (abonnés à `BookingConfirmed`, `BookingCancelledByPassenger` et `TripCancelled`). Le compteur, commun à toutes les réservations, ne ralentit donc jamais la course aux places (US-18).

### Instantané figé, PDF recalculé
- **Décision** : la facture enregistre à l'émission un instantané JSON : émetteur, nom et email du passager, réservation, portion, horaires, places, prix par place, paiement et motif de l'avoir. Un nom ou un prix modifié ensuite ne change pas une pièce émise. C'est testé.
- **PDF à la demande** : `InvoicePdf` rend le PDF avec dompdf depuis cet instantané. Rien n'est stocké sur disque, et le même instantané donne toujours le même document.
- **dompdf** : bibliothèque en PHP pur, sans service externe. Les ressources distantes sont coupées (`isRemoteEnabled: false`), et la police DejaVu Sans affiche les accents et « → ».
- **Émetteur fictif** : `app.company` (nom, adresse, ICE) est marqué « à compléter ». Aucune donnée réelle n'est mise dans le dépôt.

### Jamais bloquant
- **Décision** : une erreur d'émission est journalisée et ne remonte pas. La réservation ou l'annulation reste valide, dans le même esprit qu'US-30 et US-31.
- **Rattrapage** : `app:invoices:issue` émet les pièces manquantes, du plus ancien paiement au plus récent, donc la facture avant son avoir (`--dry-run`, `--limit`). Elle est idempotente.
- **Ordre avec l'email** : l'abonné des factures a la priorité 10, et celui des emails (US-31) la priorité 0. La pièce existe donc quand l'email la joint. Sans pièce, ou si le PDF ne peut pas être rendu, l'email part sans pièce jointe.

### Accès
- **Décision** : `/factures/{numero}.pdf` est réservé au passager destinataire et à l'administrateur (`InvoiceVoter`). Un autre utilisateur reçoit 403, et un visiteur est renvoyé vers la connexion.
- **Liens** : « Télécharger la facture » et « Télécharger l'avoir » sur la page de réservation. Une liste en lecture seule dans le back-office, puisqu'une pièce émise ne se modifie ni ne se supprime.

### Constaté à la vérification manuelle
- Une réservation de 240 DH a donné `FA-2026-000001`, jointe à l'email de confirmation (24 Ko) et téléchargeable. L'annulation a donné `AV-2026-000001` (« Avoir sur la facture FA-2026-000001 »), jointe à l'email d'annulation. Le conducteur reçoit 403 sur la facture de la passagère.
- **Bug corrigé** : dans le PDF, les en-têtes des colonnes chiffrées n'étaient pas alignés à droite.
- Après la vérification, les pièces de test et les compteurs ont été supprimés. Les numéros réels commencent donc à 000001.
