<?php

declare(strict_types=1);

namespace App\Tests\Api\Mock;

use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;

#[AsDecorator(decorates: 'open_library.client')]
final class OpenLibraryMock extends MockHttpClient
{
    /**
     * A book whose source is unavailable.
     */
    public const string UNAVAILABLE_URL = 'https://openlibrary.org/books/OL503M.json';

    private const array RESPONSES = [
        // the edition has no description: it is read from the work
        'https://openlibrary.org/books/OL2055137M.json' => [
            'key' => '/books/OL2055137M',
            'title' => 'Hyperion',
            'publish_date' => '1990',
            'covers' => [-1, 8303191],
            'authors' => [['key' => '/authors/OL235668A']],
            'works' => [['key' => '/works/OL1963268W']],
        ],
        'https://openlibrary.org/authors/OL235668A.json' => [
            'key' => '/authors/OL235668A',
            'name' => 'Dan Simmons',
        ],
        'https://openlibrary.org/works/OL1963268W.json' => [
            'key' => '/works/OL1963268W',
            'title' => 'Hyperion',
            'description' => [
                'type' => '/type/text',
                'value' => 'On the world called <b>Hyperion</b>, beyond the reach of galactic law, waits a creature called the Shrike.',
            ],
        ],
    ];

    public function __construct()
    {
        parent::__construct($this->handleRequest(...), 'https://openlibrary.org/');
    }

    private function handleRequest(string $method, string $url): JsonMockResponse
    {
        if ('GET' !== $method) {
            throw new \UnexpectedValueException(\sprintf('Mock not implemented: %s %s', $method, $url));
        }

        if (self::UNAVAILABLE_URL === $url) {
            return new JsonMockResponse(['error' => 'Service Unavailable'], ['http_code' => 503]);
        }

        // the books created by the factory have random URLs
        return new JsonMockResponse(self::RESPONSES[$url] ?? ['error' => 'notfound'], ['http_code' => isset(self::RESPONSES[$url]) ? 200 : 404]);
    }
}
