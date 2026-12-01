# Runbook minimal

- Liveness : `GET /health/live`.
- Readiness : `GET /health/ready` ; un statut non-200 indique que MySQL n’est pas prêt.
- Logs : `docker compose logs -f app`.
- Migrations : `docker compose exec app php bin/console doctrine:migrations:status`.
- Sauvegarde : `docker compose exec database mysqldump -umadar -p madar > backup.sql` dans un environnement local autorisé.
- Restauration : arrêter l’application, restaurer vers une base disposable ou validée, puis relancer les migrations et les smoke tests.

Ne jamais copier les mots de passe, sessions ou tokens dans les logs. Une panne OSRM/Nominatim ne doit pas bloquer les fonctions de réservation ; le routage retourne une indisponibilité explicite et les résultats mockés ne sont jamais présentés comme une réponse fraîche.
