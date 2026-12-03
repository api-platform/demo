import { readFileSync } from "node:fs";
import { join } from "node:path";
import { deserialize, serialize } from "node:v8";
import { createClient, RESP_TYPES } from "redis";

// Optimized images do not depend on the build: they survive deployments
const IMAGE_TTL = 90 * 24 * 3600;
const DEFAULT_TTL = 7 * 24 * 3600;
const TIMEOUT = 1000;
const IMAGE = "IMAGE";
const TAGS_HEADER = "x-next-cache-tags";

let redis;

// One client per process: Next instantiates the handler several times (incremental cache, image cache)
const getRedis = () => {
  if (!process.env.REDIS_URL) {
    return null;
  }

  if (!redis) {
    const client = createClient({
      url: process.env.REDIS_URL,
      // A cache miss is better than a request waiting for Redis: reject the commands while disconnected
      disableOfflineQueue: true,
      socket: {
        connectTimeout: TIMEOUT,
        reconnectStrategy: (retries) => Math.min(retries * 100, 5000),
      },
    });
    client.on("error", (error) => console.warn(`Next.js cache handler: ${error.message}`));
    client.connect().catch(() => {});
    redis = client.withCommandOptions({
      typeMapping: { [RESP_TYPES.BLOB_STRING]: Buffer },
      timeout: TIMEOUT,
      rejectInFlight: true,
    });
  }

  return redis;
};

const readBuildId = (serverDistDir) => {
  try {
    return readFileSync(join(serverDistDir, "..", "BUILD_ID"), "utf8").trim();
  } catch {
    return "dev";
  }
};

const getTags = (entry, ctx) => {
  const value = entry.value;
  if (value?.kind === "FETCH") {
    return [...(ctx.tags ?? []), ...(ctx.softTags ?? []), ...(value.tags ?? [])];
  }

  const header = value?.headers?.[TAGS_HEADER];

  return typeof header === "string" ? header.split(",") : [];
};

/**
 * Stores the Next.js cache in Redis, shared by all the pods and persisted across restarts.
 * Pages, routes and fetches are scoped by build: a new deployment must never serve pages rendered by the
 * previous build, which reference chunks that no longer exist.
 * Any Redis error is a cache miss.
 */
export default class CacheHandler {
  constructor(ctx) {
    const buildId = ctx.serverDistDir ? readBuildId(ctx.serverDistDir) : "dev";
    this.prefix = `next:${buildId}:`;
    this.tagsKey = `${this.prefix}tags`;
    // connect as soon as Next.js starts: commands sent before the connection is ready are misses
    getRedis();
  }

  key(key, kind) {
    return kind === IMAGE ? `next:image:${key}` : `${this.prefix}${key}`;
  }

  async get(key, ctx) {
    const client = getRedis();
    if (!client) {
      return null;
    }

    try {
      const raw = await client.get(this.key(key, ctx?.kind));
      if (!raw) {
        return null;
      }

      const entry = deserialize(raw);
      const tags = ctx?.kind === IMAGE ? [] : getTags(entry, ctx ?? {});
      if (tags.length > 0) {
        const revalidatedAt = await client.hmGet(this.tagsKey, tags);
        if (revalidatedAt.some((timestamp) => timestamp && Number(String(timestamp)) > entry.lastModified)) {
          return null;
        }
      }

      return entry;
    } catch {
      return null;
    }
  }

  async set(key, data, ctx) {
    const client = getRedis();
    if (!client) {
      return;
    }

    const isImage = data?.kind === IMAGE || ctx?.kind === IMAGE;
    const entry = { value: data, lastModified: Date.now(), cacheControl: ctx?.cacheControl };
    try {
      await client.set(this.key(key, isImage ? IMAGE : undefined), serialize(entry), {
        expiration: { type: "EX", value: isImage ? IMAGE_TTL : DEFAULT_TTL },
      });
    } catch {
      // a failed write is a future cache miss
    }
  }

  // Marks the tags as expired: entries stored before are ignored by get()
  async revalidateTag(tags) {
    const client = getRedis();
    tags = typeof tags === "string" ? [tags] : tags;
    if (!client || tags.length === 0) {
      return;
    }

    const now = Date.now();
    try {
      await client.hSet(this.tagsKey, Object.fromEntries(tags.map((tag) => [tag, now])));
      await client.expire(this.tagsKey, DEFAULT_TTL);
    } catch {
      // without Redis, there is no entry to expire
    }
  }

  resetRequestCache() {}
}
