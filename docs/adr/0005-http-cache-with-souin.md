# HTTP Cache with Souin

* Status: accepted
* Deciders: @vincentchalamon

## Context and Problem Statement

The demo application exposes public HTTP cache headers (`Cache-Control: public`) on API responses, but no cache layer actually stores and serves cached responses. Every request hits the PHP backend, even for unchanged resources. The demo needs an HTTP cache that integrates natively with FrankenPHP (Caddy) and API Platform's automatic cache invalidation, while also serving as an example for distributed deployments.

## Considered Options

**Varnish** is the traditional HTTP cache for API Platform projects. It is battle-tested and well-documented. However, it requires a separate service (reverse proxy) in front of the application, adding operational complexity. It does not integrate natively with Caddy/FrankenPHP — the two processes must be orchestrated separately, and Varnish uses its own configuration language (VCL).

**Souin** is an HTTP cache module written in Go that compiles directly into Caddy as a plugin. Since FrankenPHP is built on Caddy, Souin runs in the same process — no additional service, no network hop for cache lookups. It is RFC 7234 compliant, supports surrogate key invalidation (which API Platform uses natively via `SouinPurger`), and offers pluggable storage backends. The trade-off is that it requires a custom FrankenPHP build via `xcaddy`.

**CloudFlare / CDN** would offload caching entirely to an external provider. This works well in production but cannot be demonstrated locally, and ties the demo to a specific vendor.

## Decision Outcome

We chose **Souin** because it integrates natively with the existing FrankenPHP/Caddy stack — no extra service to manage, no network hop, and built-in support in API Platform via `api_platform.http_cache.purger.souin`. This makes the demo a realistic showcase of HTTP caching with automatic invalidation.

For storage, we use **Redis only**: a shared, persistent store that serves two purposes: distributing the cache across multiple pods in a Kubernetes deployment, and surviving process restarts so the cache is not lost on every deploy. This demonstrates a production-ready pattern for distributed projects, which is a key goal of the demo application.

A two-tier architecture with an in-memory cache local to each process (Otter, L1) in front of Redis (L2) was used first, but it cannot be invalidated across pods: Souin reads the in-memory storer first, and a purge only reaches the storers of the pod handling it (through its local Caddy admin API). After a book update, the other pods served the stale response until it expired.

The fixtures are loaded from a pod without Caddy (deployment hook and nightly cronjob), where the API Platform purger cannot reach the Souin API. Since the fixtures replace every resource, the purge listeners are removed while loading them, and the Redis database of Souin is flushed once they are loaded.

API Platform only purges the IRI of the first resource of an updated or removed item (e.g. `/admin/books/{id}`), so the other IRIs of the item (e.g. `/books/{id}`) are purged by an additional Doctrine listener.

The responses to authenticated requests (`Authorization` header) are private: the cache would keep a response per token (`Vary: Authorization`), with the token in its key, persisted in Redis.

Redis is also used by the API (data of the third-party book sources and circuit breaker state) and by the PWA
(optimized images), each in its own database (Souin uses the database 0). In Kubernetes, Redis persists its data on a
volume, so that the caches survive the restarts of its pod (cf.
[Linked Data Enrichment and Circuit Breaker](0007-linked-data-enrichment-and-circuit-breaker.md)).

The cache is compiled into all images (dev and prod) but **only activated in production** via environment variables. This keeps the developer experience unchanged while ensuring the production setup is always tested with the same binary.

The cache **only covers API responses** served by PHP: the `cache` handler sits after the Keycloak and Next.js `reverse_proxy` directives in the Caddyfile. In production, Souin served proxied Next.js responses (HTML pages and `/_next/static` chunks) from Otter and Redis with empty or truncated bodies. Next.js marks its chunks `immutable` for a year, so Cloudflare cached a truncated Turbopack runtime chunk, which broke every page of the PWA. The PWA has its own caching (immutable hashed assets cached by the CDN), and the invalidation through surrogate keys only applies to API resources.

## Links

* [Souin — HTTP cache module for Caddy](https://github.com/darkweak/souin)
* [Souin Caddy plugin documentation](https://docs.souin.io/docs/middlewares/caddy/)
* [API Platform HTTP Cache documentation](https://api-platform.com/docs/core/performance/)
* [FrankenPHP custom builds](https://frankenphp.dev/docs/compile/)
