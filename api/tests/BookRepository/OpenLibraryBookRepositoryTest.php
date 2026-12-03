<?php

declare(strict_types=1);

namespace App\Tests\BookRepository;

use Ackintosh\Ganesha\Exception\RejectedException;
use App\BookRepository\BookData;
use App\BookRepository\Exception\BookDataUnavailableException;
use App\BookRepository\OpenLibraryBookRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

final class OpenLibraryBookRepositoryTest extends TestCase
{
    private const string URL = 'https://openlibrary.org/books/OL2055137M.json';

    #[Test]
    public function itSupportsOpenLibraryUrlsOnly(): void
    {
        $repository = new OpenLibraryBookRepository(new MockHttpClient());

        self::assertTrue($repository->supports(self::URL));
        self::assertFalse($repository->supports('https://openlibrary.org.example.com/books/OL2055137M.json'));
        self::assertFalse($repository->supports('https://gutendex.com/books/31547.json'));
    }

    #[Test]
    public function itReadsTheDataOfTheEdition(): void
    {
        $repository = new OpenLibraryBookRepository(new MockHttpClient([
            new JsonMockResponse([
                'title' => 'Hyperion',
                'publish_date' => '1990',
                'covers' => [8303191],
                'description' => '<p>A <b>novel</b>.</p>',
                'authors' => [['key' => '/authors/OL235668A']],
                'works' => [['key' => '/works/OL1963268W']],
            ]),
            new JsonMockResponse(['name' => 'Dan Simmons']),
        ]));

        self::assertEquals(
            new BookData(self::URL, 'Hyperion', 'Dan Simmons', 'https://covers.openlibrary.org/b/id/8303191-L.jpg', 'A novel.', '1990'),
            $repository->find(self::URL),
        );
    }

    #[Test]
    public function itReadsTheMissingDataFromTheWork(): void
    {
        $requestedUrls = [];
        $repository = new OpenLibraryBookRepository(new MockHttpClient(static function (string $method, string $url) use (&$requestedUrls): ResponseInterface {
            $requestedUrls[] = $url;

            return new JsonMockResponse(match ($url) {
                self::URL => ['title' => 'Hyperion', 'covers' => [-1], 'works' => [['key' => '/works/OL1963268W']]],
                'https://openlibrary.org/works/OL1963268W.json' => ['covers' => [-1, 8303191], 'description' => ['type' => '/type/text', 'value' => 'A novel.']],
            });
        }));

        self::assertEquals(
            new BookData(self::URL, 'Hyperion', null, 'https://covers.openlibrary.org/b/id/8303191-L.jpg', 'A novel.'),
            $repository->find(self::URL),
        );
        // absolute URLs: the circuit breaker names its service after the host of the URL
        self::assertSame([self::URL, 'https://openlibrary.org/works/OL1963268W.json'], $requestedUrls);
    }

    #[Test]
    public function itSharesTheTimeoutOfOneRequestBetweenTheRequestsOfABook(): void
    {
        $maxDurations = [];
        $repository = new OpenLibraryBookRepository(new MockHttpClient(static function (string $method, string $url, array $options) use (&$maxDurations): ResponseInterface {
            $maxDurations[] = $options['max_duration'];

            return new JsonMockResponse(self::URL === $url ? ['title' => 'Hyperion', 'authors' => [['key' => '/authors/OL235668A']]] : ['name' => 'Dan Simmons']);
        }));

        $repository->find(self::URL);

        self::assertCount(2, $maxDurations);
        self::assertLessThanOrEqual(15.0, $maxDurations[0]);
        self::assertLessThan($maxDurations[0], $maxDurations[1]);
    }

    #[Test]
    public function itReturnsNullForAnUnknownBook(): void
    {
        $repository = new OpenLibraryBookRepository(new MockHttpClient(new JsonMockResponse(['error' => 'notfound'], ['http_code' => 404])));

        self::assertNull($repository->find(self::URL));
    }

    #[Test]
    public function itReturnsNullForAResourceWhichIsNotAnEdition(): void
    {
        $repository = new OpenLibraryBookRepository(new MockHttpClient(new JsonMockResponse(['key' => '/authors/OL235668A', 'name' => 'Dan Simmons'])));

        self::assertNull($repository->find('https://openlibrary.org/authors/OL235668A.json'));
    }

    #[Test]
    #[DataProvider(methodName: 'getUnavailableResponses')]
    public function itThrowsAnExceptionWhenTheSourceIsUnavailable(MockResponse $response): void
    {
        $repository = new OpenLibraryBookRepository(new MockHttpClient($response));

        $this->expectException(BookDataUnavailableException::class);

        $repository->find(self::URL);
    }

    public static function getUnavailableResponses(): iterable
    {
        yield 'request timeout' => [new MockResponse('', ['http_code' => 408])];
        yield 'rate limit' => [new MockResponse('', ['http_code' => 429])];
        yield 'server error' => [new MockResponse('', ['http_code' => 503])];
        yield 'network error' => [new MockResponse('', ['error' => 'Connection refused'])];
        yield 'not JSON' => [new MockResponse('<html>Maintenance</html>')];
    }

    #[Test]
    public function itThrowsAnExceptionWhenTheAuthorIsUnavailable(): void
    {
        $repository = new OpenLibraryBookRepository(new MockHttpClient([
            new JsonMockResponse(['title' => 'Hyperion', 'authors' => [['key' => '/authors/OL235668A']]]),
            new MockResponse('', ['http_code' => 429]),
        ]));

        $this->expectException(BookDataUnavailableException::class);

        $repository->find(self::URL);
    }

    #[Test]
    public function itThrowsAnExceptionWhenTheCircuitIsOpen(): void
    {
        $client = $this->createStub(HttpClientInterface::class);
        $client->method('request')->willThrowException(RejectedException::withServiceName('openlibrary.org'));
        $repository = new OpenLibraryBookRepository($client);

        try {
            $repository->find(self::URL);
            self::fail('An exception should have been thrown.');
        } catch (BookDataUnavailableException $bookDataUnavailableException) {
            self::assertInstanceOf(RejectedException::class, $bookDataUnavailableException->getPrevious());
            self::assertSame(['Retry-After' => 30], $bookDataUnavailableException->getHeaders());
        }
    }
}
