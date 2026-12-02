# Covoiturage régional : spécifications métier

* [ ] 

## Acteurs

- **Visiteur** : personne non connectée.
- **Passager** : utilisateur connecté qui réserve des places.
- **Conducteur** : utilisateur connecté qui possède au moins un véhicule et publie des trajets. Un même compte peut être passager et conducteur.
- **Administrateur** : gère les données de référence et supervise la plateforme.
- **Système** : traitements automatiques (clôture des trajets terminés).

## Vocabulaire

- **Trajet** : un déplacement publié par un conducteur, dans un sens, à une date donnée.
- **Étape** : une ville du trajet, avec son horaire. La première est le départ, la dernière l'arrivée.
- **Tronçon** : la partie du trajet entre deux étapes consécutives. Un trajet Agadir → Essaouira → Casablanca a deux tronçons.
- **Portion** : ce que réserve un passager, d'une étape de montée à une étape de descente. Elle couvre un ou plusieurs tronçons qui se suivent.
- **Montants** : en dirhams (DH), affichés avec deux décimales (« 120,00 DH »).

Chaque story indique le **niveau** de l'énoncé (N1 à N4) et sa **priorité** : **M** (indispensable), **S** (important), **C** (à couper en premier si le temps manque).

---

## 1. Comptes

### US-01 : Créer un compte

**En tant que** visiteur, **je veux** créer un compte avec mon email, un mot de passe, mon nom et mon téléphone, **afin de** pouvoir réserver ou publier des trajets.

- L'email est unique : s'il est déjà utilisé, un message clair l'indique.
- Le mot de passe fait au moins 8 caractères.
- Après l'inscription, je suis connecté et redirigé vers l'accueil.

*N3 · M*

### US-02 : Se connecter et se déconnecter

**En tant qu'**utilisateur, **je veux** me connecter et me déconnecter, **afin d'**accéder à mon espace personnel.

- En cas d'erreur, le message ne dit pas si c'est l'email ou le mot de passe qui est faux.
- Je peux demander à rester connecté.

*N3 · M*

### US-03 : Être conducteur et passager avec le même compte

**En tant qu'**utilisateur, **je veux** pouvoir réserver et publier avec un seul compte, **afin de** ne pas avoir à m'inscrire deux fois.

- Aucun rôle n'est choisi à l'inscription.
- Je deviens conducteur en enregistrant mon premier véhicule.

*N3 · M*

### US-04 : Ne pouvoir agir que sur ses propres données

**En tant qu'**utilisateur, **je veux** que personne d'autre ne puisse modifier mes trajets, mes véhicules ou mes réservations, **afin que** mes données soient protégées.

- Un visiteur qui ouvre un espace réservé est invité à se connecter.
- Seul le conducteur d'un trajet peut le modifier ou l'annuler.
- Seul le passager d'une réservation peut l'annuler.
- Seul un administrateur accède au back-office.

*N3 · M*

---

## 2. Back-office

### US-05 : Gérer les villes

**En tant qu'**administrateur, **je veux** créer, modifier et supprimer les villes desservies (nom, région, position géographique), **afin que** les conducteurs puissent les choisir comme étapes.

- Deux villes ne peuvent pas avoir le même nom.
- Une ville utilisée par un trajet ne peut pas être supprimée.

*N1 · M*

### US-06 : Superviser la plateforme

**En tant qu'**administrateur, **je veux** consulter et corriger les utilisateurs, véhicules, trajets, réservations et avis, **afin de** superviser l'activité et traiter les litiges.

