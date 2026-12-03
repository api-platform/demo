<?php

declare(strict_types=1);

namespace App\BookRepository;

use Ackintosh\Ganesha\Exception\RejectedException;
use App\BookRepository\Exception\BookDataUnavailableException;
use Psr\Log\LoggerInterface;

/**
 * Caches the data of the books, and refreshes the stale entries, within a time limit.
 *
 * It paces the requests to stay under the rate limit of Open Library (1 request per second for anonymous
 * clients, a book needs up to 3 requests): exceeding it would open the circuit for every client.
 */
final readonly class BookDataWarmer
{
    public function __construct(
        private CachedBookRepository $repository,
        private LoggerInterface $logger,
        private float $minDurationPerRequestedBook = 3.0,
    ) {
    }

    /**
     * @param iterable<string> $urls
     */
    public function warmUp(iterable $urls, int $timeLimit): void
    {
        $deadline = microtime(true) + $timeLimit;
        $stats = ['hits' => 0, 'requested' => 0, 'failures' => 0];

        foreach ($urls as $url) {
            if (microtime(true) >= $deadline) {
                $this->logger->info('Book data warm-up stopped: time limit reached.');
                break;
            }

            $start = microtime(true);
            try {
                if (!$this->repository->refresh($url)) {
                    ++$stats['hits'];
                    continue;
                }
                ++$stats['requested'];
            } catch (BookDataUnavailableException $e) {
                ++$stats['failures'];
                if ($e->getPrevious() instanceof RejectedException) {
                    $this->logger->warning('Book data warm-up stopped: the circuit of the source is open.');
                    break;
                }
            }

            $remaining = $this->minDurationPerRequestedBook - (microtime(true) - $start);
            if ($remaining > 0) {
                usleep((int) ($remaining * 1_000_000));
            }
        }

        $this->logger->info('Book data warm-up: {hits} hits, {requested} requested, {failures} failures.', $stats);
    }
}
