<?php

declare(strict_types=1);

namespace App\Tests\BookRepository;

use App\BookRepository\BookData;
use App\BookRepository\Exception\BookDataUnavailableException;
use App\BookRepository\GutendexBookRepository;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;

final class GutendexBookRepositoryTest extends TestCase
{
    private const array BOOK = [
        'id' => 31547,
        'title' => 'Youth',
        'authors' => [['name' => 'Asimov, Isaac']],
        'summaries' => ['A short story.'],
        'formats' => ['image/jpeg' => 'https://www.gutenberg.org/cache/epub/31547/pg31547.cover.medium.jpg'],
    ];

    #[Test]
    public function itSupportsGutendexUrlsOnly(): void
    {
        $repository = new GutendexBookRepository(new MockHttpClient());

        self::assertTrue($repository->supports('https://gutendex.com/books/31547.json'));
        self::assertFalse($repository->supports('https://gutendex.com.example.com/books/31547.json'));
        self::assertFalse($repository->supports('https://openlibrary.org/books/OL2055137M.json'));
    }

    #[Test]
    public function itReadsTheDataOfTheBook(): void
    {
        $repository = new GutendexBookRepository(new MockHttpClient(new JsonMockResponse(self::BOOK)));

        self::assertEquals(
            new BookData('https://gutendex.com/books/31547.json', 'Youth', 'Asimov, Isaac', 'https://www.gutenberg.org/cache/epub/31547/pg31547.cover.medium.jpg', 'A short story.'),
            $repository->find('https://gutendex.com/books/31547.json'),
        );
    }

    #[Test]
    public function itReturnsNullForAnUnknownBook(): void
    {
        $repository = new GutendexBookRepository(new MockHttpClient(new JsonMockResponse(['detail' => 'Not found.'], ['http_code' => 404])));

        self::assertNull($repository->find('https://gutendex.com/books/31547.json'));
    }

    #[Test]
    public function itReturnsNullForAResourceWhichIsNotABook(): void
    {
        $repository = new GutendexBookRepository(new MockHttpClient(new JsonMockResponse(['count' => 1, 'results' => [self::BOOK]])));

        self::assertNull($repository->find('https://gutendex.com/books/'));
    }

    #[Test]
    public function itSearchesBooks(): void
    {
        $client = new MockHttpClient(new JsonMockResponse(['count' => 1, 'results' => [self::BOOK]]));
        $repository = new GutendexBookRepository($client);

        self::assertEquals(
            [new BookData('https://gutendex.com/books/31547.json', 'Youth', 'Asimov, Isaac', 'https://www.gutenberg.org/cache/epub/31547/pg31547.cover.medium.jpg', 'A short story.')],
            $repository->search('Isaac Asimov'),
        );
        self::assertSame(1, $client->getRequestsCount());
    }

    #[Test]
    public function itThrowsAnExceptionWhenTheSourceIsUnavailable(): void
    {
        $repository = new GutendexBookRepository(new MockHttpClient(new MockResponse('', ['http_code' => 502])));

        $this->expectException(BookDataUnavailableException::class);

        $repository->search('Asimov');
    }
}
