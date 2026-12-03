<?php

declare(strict_types=1);

namespace App\ApiResource;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\QueryParameter;
use App\State\Provider\BookReferenceProvider;

/**
 * A book of a third-party source (Gutendex), found by the admin to create a book.
 *
 * @see https://schema.org/Book
 */
#[ApiResource(
    types: ['https://schema.org/Book'],
    operations: [
        new GetCollection(
            uriTemplate: '/admin/book_references{._format}',
            paginationEnabled: false,
            provider: BookReferenceProvider::class,
            parameters: [
                'search' => new QueryParameter(
                    schema: ['type' => 'string', 'minLength' => 1],
                    description: 'Searches the books whose title or author contains this value.',
                    required: true,
                    castToArray: false,
                ),
            ],
        ),
    ],
    security: 'is_granted("OIDC_ADMIN")',
)]
final readonly class BookReference
{
    public function __construct(
        /**
         * @see https://schema.org/itemOffered
         */
        #[ApiProperty(example: 'https://gutendex.com/books/31547.json', types: ['https://schema.org/itemOffered'])]
        public string $book,

        /**
         * @see https://schema.org/name
         */
        #[ApiProperty(example: 'Youth', iris: ['https://schema.org/name'])]
        public string $title,

        /**
         * @see https://schema.org/author
         */
        #[ApiProperty(example: 'Asimov, Isaac', types: ['https://schema.org/author'])]
        public ?string $author = null,
    ) {
    }
}
