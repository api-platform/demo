<?php

declare(strict_types=1);

namespace App\BookRepository\Exception;

use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

/**
 * The third-party source of a book cannot be reached: rate limit, server error, network error or open circuit.
 */
final class BookDataUnavailableException extends ServiceUnavailableHttpException
{
    private const int RETRY_AFTER = 30;

    public function __construct(string $url, ?\Throwable $previous = null)
    {
        parent::__construct(self::RETRY_AFTER, \sprintf('The book data source is unavailable: %s', $url), $previous);
    }
}
