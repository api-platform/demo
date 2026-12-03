<?php

declare(strict_types=1);

namespace App\BookRepository;

use Ackintosh\Ganesha\Exception\RejectedException;
use App\BookRepository\Exception\BookDataUnavailableException;
use Symfony\Contracts\HttpClient\Exception\DecodingExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class GutendexBookRepository implements RestrictedBookRepositoryInterface
{
    private const string BASE_URL = 'https://gutendex.com';

    public function __construct(
        private HttpClientInterface $gutendexClient,
    ) {
    }

    public function supports(string $url): bool
    {
        return str_starts_with($url, self::BASE_URL . '/');
    }

    public function find(string $url): ?BookData
    {
        $data = $this->get($url);

        // e.g. the book list: not a book
        return \is_string($data['title'] ?? null) ? $this->createBookData($url, $data) : null;
    }

    /**
     * @return list<BookData>
     */
    public function search(string $query): array
    {
        $data = $this->get(self::BASE_URL . '/books/?' . http_build_query(['search' => $query]));

        return array_values(array_map(
            fn (array $book): BookData => $this->createBookData(\sprintf('%s/books/%d.json', self::BASE_URL, $book['id']), $book),
            array_filter($data['results'] ?? [], static fn (array $book): bool => isset($book['id']) && \is_string($book['title'] ?? null)),
        ));
    }

    /**
     * @param array<string, mixed> $data
     */
    private function createBookData(string $url, array $data): BookData
    {
        return new BookData(
            url: $url,
            title: $data['title'],
            author: $data['authors'][0]['name'] ?? null,
            image: $data['formats']['image/jpeg'] ?? null,
            description: $data['summaries'][0] ?? null,
        );
    }

    /**
     * @return array<string, mixed>|null null if the resource does not exist
     */
    private function get(string $url): ?array
    {
        try {
            $response = $this->gutendexClient->request('GET', $url, ['headers' => ['Accept' => 'application/json']]);
            $statusCode = $response->getStatusCode();
            if (\in_array($statusCode, [408, 429], true) || $statusCode >= 500) {
                throw new BookDataUnavailableException($url);
            }

            return 200 === $statusCode ? $response->toArray() : null;
        } catch (TransportExceptionInterface|DecodingExceptionInterface|RejectedException $e) {
            throw new BookDataUnavailableException($url, $e);
        }
    }
}
