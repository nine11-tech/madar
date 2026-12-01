# Analyse concurrentielle — Rihla

Analyse basée sur les éléments publics consultables du dépôt Rihla et à compléter après clonage authentifié si nécessaire. Rihla sert de benchmark, pas de source de code.

## Lecture comparative

Le benchmark valide l’intérêt d’un produit marocain de covoiturage avec publication, recherche, réservation et profils. MADAR se différencie par la modélisation explicite des segments, la réservation atomique d’une portion, l’idempotence, l’audit des paiements simulés, la traçabilité des décisions et une préparation opérationnelle Docker/CI.

## Limite vérifiée

L’accès GitHub authentifié de la machine est expiré et le clone détaillé n’a pas encore été réalisé. Aucun code ni branding Rihla n’est réutilisé. Cette limite sera levée avant la soumission avec une inspection read-only et des liens vers les capacités réellement vérifiées.

## Leçons

- La capacité doit être un invariant de base de données, pas une décoration d’interface.
- Les étapes intermédiaires sont le cœur métier, pas un champ textuel.
- Les fonctionnalités de référence doivent être comparées par preuves publiques, sans gonfler artificiellement le périmètre.
