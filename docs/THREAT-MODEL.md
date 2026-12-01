# MADAR threat model (STRIDE)

This is an implementation-based model for the current Symfony/MySQL application. It is not a compliance claim, penetration test, or production security sign-off.

## Scope

Actors are anonymous clients, authenticated passengers/drivers, ROLE_ADMIN users, public/demo users, the MADAR app, MySQL, local cache/rate-limit storage, the reverse proxy, and configured Nominatim/OSRM providers.

Assets are identities, password hashes, sessions, CSRF tokens and roles; trips, stops, segment capacity, bookings, simulated payments/refunds, idempotency records, reviews, notifications and audit events; provider queries/results; configuration/secrets; and API/database availability.

## Trust boundaries and flow

~~~mermaid
flowchart LR
    U[Browser / API client] -->|HTTP(S), session cookie, CSRF header| P[Proxy / PHP app]
    P -->|access control, CSRF, rate limit, validation| C[Controllers / services]
    C -->|parameterized SQL, transactions, row locks| DB[(MySQL)]
    C -->|local cache and limiter state| L[(Local app storage)]
    C -->|configured URL, bounded query/coordinates| G[Nominatim / OSRM]
    G -->|untrusted response data| C
    A[ROLE_ADMIN] -->|broader reads and moderation| P
    D[Public demo] -. known credentials / shared demo data .-> U
~~~

Boundaries are client-to-app, app-to-MySQL, app-to-local-storage, and app-to-provider. Production Compose terminates TLS at Caddy; local Compose exposes the demo over HTTP.

## STRIDE

| Threat | MADAR scenario | Mitigation and evidence | Residual risk |
|---|---|---|---|
| Spoofing | Credential guessing, stolen session, seeded demo accounts | Symfony password hasher; HttpOnly, SameSite=Lax, and appropriate Secure session cookie (framework.yaml, security.yaml); IP-based mutation limit. | Known demo passwords are intentional. IP-only throttling is weak behind bad proxy configuration and lacks account-level abuse controls. Use unique credentials, HTTPS, trusted proxies, and shared/identity-aware throttling in production. |
| Tampering | Overbooking, booking replay, forged mutation, altered provider response | BookingService::book() locks the trip and segments in a MySQL transaction, checks every segment, writes booking/segments/payment atomically, and binds an idempotency key to a request hash. ApiCsrfSubscriber protects authenticated non-read API mutations. RoutePlanner validates provider shape/ranges. | Depends on MySQL transaction/lock behavior and deployment health. Simulated payment is not payment authorization; response validation does not prove provider authenticity. |
| Repudiation | User disputes booking/cancellation; admin disputes moderation | Booking create/replay/cancel and admin actions call AuditEventLogger; observed metadata does not contain payment secrets. | Audit data is in the same DB, not immutable or independently monitored. Retention, alerting, and tamper-evident export are not established. |
| Information disclosure | IDOR on another booking; admin data exposure | Booking listing is passenger-scoped; preview/cancel compare passenger_id; booking routes require ROLE_USER; admin routes require ROLE_ADMIN; SQL is parameterized. | Authorization is endpoint-specific and must be repeated for new resources. Admin endpoints intentionally expose broad operational data, including emails, to admins. |
| Denial of service | Mutation flood, expensive geo calls, popular-trip lock contention | Symfony token bucket: 120/minute per hashed client IP; geo query max 160 chars, route 2–10 points, HTTP time/max-duration limits, and caching. | Limiter state is local, so replicas diverge and restarts reset it. Public GETs are not covered. Use shared atomic storage, endpoint/account quotas, and egress controls. |
| Elevation of privilege | Normal user invokes admin action or changes an object ID | security.yaml protects admin paths; AdminController has IsGranted(ROLE_ADMIN); booking ownership is checked in the service, not trusted from input. | This does not prove every current/future endpoint is covered. Keep authorization at each resource operation and add negative role/object tests. |

## High-risk implementation details

### Inventory and object authorization

Booking inventory is server-side: the service locks the trip and selected segment rows, counts only confirmed/completed reservations, validates the full portion, and commits booking segments and simulated payment together. It rejects invalid portions, quantities above eight, expired/non-scheduled trips, and driver self-booking. Idempotency rows serialize retries per user/operation/key and reject a changed request hash.

Booking reads and cancellation compare the authenticated user ID with passenger_id; a caller-supplied booking ID is not enough to access another passenger’s booking. This protection applies to the implemented path, not future writes or manual DB changes. Existing tests/scripts cover selected booking, authorization, idempotency, and concurrency behavior; they are not exhaustive security verification.

### CSRF and sessions

Authenticated non-GET/HEAD/OPTIONS requests under /api/ require Symfony’s api token in X-CSRF-Token. Public login, registration, and geo requests are outside this authenticated-session guard. Cookie flags and disabled HTTP method override reduce common browser attack paths. This does not replace HTTPS, origin policy, or safe proxy configuration; new state-changing routes need equivalent protection.

### External provider SSRF

RoutePlanner calls only NOMINATIM_BASE_URL and OSRM_BASE_URL; user input is a bounded search string or numeric coordinates, not a URL. Timeouts and response validation are present. docker/entrypoint.sh rejects the documented public demo endpoints in production unless insecure defaults are explicitly allowed.

The base URLs remain configuration trust anchors. There is no general egress allowlist, DNS-rebinding defense, certificate pinning, or provider authentication here. Restrict egress and configuration permissions and use approved providers.

### Demo secrets, public demo, and limiter storage

compose.yaml intentionally enables APP_ENV=demo, MADAR_ALLOW_INSECURE_DEFAULTS=1, local DB credentials, and seeded known-password accounts, including an administrator. The seed refuses non-demo environments; production startup rejects placeholder secrets unless the insecure override is set. This is disposable local-demo behavior only: a public demo can expose shared data, consume resources, and make seeded identities a target. Never put real personal, payment, or production data there.

The configured limiter keys on getClientIp() and uses default local cache/storage. In the delivered Compose profile it is per-container; multi-replica deployments need shared Redis/database-backed state plus correct trusted-proxy handling.

## Evidence boundary

Claims above are limited to the named source files and existing repository tests/scripts. TLS/HSTS and cookie flags were exercised only in a local disposable Caddy smoke test. No claim is made that external providers, public DNS/TLS, secret rotation, multi-replica behavior, production observability, or every authorization path has been independently verified.
