<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\BookRepository\BookDataWarmer;
use App\DataFixtures\Story\DefaultStory;
use App\Entity\Book;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Events;
use Doctrine\Persistence\ObjectManager;

final class AppFixtures extends Fixture
{
    private const int WARM_UP_TIME_LIMIT = 120;

    public function __construct(
        private readonly BookDataWarmer $bookDataWarmer,
    ) {
    }

    public function load(ObjectManager $manager): void
    {
        \assert($manager instanceof EntityManagerInterface);

        // The Mercure listener serializes each flushed book with its public representation, which would request
        // the third-party sources on each flush, without any time limit (and nobody listens to these updates).
        $manager->getEventManager()->removeEventListener(
            [Events::onFlush, Events::postFlush],
            'api_platform.doctrine.orm.listener.mercure.publish',
        );

        DefaultStory::load();

        // Warm the cache of the book data up in the same order as the default book collection, within a time
        // limit to keep the deployment hook short: the next loads (e.g. the nightly one) complete and refresh it.
        $this->bookDataWarmer->warmUp(
            array_column($manager->createQuery(\sprintf('SELECT b.book FROM %s b', Book::class))->getScalarResult(), 'book'),
            self::WARM_UP_TIME_LIMIT,
        );
    }
}
