<?php

declare(strict_types=1);

namespace App\CircuitBreaker;

use Ackintosh\Ganesha;
use Ackintosh\Ganesha\Builder;
use Ackintosh\Ganesha\Storage\Adapter\Redis;
use Psr\Log\LoggerInterface;

/**
 * Circuit breaker of the third-party book sources, its state is shared across php pods through Redis.
 *
 * The circuit opens when half of the requests of the last minute failed (with 3 requests at least),
 * then lets a request through after 30 seconds to check whether the source is back.
 * If Redis is unavailable, the circuit stays closed: Ganesha converts the Redis errors into
 * StorageException, which it treats as "available".
 */
final class GaneshaFactory
{
    public static function create(\Redis $redis, LoggerInterface $logger): Ganesha
    {
        $ganesha = Builder::withRateStrategy()
            ->adapter(new Redis($redis))
            ->timeWindow(60)
            ->failureRateThreshold(50)
            ->minimumRequests(3)
            ->intervalToHalfOpen(30)
            ->build()
        ;

        $ganesha->subscribe(static function (string $event, string $service, string $message) use ($logger): void {
            $logger->warning('Circuit breaker event "{event}" on {service}: {message}', [
                'event' => $event,
                'service' => $service,
                'message' => $message,
            ]);
        });

        return $ganesha;
    }
}
