# Décisions métier — MADAR

## Questions officielles

1. **Une place libérée à une étape intermédiaire peut-elle être revendue ?** Oui. La capacité est allouée par segment ; une annulation libère exactement les segments de la portion annulée. Une place peut donc être revendue sur les segments suivants sans rendre disponible un segment déjà consommé.
2. **Prix d’une portion ?** Somme des prix immuables des segments sélectionnés, multipliée par le nombre de places. Les montants sont stockés en centimes MAD.
3. **Modification après réservation ?** Les horaires et l’ordre des étapes deviennent contractuels après la première réservation. Le conducteur peut annuler le trajet selon la politique documentée, mais ne peut pas supprimer ou réordonner une étape réservée.
4. **Plusieurs places ?** Oui, dans une seule réservation, avec validation atomique de chaque segment et un maximum configurable par commande.
5. **Qui note qui, et quand ?** Un passager peut noter le conducteur et le conducteur peut noter un passager ayant participé. Le trajet doit être terminé, la réservation doit être confirmée/completée, et une relation ne peut être notée qu’une fois.

## Alternatives écartées

- Compteur global de places : incorrect pour les portions et vulnérable à la concurrence.
- Disponibilité calculée uniquement en JavaScript ou Redis : non autoritative.
- Modification libre d’un trajet réservé : risque de rupture de contrat ; annulabilité explicite préférée.

## Annulation implémentée

Un passager peut annuler une réservation confirmée avant le départ. La politique passager (`passenger_full_refund_before_departure`) est prévisualisable avant confirmation, puis la réservation passe à `cancelled`, le paiement simulé passe à `refunded` et les lignes `booking_segment` sont conservées pour l’audit mais ne sont plus comptées dans la disponibilité. Une répétition de la même annulation est sans effet et renvoie le même montant remboursé. Un autre passager ne peut pas annuler la réservation.

Le conducteur peut annuler un trajet `scheduled` qu’il possède. La politique conducteur (`driver_full_refund_on_trip_cancellation`) rembourse toutes les réservations confirmées. L’opération verrouille le trajet, annule toutes les réservations et rembourse leurs paiements simulés dans la même transaction. Les réservations et allocations restent conservées pour l’audit.

Un trajet terminé fait passer ses réservations confirmées à `completed`. Ensuite, chaque participant peut publier un avis sur l’autre participant une seule fois. Le serveur vérifie la relation à partir des réservations et du conducteur du trajet ; le client ne peut pas déclarer lui-même son éligibilité. La modération passe `moderation_status` à `moderated`, retire l'avis des profils et agrégats publics, conserve sa trace et n'autorise pas un second avis.

## Journal de décision

| Date | Décision | Conséquence vérifiée |
|---|---|---|
| 1 décembre 2026 | Conserver DBAL pour l’inventaire et ajouter l’ORM en lecture pour le catalogue et l’identité | Les verrous MySQL restent explicites ; `CityRepository`, `UserRepository` et `doctrine:schema:validate` passent sans double source d’écriture. |
| 1 décembre 2026 | Interpréter une date de recherche comme une date locale Africa/Casablanca de l’arrêt d’embarquement | Les bornes sont converties en UTC et la recherche ne filtre plus sur le seul départ global du trajet. |
| 1 décembre 2026 | Limiter Nominatim par cache et par limiteur global d’une requête par seconde | L’autocomplétion publique reste absente ; l’appel est déclenché explicitement et les résultats hors du Maroc sont rejetés. |
| 1 décembre 2026 | Construire un profil Docker `test` séparé de l’image runtime | Un clone frais peut exécuter les tests sans installer PHP, Composer ou Node sur l’hôte. |
| 2 décembre 2026 | Interdire toute nouvelle réservation dès le départ global du trajet, même si l’embarquement intermédiaire est futur | `BookingService` et `TripSearchService` appliquent la même règle ; une recherche ne propose jamais une portion devenue non réservable. |
| 2 décembre 2026 | Résoudre les points de rencontre persistés pour tous les appels OSRM | `WaypointResolver` fournit les mêmes coordonnées ordonnées à l’aperçu, au détail et aux suggestions tarifaires ; les tests vérifient la séquence transmise au client HTTP mocké. |
| 2 décembre 2026 | Créer et lire les véhicules avec Doctrine ORM tout en gardant DBAL pour l’inventaire | `VehicleService` et `VehicleRepository` forment une tranche ORM réellement utilisée ; la validation du schéma et le parcours HTTP conducteur passent sur MySQL. |
| 2 décembre 2026 | Rendre le seed ordinaire non destructif | Les insertions manquantes sont permises ; trajets annulés, prix, horaires, paiements et remboursements existants sont conservés au second passage. |
