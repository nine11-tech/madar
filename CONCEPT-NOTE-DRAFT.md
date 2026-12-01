# Note conceptuelle — brouillon à relire

J’ai choisi le covoiturage régional car ses parcours multi-étapes rendent visible un problème métier concret : une place n’est pas consommée sur tout le trajet, mais sur chaque segment réservé. MADAR transforme ce besoin en monolithe modulaire Symfony, avec MySQL comme source de vérité et Doctrine pour les migrations et la persistance.

J’ai commencé par les contraintes du sujet, puis les décisions de modèle et enfin l’invariant de capacité. L’ordre est volontaire : une interface séduisante ne doit jamais masquer une réservation concurrente incorrecte. Le prix est exprimé en centimes, les segments sont verrouillés dans un ordre déterministe et les paiements restent simulés.

L’IA m’aide à comparer les options, produire une première structure et repérer les oublis. Je vérifie ses suggestions par lecture du sujet, tests et exécution. Elle a notamment proposé un test HTTP qui masquait une assertion dans une exception trop large ; le test ciblé et le typage des exceptions ont permis de corriger ce point avant intégration.

Avec une semaine supplémentaire, je renforcerais l’observabilité, les tests de charge MySQL, la qualité mobile/accessibilité et une intégration géospatiale auto-hébergée adaptée à la production.