- Chaque liste peut être filtrée, recherchée et paginée.
- Les données qui garantissent le calcul des places (nombre de places réservées, portion d'une réservation) sont en lecture seule.

*N1 · M*

---

## 3. Conducteur : véhicules et trajets

### US-07 : Enregistrer ses véhicules

**En tant que** conducteur, **je veux** enregistrer mes véhicules (marque, modèle, couleur, immatriculation, nombre de places passagers), **afin de** les associer à mes trajets.

- Une immatriculation n'est enregistrée qu'une fois sur la plateforme.
- Un véhicule offre de 1 à 8 places passagers.
- Je ne vois et ne modifie que mes propres véhicules.
- Un véhicule prévu pour un trajet à venir ne peut pas être supprimé.

*N3 · M*

### US-08 : Publier un trajet avec étapes

**En tant que** conducteur, **je veux** publier un trajet avec son départ, son arrivée, ses étapes intermédiaires, leurs horaires et le nombre de places proposées, **afin d'**être trouvé par des passagers.

- Un trajet a au moins 2 étapes (départ et arrivée).
- Les horaires des étapes se suivent dans l'ordre.
- Une ville ne figure qu'une fois dans un trajet.
- Le départ est dans le futur.
- Le nombre de places proposées ne dépasse pas les places passagers du véhicule choisi.
- Dès sa publication, le trajet apparaît dans les recherches.

*N1/N3 · M*

### US-09 : Fixer le prix de chaque tronçon

**En tant que** conducteur, **je veux** fixer un prix par place pour chaque tronçon, **afin que** chaque passager paie selon la distance qu'il parcourt.

- Le prix d'une portion est la somme des prix des tronçons qu'elle couvre.
- Exemple : Agadir → Essaouira 125 DH, Essaouira → Safi 95 DH et Safi → Casablanca 170 DH, donc Essaouira → Casablanca coûte 265 DH par place.
- Ainsi, réserver un trajet en deux morceaux ne coûte jamais moins cher que le réserver en une fois.

*N2/N3 · M*

### US-10 : Suivre ses trajets et ses passagers

**En tant que** conducteur, **je veux** voir mes trajets à venir et mon historique, avec les passagers de chacun, **afin de** m'organiser.

- Pour chaque trajet, je vois les passagers, leur portion, leur nombre de places et leur téléphone.
- Je vois le nombre de places restantes sur chaque tronçon.

*N3 · M*

### US-11 : Modifier un trajet après des réservations

**En tant que** conducteur, **je veux** pouvoir ajuster mon trajet dans des limites claires, **afin de** gérer un imprévu sans léser les passagers.

- Tant qu'il n'y a aucune réservation, tout est modifiable.
- Dès la première réservation, les étapes ne peuvent plus être ajoutées, supprimées ni réordonnées.
- Les horaires peuvent alors être décalés d'au plus 30 minutes, et les passagers concernés sont prévenus par email.
- Pour un changement plus important, je dois annuler le trajet (US-12).

*N2/N3 · S*

### US-12 : Annuler un trajet

**En tant que** conducteur, **je veux** annuler un trajet, **afin de** gérer un empêchement.

- L'annulation n'est possible qu'avant le départ.
- Toutes les réservations du trajet sont annulées et remboursées à 100 %.
- Chaque passager est prévenu par email.
- Le trajet disparaît des recherches.
- Mon nombre d'annulations augmente de 1 et s'affiche sur mon profil public.

*N2 · M*

---

## 4. Passager : recherche et réservation

### US-13 : Rechercher un trajet

**En tant que** passager, **je veux** chercher un trajet par ville de départ, ville d'arrivée, date et nombre de places, **afin de** trouver un trajet qui me convient.

- Les villes recherchées peuvent être des étapes intermédiaires, à condition que le départ soit avant l'arrivée dans le trajet.
- Les trajets passés, annulés ou sans assez de places pour ma portion sont exclus.
- Les résultats sont triés par heure de départ.
- Chaque résultat montre :
  - les horaires à ma montée et à ma descente ;
  - le prix de ma portion ;
  - les places restantes ;
  - le conducteur et sa note.

*N3 · M*

### US-14 : Consulter un trajet

**En tant que** passager, **je veux** voir le détail d'un trajet, **afin de** décider de réserver.

- La page montre :
  - les étapes et leurs horaires ;
  - le prix de chaque tronçon ;
  - le véhicule ;
  - le conducteur et sa note.
- Le choix de la montée et de la descente ne propose que des étapes valides (montée avant descente).

*N3 · M*

### US-15 : Réserver tout ou partie du parcours

**En tant que** passager, **je veux** réserver seulement la portion qui m'intéresse, **afin de** ne payer que ce que je parcours.

- L'étape de montée est avant l'étape de descente.
- Les places disponibles pour ma portion sont celles du tronçon le plus chargé parmi ceux que je traverse.
- Le prix est celui de la portion multiplié par le nombre de places. Il est figé à la réservation : un changement de prix ultérieur ne le modifie pas.
- Je ne peux pas réserver mon propre trajet, ni un trajet passé ou annulé.
- Chaque réservation reçoit une référence unique.

*N2/N3 · M*

### US-16 : Réserver plusieurs places en une fois

**En tant que** passager, **je veux** réserver de 1 à 4 places en une seule fois, **afin de** voyager avec des proches.

- Toutes les places sont accordées ensemble ou aucune ne l'est.
- S'il n'y a pas assez de places, un message clair l'indique.

*N2 · M*

### US-17 : Payer la réservation (paiement simulé)

**En tant que** passager, **je veux** payer ma réservation, **afin qu'**elle soit confirmée.

- Le paiement est simulé : aucune vraie transaction n'a lieu.
- Une carte de test se terminant par 0002 simule un refus.
- Si le paiement est refusé, aucune réservation n'est créée et aucune place n'est consommée.
- Si le paiement est accepté, la réservation est confirmée.

*N2 · M*

### US-18 : Ne jamais vendre deux fois la même place

**En tant que** passager, **je veux** être sûr que la place qu'on me confirme existe vraiment, **afin de** ne pas me retrouver sans place le jour du départ.

- Même quand plusieurs passagers réservent au même moment, le nombre de places confirmées ne dépasse jamais la capacité d'un tronçon.
- Exemple : il reste 3 places et 10 personnes réservent en même temps. Exactement 3 sont confirmées, les 7 autres reçoivent un refus clair.

*N2 · M*

### US-19 : Ne pas réserver deux fois par erreur

**En tant que** passager, **je veux** qu'un double-clic sur « Réserver » ne crée pas deux réservations, **afin de** ne pas payer deux fois.

- Un même formulaire envoyé deux fois donne une seule réservation.

*N2 · M*

### US-20 : Profiter des places libérées à une étape

**En tant que** passager, **je veux** pouvoir réserver une place qu'un autre passager quitte à une étape intermédiaire, **afin de** trouver de la place même sur un trajet chargé.

- Une place n'est occupée que sur les tronçons de la portion réservée.
- Exemple : trajet Agadir → Essaouira → Casablanca avec 1 place. Un passager réserve Agadir → Essaouira, un autre Essaouira → Casablanca : les deux réservations sont acceptées.
- Quand une réservation est annulée, ses places redeviennent disponibles sur ses tronçons seulement.

*N2 · M*

### US-21 : Suivre ses réservations

**En tant que** passager, **je veux** voir mes réservations à venir et passées, **afin de** suivre mes voyages.

- Pour chaque réservation, je vois :
  - le trajet et ma portion ;
  - le nombre de places et le prix payé ;
  - son état (confirmée, annulée par moi, annulée par le conducteur, effectuée) ;
  - le remboursement éventuel.

*N3 · M*

---

## 5. Annulation par le passager

### US-22 : Annuler sa réservation

**En tant que** passager, **je veux** annuler ma réservation selon une règle connue à l'avance, **afin de** savoir ce que je récupère.

- Le délai se mesure jusqu'à l'horaire de **mon** étape de montée :
  | Délai avant ma montée | Remboursement       |
  | ----------------------- | ------------------- |
  | 24 h ou plus            | 100 %               |
  | de 2 h à moins de 24 h | 50 %                |
  | moins de 2 h            | aucun               |
  | trajet déjà parti     | annulation refusée |
- Avant de confirmer, je vois le montant exact qui me sera remboursé.
- Une réservation déjà annulée ne peut pas être annulée une seconde fois.
- Mes places redeviennent disponibles (US-20) et je reçois un email de confirmation.

*N2 · M*

---

## 6. Fin de trajet et avis

### US-23 : Clore automatiquement les trajets terminés

**En tant que** système, **je veux** marquer comme effectués les trajets dont l'heure d'arrivée est passée, **afin d'**ouvrir le dépôt des avis.

- Un trajet est effectué quand l'horaire de sa dernière étape est passé.
- Ses réservations confirmées passent alors à l'état « effectuée ».
- Relancer la clôture ne change rien à un trajet déjà clos.

*N2 · M*

### US-24 : Noter le conducteur

**En tant que** passager, **je veux** noter le conducteur de 1 à 5 étoiles et laisser un commentaire après le trajet, **afin d'**aider les autres passagers à choisir.

- C'est possible uniquement pour une réservation effectuée, dans les 14 jours suivant la fin du trajet.
- Je laisse un seul avis par réservation.
- Je ne note pas les autres passagers.

*N2 · M*

### US-25 : Noter ses passagers

**En tant que** conducteur, **je veux** noter chacun de mes passagers après le trajet, **afin d'**aider les autres conducteurs.

- Les règles sont les mêmes que pour US-24 : trajet effectué, sous 14 jours, un avis par passager et par trajet.
- Je ne note que les passagers de mes propres trajets.

*N2 · S*

### US-26 : Consulter un profil

**En tant que** visiteur ou utilisateur, **je veux** voir le profil public d'un membre, **afin de** voyager en confiance.

- Le profil montre :
  - la note moyenne comme conducteur et comme passager, calculées séparément ;
  - le nombre de trajets effectués ;
  - le nombre de trajets annulés par le conducteur ;
  - les avis reçus, du plus récent au plus ancien.
- L'email et le téléphone n'y figurent jamais.

*N3 · S*

---

## 7. Carte et distance

### US-27 : Localiser une ville automatiquement

**En tant qu'**administrateur, **je veux** que la position d'une ville soit trouvée à partir de son nom (Nominatim), **afin de** ne pas saisir ses coordonnées à la main.

- Les conditions d'utilisation de Nominatim sont respectées :
  - au plus une demande par seconde ;
  - l'application s'identifie ;
  - pas de suggestions pendant la frappe.
- Une même ville n'est jamais recherchée deux fois : le résultat est conservé.
- Si le service ne répond pas, je peux saisir la position à la main.

*N4 · S*

### US-28 : Obtenir un prix suggéré selon la distance routière

**En tant que** conducteur, **je veux** qu'un prix me soit suggéré pour chaque tronçon d'après la distance par la route (OSRM), **afin de** fixer un prix juste sans calcul.

- Prix suggéré = distance en km × 0,70 DH, arrondi aux 5 DH supérieurs. Exemple : 173 km × 0,70 = 121,10 DH, donc 125 DH.
- Je peux modifier le prix suggéré.
- La distance et la durée du trajet sont enregistrées.
- Le service OSRM public est utilisé avec mesure : un même itinéraire n'est jamais demandé deux fois.

*N4 · S*

### US-29 : Voir le trajet sur une carte

**En tant que** passager ou conducteur, **je veux** voir le tracé du trajet et ses étapes sur une carte, **afin de** comprendre le parcours.

- La carte montre le tracé routier et un repère par étape, cadrés pour que tout soit visible.
- La mention « © OpenStreetMap contributors » est affichée.

*N4 · S*

### US-30 : Continuer à fonctionner sans les services de carte

**En tant qu'**utilisateur, **je veux** que la plateforme reste utilisable quand un service de carte est indisponible, **afin de** ne jamais être bloqué.

- Si le calcul d'itinéraire échoue, la distance est estimée à vol d'oiseau × 1,3.
- Un bandeau signale alors que l'estimation est approximative.
- Une panne d'un service externe ne provoque jamais de page d'erreur.

*N4 · S*

---

## 8. Notifications

### US-31 : Être prévenu par email

**En tant que** passager, **je veux** recevoir un email à chaque événement qui touche ma réservation, **afin de** ne rien manquer sans avoir à consulter le site.

- Je reçois un email quand :
  - ma réservation est confirmée : référence, portion, horaires, places, montant, véhicule et plaque, prénom et téléphone du conducteur ;
  - les horaires sont décalés (US-11) : ancien et nouvel horaire de ma montée et de ma descente ;
  - le conducteur annule le trajet (US-12) : motif éventuel, remboursement de 100 % ;
  - j'annule ma réservation (US-22) : montant remboursé.
- Seuls les passagers concernés sont prévenus : réservations confirmées, jamais une réservation déjà annulée.
- Une panne du serveur d'emails ne bloque jamais la réservation ni l'annulation.

*N2/N3 · S*

### US-32 : Recevoir une facture

**En tant que** passager, **je veux** recevoir une facture quand je paie ma réservation, **afin de** garder une preuve de mon paiement.

- Après le paiement, je reçois une facture PDF, jointe à l'email de confirmation et téléchargeable depuis ma réservation.
- Si je suis remboursé (annulation, trajet annulé par le conducteur), je reçois un avoir du montant remboursé.
- Factures et avoirs sont numérotés sans trou, par année (`FA-2026-000001`, `AV-2026-000001`), et ne changent plus une fois émis.
- Seuls moi et l'administrateur pouvons les ouvrir.
- Une erreur pendant l'émission ne bloque jamais la réservation ni l'annulation.

*N3 · C*

---

## Questions à trancher : où les stories y répondent

| Question de l'énoncé                                                                                     | Réponse                                                                                                                        | Story               |
| ---------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------- | ------------------- |
| Une place libérée à une étape intermédiaire peut-elle être revendue pour la suite du trajet ?        | Oui : une place n'est occupée que sur les tronçons réservés.                                                                | US-20               |
| Comment se calcule le prix d'une portion de trajet ?                                                       | Somme des prix des tronçons couverts, figée à la réservation ; prix suggéré selon la distance routière.                  | US-09, US-15, US-28 |
| Que se passe-t-il quand le conducteur modifie un horaire ou supprime une étape après des réservations ? | Étapes figées ; horaires décalables de 30 minutes au plus, avec email ; au-delà, annulation du trajet remboursée à 100 %. | US-11, US-12, US-31 |
| Un passager peut-il réserver plusieurs places en une fois ?                                               | Oui, de 1 à 4, toutes ou aucune.                                                                                               | US-16               |
| Qui note qui, et quand ?                                                                                   | Passager et conducteur se notent mutuellement, après le trajet effectué, sous 14 jours, un avis par réservation.             | US-24, US-25        |

**Ordre de coupe si le temps manque** (du premier au dernier sacrifié) : US-26, US-25, US-11, US-27.
