# Architecture

MADAR est un monolithe modulaire : les frontières métier restent dans un seul déploiement pour conserver la cohérence transactionnelle de l’inventaire. Les contrôleurs sont des adaptateurs ; les règles résident dans le domaine et les services d’application ; Doctrine est l’adaptateur de persistance.

```mermaid
flowchart LR
  Browser --> Symfony[HTTP / Symfony]
  Symfony --> App[Application services]
  App --> Domain[Booking domain policies]
  App --> MySQL[(MySQL 8.4)]
  App --> Geo[Nominatim / OSRM adapters]
```

Le découpage en services séparés est écarté à ce stade : il augmenterait les problèmes de cohérence et d’exploitation sans bénéfice démontré pour ce périmètre.
