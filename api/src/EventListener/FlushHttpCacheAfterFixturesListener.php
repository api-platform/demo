<?php

declare(strict_types=1);

namespace App\EventListener;

use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\Console\Event\ConsoleTerminateEvent;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Flushes the HTTP cache (Souin) once the fixtures are loaded: they replace every resource, so each cached response
 * is stale (e.g. books listed with identifiers that no longer exist).
 *
 * The fixtures are loaded from a pod without Caddy (deployment hook, nightly cronjob), so the API Platform purger
 * cannot reach the Souin API: the Redis database of Souin, shared by the php pods, is flushed instead.
 */
#[AsEventListener(event: ConsoleEvents::TERMINATE)]
final readonly class FlushHttpCacheAfterFixturesListener
{
    public function __construct(
        #[Autowire(service: 'app.http_cache.redis')]
        private \Redis $redis,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(ConsoleTerminateEvent $event): void
    {
        if ('doctrine:fixtures:load' !== $event->getCommand()?->getName() || Command::SUCCESS !== $event->getExitCode()) {
            return;
        }

        try {
            $this->redis->flushDB();
            $this->logger->info('HTTP cache flushed after loading the fixtures.');
        } catch (\Exception $exception) {
            $this->logger->warning('Failed to flush the HTTP cache: {message}', [
                'message' => $exception->getMessage(),
                'exception' => $exception,
            ]);
        }
    }
}
