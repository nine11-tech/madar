# Sécurité

MADAR applique une défense en profondeur : validation serveur, CSRF Symfony, contrôle d’accès par ressource, requêtes Doctrine paramétrées, secrets par environnement, limitation des mutations et journalisation d’audit sans données sensibles. Les mutations `/api/*` sont limitées par un token bucket Symfony. Dans le profil Compose livré, son état est local au conteneur ; une installation avec plusieurs réplicas doit configurer un stockage partagé pour conserver la même limite globale. Les réponses HTTP ajoutent CSP restrictive, protection iframe, `nosniff`, politique de référent et Permissions-Policy. En production, le proxy Caddy ajoute HSTS uniquement aux réponses HTTPS (`max-age=31536000; includeSubDomains`), tandis que Symfony marque les cookies de session `Secure` et fait confiance aux en-têtes de proxy uniquement depuis les plages privées du réseau Compose.

Les réservations critiques ne font jamais confiance à un compteur client : les lignes de segments sont verrouillées dans une transaction MySQL, dans un ordre déterministe. Les URL Nominatim/OSRM sont des paramètres d’exploitation approuvés, jamais une entrée utilisateur.

## Vérifications prévues

- tests négatifs d’accès à une réservation d’un tiers ;
- replay/conflict d’idempotency key ;
- transitions de paiement invalides ;
- headers CSP, HSTS du proxy HTTPS de production, `X-Content-Type-Options`, `Referrer-Policy` ;
- Composer/npm audit, secret scan et scan d’image CI.

La suite fonctionnelle vérifie déjà les contrôles d’accès, les replays d’idempotence, la restriction de réservation au conducteur et les en-têtes principaux. Composer audit, Gitleaks et Trivy filesystem passent dans CI ; le déploiement HTTPS reste à vérifier dans une infrastructure réelle. Le fichier Compose local utilise le serveur de démonstration PHP et n’active pas HSTS.

Le conteneur refuse également les secrets de développement lorsque `APP_ENV=prod`, sauf si le profil local Compose active explicitement `MADAR_ALLOW_INSECURE_DEFAULTS=1`. Cette exception est limitée au fichier Compose local et doit être supprimée dans un déploiement réel.
