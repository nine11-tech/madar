# Performance et limites de mesure

Les réservations utilisent MySQL comme autorité et verrouillent la portée métier dans une transaction. La recherche est bornée à 50 résultats ; les résultats géospatiaux sont mis en cache ; l’inventaire n’est jamais confirmé depuis un cache.

Mesures réellement exécutées dans l’environnement local Docker :

- PHPUnit complet : 22 tests, 68 assertions, environ 1,8 s dans le conteneur PHP 8.4 avec MySQL Compose déjà démarré.
- Build de l’image applicative : succès local et dans GitHub Actions.
- Health live/ready : réponses HTTP 200 vérifiées localement.

Lighthouse, k6, Core Web Vitals, plans de requêtes détaillés et test de restauration ne sont pas déclarés réalisés. Ils constituent les prochaines mesures à exécuter sur une machine de présentation dédiée, avec les fournisseurs géospatiaux mockés pendant la charge.
