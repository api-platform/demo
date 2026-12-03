<?php

declare(strict_types=1);

namespace App\BookRepository;

/**
 * Data of a book read from its third-party source (Open Library, Gutendex), never persisted.
 */
final readonly class BookData
{
    public function __construct(
        public string $url,
        public string $title,
        public ?string $author = null,
        public ?string $image = null,
        public ?string $description = null,
        public ?string $datePublished = null,
    ) {
    }
}
