<?php

declare(strict_types=1);

namespace App\Tests\Api;

use ApiPlatform\Test\ApiTestCase;
use ApiPlatform\Test\Client;
use App\DataFixtures\Factory\BookFactory;
use App\DataFixtures\Factory\ReviewFactory;
use App\Enum\BookCondition;
use App\Tests\Api\Mock\OpenLibraryMock;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\FactoryCollection;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class BookTest extends ApiTestCase
{
    use Factories;
    use ResetDatabase;

    private Client $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
    }

    #[Test]
    #[DataProvider(methodName: 'getUrls')]
    public function asAnonymousICanGetACollectionOfBooks(FactoryCollection $factory, string $url, int $hydraTotalItems): void
    {
        // Cannot use Factory as data provider because BookFactory has a service dependency
        $factory->create();

        $response = $this->client->request('GET', $url);

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('content-type', 'application/ld+json');
        self::assertEquals('<https://localhost:443/.well-known/mercure>; rel="mercure"', $response->getHeaders()['link'][1]);
        self::assertJsonContains([
            'totalItems' => $hydraTotalItems,
        ]);
        self::assertCount(min($hydraTotalItems, 30), $response->toArray()['member']);
        self::assertMatchesJsonSchema(file_get_contents(__DIR__ . '/schemas/Book/collection.json'));
    }

    public static function getUrls(): iterable
    {
        yield 'all books' => [
            BookFactory::new()->many(35),
            '/books',
            35,
        ];
        yield 'books filtered by title' => [
            BookFactory::new()->sequence(static function () {
                yield ['title' => 'Hyperion'];
                foreach (range(1, 10) as $i) {
                    yield [];
                }
            }),
            '/books?title=yperio',
            1,
        ];
        yield 'books filtered by author' => [
            BookFactory::new()->sequence(static function () {
                yield ['author' => 'Dan Simmons'];
                foreach (range(1, 10) as $i) {
                    yield [];
                }
            }),
            '/books?author=simmons',
            1,
        ];
        yield 'books filtered by condition' => [
            BookFactory::new()->sequence(static function () {
                foreach (range(1, 100) as $i) {
                    // 33% of books are damaged
                    yield ['condition' => 0 !== $i % 3 ? BookCondition::NewCondition : BookCondition::DamagedCondition];
                }
            }),
            '/books?condition=' . BookCondition::DamagedCondition->value,
            33,
        ];
    }

    #[Test]
    public function iCanGetACollectionOfBooksOrderedByTitle(): void
    {
        BookFactory::createOne(['title' => 'Hyperion']);
        BookFactory::createOne(['title' => 'The Wandering Earth']);
        BookFactory::createOne(['title' => 'Ball Lightning']);

        $response = $this->client->request('GET', '/books?order[title]=asc');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('content-type', 'application/ld+json');
        self::assertEquals('<https://localhost:443/.well-known/mercure>; rel="mercure"', $response->getHeaders()['link'][1]);
        self::assertEquals('Ball Lightning', $response->toArray()['member'][0]['title']);
        self::assertEquals('Hyperion', $response->toArray()['member'][1]['title']);
        self::assertEquals('The Wandering Earth', $response->toArray()['member'][2]['title']);
        self::assertMatchesJsonSchema(file_get_contents(__DIR__ . '/schemas/Book/collection.json'));
    }

    #[Test]
    public function asAnonymousICannotGetAnInvalidBook(): void
    {
        BookFactory::createOne();

        $this->client->request('GET', '/books/invalid');

        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    #[Test]
    public function asAnonymousICanGetABook(): void
    {
        $book = BookFactory::createOne();
        ReviewFactory::createOne(['rating' => 1, 'book' => $book]);
        ReviewFactory::createOne(['rating' => 2, 'book' => $book]);
        ReviewFactory::createOne(['rating' => 3, 'book' => $book]);
        ReviewFactory::createOne(['rating' => 4, 'book' => $book]);
        ReviewFactory::createOne(['rating' => 5, 'book' => $book]);

        $response = $this->client->request('GET', '/books/' . $book->getId());

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('content-type', 'application/ld+json');
        self::assertEquals('<https://localhost:443/.well-known/mercure>; rel="mercure"', $response->getHeaders(false)['link'][1]);
        self::assertJsonContains([
            '@id' => '/books/' . $book->getId(),
            'book' => $book->book,
            'condition' => $book->condition->value,
            'title' => $book->title,
            'author' => $book->author,
            'reviews' => '/books/' . $book->getId() . '/reviews',
            'rating' => 3,
        ]);
        self::assertMatchesJsonSchema(file_get_contents(__DIR__ . '/schemas/Book/item.json'));
    }

    #[Test]
    public function asAnonymousICanGetABookWithTheDataOfItsSource(): void
    {
        $book = BookFactory::createOne(['book' => 'https://openlibrary.org/books/OL2055137M.json']);

        $this->client->request('GET', '/books/' . $book->getId());

        self::assertResponseIsSuccessful();
        self::assertJsonContains([
            '@id' => '/books/' . $book->getId(),
            // the negative identifier of a missing cover is skipped
            'image' => 'https://covers.openlibrary.org/b/id/8303191-L.jpg',
            // the edition has no description, it is read from the work
            'description' => 'On the world called Hyperion, beyond the reach of galactic law, waits a creature called the Shrike.',
            'datePublished' => '1990',
        ]);
        self::assertMatchesJsonSchema(file_get_contents(__DIR__ . '/schemas/Book/item.json'));
    }

    #[Test]
    public function asAnonymousICanGetABookWhoseSourceIsUnavailable(): void
    {
        $book = BookFactory::createOne(['book' => OpenLibraryMock::UNAVAILABLE_URL]);

        $response = $this->client->request('GET', '/books/' . $book->getId());

        self::assertResponseIsSuccessful();
        self::assertArrayNotHasKey('image', $response->toArray());
        self::assertArrayNotHasKey('description', $response->toArray());
        self::assertArrayNotHasKey('datePublished', $response->toArray());
        self::assertMatchesJsonSchema(file_get_contents(__DIR__ . '/schemas/Book/item.json'));
    }
}
