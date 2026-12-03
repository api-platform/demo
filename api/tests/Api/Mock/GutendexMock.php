<?php

declare(strict_types=1);

namespace App\Tests\Api\Mock;

use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;

#[AsDecorator(decorates: 'gutendex.client')]
final class GutendexMock extends MockHttpClient
{
    private const array BOOK = [
        'id' => 31547,
        'title' => 'Youth',
        'authors' => [['name' => 'Asimov, Isaac', 'birth_year' => 1920, 'death_year' => 1992]],
        'summaries' => ['"Youth" by Isaac Asimov is a science fiction short story.'],
        'formats' => [
            'text/html' => 'https://www.gutenberg.org/ebooks/31547.html.images',
            'image/jpeg' => 'https://www.gutenberg.org/cache/epub/31547/pg31547.cover.medium.jpg',
        ],
    ];

    private const array RESPONSES = [
        'https://gutendex.com/books/31547.json' => self::BOOK,
        'https://gutendex.com/books/?search=Asimov' => [
            'count' => 1,
            'next' => null,
            'previous' => null,
            'results' => [self::BOOK],
        ],
    ];

    public function __construct()
    {
        parent::__construct($this->handleRequest(...), 'https://gutendex.com/');
    }

    private function handleRequest(string $method, string $url): JsonMockResponse
    {
        if ('GET' !== $method) {
            throw new \UnexpectedValueException(\sprintf('Mock not implemented: %s %s', $method, $url));
        }

        return new JsonMockResponse(self::RESPONSES[$url] ?? ['detail' => 'Not found.'], ['http_code' => isset(self::RESPONSES[$url]) ? 200 : 404]);
    }
}
