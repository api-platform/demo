<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Serializer\BookDataBudget;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Adjusts what the HTTP cache (Souin) keeps, after the cache headers of API Platform.
 */
#[AsEventListener(event: KernelEvents::RESPONSE, priority: -100)]
final readonly class SharedCacheListener
{
    // long enough to absorb a burst of requests, short enough to complete the books soon
    private const int INCOMPLETE_MAX_AGE = 60;

    public function __construct(
        private BookDataBudget $bookDataBudget,
    ) {
    }

    public function __invoke(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $response = $event->getResponse();

        // an authenticated response is for its user only: the shared cache would keep it (and the token, in its key)
        if ($event->getRequest()->headers->has('Authorization')) {
            $response->setPrivate();

            return;
        }

        if ($this->bookDataBudget->isIncomplete()) {
            $response->setSharedMaxAge(self::INCOMPLETE_MAX_AGE);
        }
    }
}
