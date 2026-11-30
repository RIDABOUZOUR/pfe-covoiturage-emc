# Sujet 3 — Plateforme de covoiturage régional

## Contexte

Une jeune entreprise veut lancer une plateforme de covoiturage entre les villes marocaines (Agadir, Marrakech, Essaouira, Casablanca…). Les conducteurs font souvent des trajets avec des étapes, et les passagers ne font pas toujours le trajet complet.

## Ce que veut le client

- Les conducteurs publient leurs trajets : étapes, horaires, nombre de places, prix.
- Les passagers cherchent un trajet et réservent tout ou partie du parcours.
- Le paiement est simulé (aucun vrai paiement à intégrer).
- Conducteurs et passagers peuvent annuler, selon des règles claires.
- Chacun peut laisser un avis après le trajet.

---

## Niveau 1 — Modéliser

Concevez le modèle de données du domaine, créez les migrations et des données de démonstration réalistes (villes, conducteurs, véhicules, trajets avec étapes, réservations). Proposez un back-office permettant de gérer les principaux objets.

## Niveau 2 — Faire respecter les règles

- Les places disponibles restent justes quand les passagers réservent des portions différentes d'un même trajet.
- Aucune surréservation, même quand deux passagers réservent au même moment.
- Règles d'annulation distinctes pour le conducteur et pour le passager.
- Un avis se dépose uniquement après un trajet effectué.
- Tests automatisés couvrant ces règles.

## Niveau 3 — En faire un produit

- Comptes conducteur et passager (une même personne peut être les deux).
- Recherche de trajets par départ, arrivée et date, puis réservation.
- Espace conducteur : trajets publiés, passagers, historique.
- Profils avec notes et avis.

## Niveau 4 — S'ouvrir au monde

Utilisez **Nominatim** (géocodage OpenStreetMap) et **OSRM** (calcul d'itinéraire), tous deux gratuits, pour proposer au conducteur un prix suggéré basé sur la distance routière réelle, et afficher le trajet sur une carte. Respectez leurs conditions d'utilisation.

## Niveau 5 — Livrer

Environnement Docker prêt à l'emploi et `INSTALL.md` (voir la démarche).

---

## Questions à trancher

Répondez-y dans `docs/DECISIONS.md`, en justifiant vos choix.

- Une place libérée à une étape intermédiaire peut-elle être revendue pour la suite du trajet ?
- Comment se calcule le prix d'une portion de trajet ?
- Que se passe-t-il quand le conducteur modifie un horaire ou supprime une étape après des réservations ?
- Un passager peut-il réserver plusieurs places en une fois ?
- Qui note qui, et quand ?
