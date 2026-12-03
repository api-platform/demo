<?php

declare(strict_types=1);

namespace App\BookRepository;

use Ackintosh\Ganesha\Exception\RejectedException;
use App\BookRepository\Exception\BookDataUnavailableException;
use Symfony\Contracts\HttpClient\Exception\DecodingExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class OpenLibraryBookRepository implements RestrictedBookRepositoryInterface
{
    private const string BASE_URL = 'https://openlibrary.org';

    // a book needs up to 3 requests: they share the timeout of one, to stay below the timeout of the HTTP cache
    private const float MAX_DURATION = 15.0;

    public function __construct(
        private HttpClientInterface $openLibraryClient,
    ) {
    }

    public function supports(string $url): bool
    {
        return str_starts_with($url, self::BASE_URL . '/');
    }

    public function find(string $url): ?BookData
    {
        $deadline = microtime(true) + self::MAX_DURATION;
        $edition = $this->get($url, $deadline);
        // e.g. an author or a work url: not an edition
        if (!\is_string($edition['title'] ?? null)) {
            return null;
        }

        $author = null;
        if (isset($edition['authors'][0]['key'])) {
            $author = $this->get(self::BASE_URL . $edition['authors'][0]['key'] . '.json', $deadline)['name'] ?? null;
        }

        $image = $this->getCover($edition);
        $description = $this->getDescription($edition);

        // the edition often lacks the description or the cover, which are then set on the work
        if ((null === $image || null === $description) && isset($edition['works'][0]['key'])) {
            $work = $this->get(self::BASE_URL . $edition['works'][0]['key'] . '.json', $deadline) ?? [];
            $image ??= $this->getCover($work);
            $description ??= $this->getDescription($work);
        }

        return new BookData(
            url: $url,
            title: $edition['title'],
            author: $author,
            image: $image,
            description: $description,
            datePublished: $edition['publish_date'] ?? null,
        );
    }

    /**
     * The requests use absolute URLs: the circuit breaker names its service after the host of the URL,
     * before the scoped client resolves its base URI.
     *
     * @return array<string, mixed>|null null if the resource does not exist
     */
    private function get(string $url, float $deadline): ?array
    {
        $maxDuration = $deadline - microtime(true);
        if ($maxDuration <= 0) {
            throw new BookDataUnavailableException($url);
        }

        try {
            $response = $this->openLibraryClient->request('GET', $url, [
                'headers' => ['Accept' => 'application/json'],
                'max_duration' => $maxDuration,
            ]);
            $statusCode = $response->getStatusCode();
            if (\in_array($statusCode, [408, 429], true) || $statusCode >= 500) {
                throw new BookDataUnavailableException($url);
            }

            return 200 === $statusCode ? $response->toArray() : null;
        } catch (TransportExceptionInterface|DecodingExceptionInterface|RejectedException $e) {
            throw new BookDataUnavailableException($url, $e);
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    private function getCover(array $data): ?string
    {
        // Open Library uses negative identifiers for missing covers
        $cover = array_find($data['covers'] ?? [], static fn (mixed $id): bool => \is_int($id) && $id > 0);

        return null === $cover ? null : \sprintf('https://covers.openlibrary.org/b/id/%d-L.jpg', $cover);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function getDescription(array $data): ?string
    {
        $description = $data['description'] ?? null;
        if (\is_array($description)) {
            $description = $description['value'] ?? null;
        }

        if (!\is_string($description)) {
            return null;
        }

        return '' === ($description = trim(strip_tags($description))) ? null : $description;
    }
}
