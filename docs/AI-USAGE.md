# Usage de l’IA

Ce dépôt est développé avec Codex sous pilotage humain. Les prompts servent à explorer le cahier des charges, générer des incréments et relire les invariants ; chaque résultat doit être vérifié par le dépôt, les tests et l’exécution réelle.

Enseignements vérifiés : l’IA accélère la structuration documentaire et les incréments d’interface ; ses propositions doivent être vérifiées dans le navigateur et contre une base isolée. Lors de la refonte 3D, une première règle CSS a laissé le formulaire d’accueil en `flex`, ce qui superposait les champs sur desktop ; la capture Chromium l’a révélé et la grille explicite l’a corrigé. Une première commande de test locale ciblait aussi la base de démonstration ; les tests ont supprimé les comptes `demo`. La commande et le guide utilisent maintenant `madar_test`, puis le seed a restauré les données locales. Ces erreurs et leurs corrections proviennent de l’exécution réelle, pas d’une revue supposée.
