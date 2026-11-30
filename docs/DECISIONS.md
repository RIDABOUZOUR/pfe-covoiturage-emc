# Journal des décisions

Décisions et hypothèses prises quand l'énoncé ou les user stories (docs/PLAN.md) laissent un point ouvert.
Les plus récentes en bas.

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
