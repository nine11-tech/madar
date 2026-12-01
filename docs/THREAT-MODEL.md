# Modèle de menace (STRIDE)

| Actif | Menace | Mitigation |
|---|---|---|
| Inventaire de sièges | Tampering / overbooking | transaction MySQL, verrouillage segment, invariants |
| Réservation | IDOR | voter serveur, filtrage par propriétaire |
| Paiement simulé | Replay | idempotence, transitions explicites, audit |
| Compte | Spoofing | hash Symfony, session renouvelée, rate limiting |
| Intégrations géo | SSRF | endpoints issus de configuration de confiance, timeouts |
| Logs | Information disclosure | corrélation sans secret ni token |
