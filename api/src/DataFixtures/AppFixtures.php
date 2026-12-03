<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\BookRepository\BookDataWarmer;
use App\DataFixtures\Story\DefaultStory;
use App\Entity\Book;
use App\EventListener\PurgeHttpCacheItemsListener;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Events;
use Doctrine\Persistence\ObjectManager;

final class AppFixtures extends Fixture
{
    private const int WARM_UP_TIME_LIMIT = 120;

    /**
     * The Doctrine listeners calling external services on each flush, removed while loading the fixtures (in their
     * own process): nobody listens to the Mercure updates, whose public representation of each book would request
     * its third-party source without any time limit, and the HTTP cache is flushed once the fixtures are loaded
     * (from a pod without the cache, where each purge fails). A listener absent from the environment is ignored.
     */
    private const array EXTERNAL_LISTENERS = [
        'api_platform.doctrine.orm.listener.mercure.publish' => [Events::onFlush, Events::postFlush],
        'api_platform.doctrine.listener.http_cache.purge' => [Events::preUpdate, Events::onFlush, Events::postFlush],
        PurgeHttpCacheItemsListener::class => [Events::onFlush, Events::postFlush],
    ];

    public function __construct(
        private readonly BookDataWarmer $bookDataWarmer,
    ) {
    }

    public function load(ObjectManager $manager): void
    {
        \assert($manager instanceof EntityManagerInterface);

        foreach (self::EXTERNAL_LISTENERS as $listener => $events) {
            $manager->getEventManager()->removeEventListener($events, $listener);
        }

        DefaultStory::load();

        // Warm the cache of the book data up in the same order as the default book collection, within a time
        // limit to keep the deployment hook short: the next loads (e.g. the nightly one) complete and refresh it.
        $this->bookDataWarmer->warmUp(
            array_column($manager->createQuery(\sprintf('SELECT b.book FROM %s b', Book::class))->getScalarResult(), 'book'),
            self::WARM_UP_TIME_LIMIT,
        );
    }
}
