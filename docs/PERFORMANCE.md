# Performance et limites de mesure

Les réservations utilisent MySQL comme autorité et verrouillent la portée métier dans une transaction. La recherche est bornée à 50 résultats ; les résultats géospatiaux sont mis en cache ; l’inventaire n’est jamais confirmé depuis un cache.

Mesures réellement exécutées dans l’environnement local Docker :

- PHPUnit local : 32 tests, 172 assertions dans le conteneur PHP 8.4 avec MySQL Compose isolé. CI verte vérifiée : run `46960380964` sur `149ac54` ; le smoke HTTP de runtime, le build frontend Leaflet et la validation Doctrine passent également.
- Build de l’image applicative : succès local et dans GitHub Actions.
- Health live/ready : réponses HTTP 200 vérifiées localement.
- Lint Twig : succès.
- Lighthouse mobile dans Chromium 159 sur Moto G Power 2022 : 100 dans les quatre catégories, LCP 1,4 s, CLS 0,002 et TBT 0 ms.
- Lighthouse desktop local headless dans Chromium 159 : performance, accessibilité, bonnes pratiques et SEO à 100, LCP 0,3 s, CLS 0,008 et TBT 0 ms. Rapports bruts conservés dans le dossier privé `madar-submission/` (`lighthouse-mobile.json` et `lighthouse-desktop.json`).
- Smoke test HTTPS local et jetable avec FPM/Caddy : succès.
- Sauvegarde et restauration locales : testées avec succès.
- Démarrage de la démonstration : vérifié avec une seule commande.
- Catalogue de villes Doctrine ORM : `doctrine:schema:validate` et statut des 6 migrations vérifiés localement.

Ces résultats Lighthouse et CWV proviennent d’une version antérieure à l’incrément final ; aucune nouvelle mesure Lighthouse n’est revendiquée pour le commit courant. Ce sont des mesures de laboratoire locales, pas une mesure de production : les CWV externes et les données de terrain restent non testés. Aucun résultat k6 ni plan de requêtes détaillé n’est déclaré ici ; le déploiement HTTPS externe et les fournisseurs géospatiaux autorisés doivent également être validés séparément.
