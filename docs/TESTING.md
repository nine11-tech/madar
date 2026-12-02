# Stratégie de test

La suite combine unités du domaine (`SegmentInventory`, `Price`), intégration MySQL (`BookingService`, idempotence, annulation, avis), tests HTTP Symfony (authentification, autorisation, publication, dashboard, health) et contrats géospatiaux avec `MockHttpClient`.

La suite modifie ses données et refuse une URL de base dont le nom ne se termine pas par `_test`. Depuis un clone propre, sans PHP, Composer, Node ou `vendor/` sur l’hôte :

```bash
docker compose -p madar_verification -f compose.test.yaml up --build --abort-on-container-exit --exit-code-from test
docker compose -p madar_verification -f compose.test.yaml down -v
```

Le nom de projet Compose isole la base de la démonstration. La seconde commande supprime **uniquement** le volume jetable `madar_verification` ; ne l’exécutez pas sur le projet de démonstration. Ce profil construit la cible Docker `test`, crée `madar_test`, applique les sept migrations, valide Doctrine, exécute PHPUnit et la démonstration de concurrence. Les URL Nominatim/OSRM de test pointent vers `.invalid` ; aucun trafic automatisé ne va aux services publics.

Dernier résultat local sur MySQL isolé, 2 décembre 2026 : **33 tests, 179 assertions**, migrations et schéma valides ; deux processus MySQL indépendants en concurrence pour la dernière place, une seule réservation gagnante. La vérification locale du commit précédent `8634cef` avait passé la CI `46966109296`; la nouvelle migration et le test de modération doivent repasser la CI avant toute nouvelle release. Les tests couvrent notamment les points de rencontre ordonnés transmis à OSRM, la relecture d’une réservation annulée, le seed répété après annulation et la conservation de l’unicité après modération.

Parcours navigateur complémentaire : sur un clone Compose isolé, connexion conducteur, sélection du véhicule, ajout d'une étape, choix des villes et points de rencontre, publication d'un trajet, puis chargement de la carte Leaflet avec réponse OSRM simulée. Vérification à 1440 et 390 px : aucune erreur de page ni débordement horizontal. La simulation est identifiée sur la capture ; elle ne valide pas la disponibilité du fournisseur public en direct.

La course à la dernière place est reproductible avec deux processus et connexions indépendants. Après la préparation de `madar_test`, lancer la commande Docker de [DEMO.md](DEMO.md#concurrence). Elle refuse la base de démonstration `madar` et vérifie les allocations finales en base. La CI exécute également ce script après PHPUnit.

E2E sur clone frais : le commit poussé `0d0ed8a` a démarré dans `madar_e2e_check` sur le port `18082`. Le scénario a couvert 3 inscriptions, une publication à 4 arrêts, la recherche, deux réservations sur portions non chevauchantes (Essaouira→Marrakech, quantité 2 à 80 DH ; Agadir→Essaouira, quantité 2 à 60 DH), l’auto-réservation refusée (422), l’annulation par un autre utilisateur refusée (403), l’avis trop précoce refusé (422), le manifeste, l’annulation passager/rejeu idempotent, puis l’annulation admin de trajet avec 2 réservations annulées, 2 remboursements simulés et une notification `trip.cancelled`. Après passage des horaires dans le passé, la clôture conducteur, les avis passager→conducteur et conducteur→passager, le doublon d’avis (422), la modération d’un avis et l’audit ont été vérifiés. Projet et volume jetables supprimés ensuite.

Vérifications complémentaires réalisées localement : lint Twig, `doctrine:schema:validate`, statut des migrations (6), audit Lighthouse mobile dans Chromium 159 sur Moto G Power 2022 (100 dans les quatre catégories, LCP 1,4 s, CLS 0,002, TBT 0 ms), parcours mobile admin/notifications/tarif routier avec succès et échec mockés, 49 écrans aux largeurs 320–1920 px sans débordement ni erreur de page et scan axe WCAG sans violation sur 7 pages clés après correction de contraste admin, smoke HTTPS jetable avec FPM/Caddy, sauvegarde/restauration et démarrage de la démonstration en une commande. La correction de contraste fait partie du commit `69e053f`. Les CWV de production externe, les données de terrain et l’accès réel aux fournisseurs géospatiaux ne sont pas testés.

La carte Leaflet et le bundle associé ont été construits localement ; la réponse OSRM déterministe a été vérifiée sur quatre villes et renvoie la géométrie et trois tronçons. Le flux Nominatim reste déclenché par le bouton « Localiser », mis en cache, limité par le limiteur global local et borné aux coordonnées marocaines. Aucun trafic automatisé de test n’est envoyé à Nominatim.
