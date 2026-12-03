<?php

declare(strict_types=1);

namespace App\BookRepository;

use Ackintosh\Ganesha\Exception\RejectedException;
use App\BookRepository\Exception\BookDataUnavailableException;
use Psr\Cache\CacheItemInterface;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireDecorated;

/**
 * Keeps the data of the third-party sources: reads never wait for a refresh, and a stale entry is kept while
 * its source is unavailable (stale-if-error). The entries never expire in Redis, its LRU eviction bounds the size.
 */
#[AsDecorator(BookRepositoryInterface::class)]
final readonly class CachedBookRepository implements BookRepositoryInterface
{
    // bump it when the shape of BookData changes
    private const string KEY_PREFIX = 'v1_';

    private const int TTL = 30 * 86400;

    private const int TTL_JITTER = 7 * 86400;

    private const int NOT_FOUND_TTL = 86400;

    public function __construct(
        #[AutowireDecorated]
        private BookRepositoryInterface $decorated,
        #[Autowire(service: 'cache.book_data')]
        private CacheItemPoolInterface $bookDataCache,
    ) {
    }

    /**
     * Returns the cached data whatever its age, and only requests the source on a cache miss.
     */
    public function find(string $url): ?BookData
    {
        $item = $this->getItem($url);
        if ($item->isHit()) {
            return $item->get()['data'];
        }

        return $this->save($item, $this->decorated->find($url));
    }

    public function isCached(string $url): bool
    {
        return $this->getItem($url)->isHit();
    }

    /**
     * Requests the source again once the entry is stale, keeping the stale entry if the source is unavailable.
     *
     * @return bool whether the source was requested
     *
     * @throws BookDataUnavailableException if the source is unavailable and there is no stale entry
     */
    public function refresh(string $url): bool
    {
        $item = $this->getItem($url);
        if ($item->isHit() && $item->get()['refreshAt'] > time()) {
            return false;
        }

        try {
            $this->save($item, $this->decorated->find($url));
        } catch (BookDataUnavailableException $bookDataUnavailableException) {
            // an open circuit is reported, for the warmer to stop: the source was not even requested
            if (!$item->isHit() || $bookDataUnavailableException->getPrevious() instanceof RejectedException) {
                throw $bookDataUnavailableException;
            }
        }

        return true;
    }

    /**
     * Caches data already read from the source, e.g. a search result.
     */
    public function warm(BookData $data): void
    {
        $this->save($this->getItem($data->url), $data);
    }

    private function getItem(string $url): CacheItemInterface
    {
        return $this->bookDataCache->getItem(self::KEY_PREFIX . hash('xxh128', $url));
    }

    private function save(CacheItemInterface $item, ?BookData $data): ?BookData
    {
        // the jitter spreads the refreshes of entries cached at the same time over several nights
        $ttl = $data instanceof BookData ? self::TTL + random_int(0, self::TTL_JITTER) : self::NOT_FOUND_TTL;
        // find() never refreshes and the warmer only refreshes the stored books: an unknown url must expire
        $item->expiresAfter($data instanceof BookData ? null : self::NOT_FOUND_TTL);
        $this->bookDataCache->save($item->set(['data' => $data, 'refreshAt' => time() + $ttl]));

        return $data;
    }
}
