# Sécurité

MADAR applique une défense en profondeur : validation serveur, CSRF Symfony, contrôle d’accès par ressource, requêtes Doctrine paramétrées, secrets par environnement, limitation des mutations et journalisation d’audit sans données sensibles.

Les réservations critiques ne font jamais confiance à un compteur client : les lignes de segments sont verrouillées dans une transaction MySQL, dans un ordre déterministe. Les URL Nominatim/OSRM sont des paramètres d’exploitation approuvés, jamais une entrée utilisateur.

## Vérifications prévues

- tests négatifs d’accès à une réservation d’un tiers ;
- replay/conflict d’idempotency key ;
- transitions de paiement invalides ;
- headers CSP, HSTS en production, `X-Content-Type-Options`, `Referrer-Policy` ;
- Composer/npm audit, secret scan et scan d’image CI.

Les résultats ne seront déclarés qu’après exécution réelle.
