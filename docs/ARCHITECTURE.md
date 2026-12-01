# Architecture

MADAR est un monolithe modulaire : les frontières métier restent dans un seul déploiement pour conserver la cohérence transactionnelle de l’inventaire. Les contrôleurs sont des adaptateurs ; les règles résident dans le domaine et les services d’application ; Doctrine est l’adaptateur de persistance.

```mermaid
flowchart LR
  Browser --> Symfony[HTTP / Symfony]
  Symfony --> App[Application services]
  App --> Domain[Booking domain policies]
  App --> MySQL[(MySQL 8.4)]
  App --> Cache[(Symfony cache)]
  App --> Geo[Nominatim / OSRM adapters]
```

Le découpage en services séparés est écarté à ce stade : il augmenterait les problèmes de cohérence et d’exploitation sans bénéfice démontré pour ce périmètre.

## Géospatial

`RoutePlanner` encapsule les appels explicites à Nominatim et OSRM. Les URL sont injectées par configuration (`NOMINATIM_BASE_URL`, `OSRM_BASE_URL`) et ne peuvent pas être choisies par un utilisateur. Les résultats sont mis en cache par empreinte de requête, avec délais courts et dégradation honnête lorsque le fournisseur est indisponible. Les suggestions interactives reposent sur le dataset local des villes ; l’application ne fait pas d’autocomplétion client vers Nominatim. Les cartes et données dérivées doivent conserver l’attribution OpenStreetMap et respecter les politiques des fournisseurs.

```mermaid
sequenceDiagram
  participant U as Client
  participant A as RouteController
  participant C as Cache
  participant R as RoutePlanner
  participant O as OSRM
  U->>A: POST city_slugs
  A->>R: coordonnées issues de MySQL
  R->>C: lecture par empreinte
  alt cache absent
    R->>O: route driving, timeout borné
    O-->>R: distance, durée, géométrie
    R->>C: mise en cache
  end
  R-->>A: résultat ou indisponibilité
  A-->>U: JSON avec attribution
```
