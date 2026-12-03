<?php

declare(strict_types=1);

namespace App\Serializer;

use Symfony\Contracts\Service\ResetInterface;

/**
 * Bounds the time a request spends requesting the third-party sources of its books, from its first book on:
 * beyond it, the books are only enriched from the cache, and the response is incomplete. A page of books absent
 * from the cache would otherwise request the sources book after book, beyond the timeout of the HTTP cache.
 */
final class BookDataBudget implements ResetInterface
{
    private ?float $startedAt = null;

    private bool $incomplete = false;

    public function __construct(
        private readonly float $seconds = 4.0,
    ) {
    }

    public function isExhausted(): bool
    {
        $this->startedAt ??= microtime(true);

        return microtime(true) - $this->startedAt >= $this->seconds;
    }

    public function markIncomplete(): void
    {
        $this->incomplete = true;
    }

    public function isIncomplete(): bool
    {
        return $this->incomplete;
    }

    public function reset(): void
    {
        $this->startedAt = null;
        $this->incomplete = false;
    }
}
