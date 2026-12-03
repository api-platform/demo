# Linked Data Enrichment and Circuit Breaker

* Status: accepted
* Deciders: @vincentchalamon

## Context and Problem Statement

A Book links to a third-party resource (Open Library or Gutendex) through its `book` property: the demo shows Linked
Data, so it does not copy the data of this resource, apart from the title and the author used to filter the books
(cf. [Book Fields](0000-book-fields.md)). The PWA used to request Open Library from the browser for each book to
display its cover, description and publication date.

Open Library is often slow or unavailable (refused connections, rate limit at 1 request per second for anonymous
clients). The book pages then stayed on loading skeletons, and creating a book from the admin failed with a 500 error,
or with a misleading validation error on a rate limit. How to show the data of the third-party resources reliably,
without storing them in the database?

## Considered Options

**Storing the data in the database** would make the reads independent from the sources, but would copy the
third-party data, which is what Linked Data avoids, and the copy would never be refreshed.

**A state provider** could enrich the books returned by the API, but it would not cover the books embedded in the
bookmarks, nor the Mercure updates. **An output DTO** would cover them, but would require rewriting the admin, the MCP
tools, GraphQL and the Mercure updates.

**A normalizer** enriches non-persisted properties (`image`, `description`, `datePublished`) of the public
representations, wherever a book is serialized: REST, embedded in the bookmarks, MCP and Mercure. It follows the
pattern of the existing `rating` property.

To protect the API from the failures of the sources, a **cache** avoids most requests, and a **circuit breaker** stops
requesting a failing source for a while, instead of making every request wait for a 15 seconds timeout.

## Decision Outcome

The API reads the data of the sources and a **normalizer** enriches the public representations of a book. Nothing is
stored in the database.

The data of the sources is cached in **Redis**, shared by the php pods:

* the reads only request a source on a cache miss, and never wait for a refresh;
* the entries are refreshed after 30 days (plus a random delay, to spread the refreshes), and a stale entry is kept
  while its source is unavailable (stale-if-error);
* the cache is warmed up when a book appears: on its creation (the validation requests the source), on an admin
  search (the search results already hold the data), and on the fixtures load. The fixtures load, which runs on each
  deployment and every night, warms up the missing entries and refreshes the stale ones within a time limit, paced to
  stay under the rate limit of Open Library.

A **circuit breaker** ([Ganesha](https://github.com/ackintosh/ganesha)) protects the requests to the sources. Its
state is stored in Redis too, so that the php pods share it. The circuit of a source opens when half of its requests
failed over the last minute (5xx, 429, network errors), and lets a request through after 30 seconds.

When a source is unavailable:

* a **read** is degraded: the book is served without the data of its source;
* a **write** fails with a **503** error and a `Retry-After` header, instead of a misleading validation error.

A page of books absent from the cache would request the sources book after book, beyond the timeout of the HTTP cache
(Souin answered 504 errors). A request spends at most **4 seconds** requesting the sources: beyond it, the remaining
books are only enriched from the cache. An incomplete or degraded response is kept 60 seconds by the HTTP cache instead
of an hour, so that it is completed soon. The requests of a book (up to 3) share a 15 seconds timeout, and the timeout
of the HTTP cache (30 seconds) is above the longest enrichment of a request, so that the API answers instead.

The PWA displays the data of the API, and its optimized images are cached in Redis too, shared by the pwa pods.

Redis is **persistent** in Kubernetes (append-only file on a persistent volume): the cache and the circuit breaker
state survive the restarts of its pod. If Redis is unavailable, the API and the PWA work without cache.

## Links

* [Book Fields ADR](0000-book-fields.md)
* [HTTP Cache with Souin ADR](0005-http-cache-with-souin.md)
* [Ganesha](https://github.com/ackintosh/ganesha)
* [Open Library API](https://openlibrary.org/developers/api)
* [Next.js cache handler](https://nextjs.org/docs/app/api-reference/config/next-config-js/incrementalCacheHandlerPath)
