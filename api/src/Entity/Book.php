<?php

declare(strict_types=1);

namespace App\Entity;

use ApiPlatform\Doctrine\Orm\Filter\ExactFilter;
use ApiPlatform\Doctrine\Orm\Filter\PartialSearchFilter;
use ApiPlatform\Doctrine\Orm\Filter\SortFilter;
use ApiPlatform\Doctrine\Orm\State\ItemProvider;
use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Link;
use ApiPlatform\Metadata\McpTool;
use ApiPlatform\Metadata\McpToolCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\QueryParameter;
use ApiPlatform\Metadata\UrlGeneratorInterface;
use App\Enum\BookCondition;
use App\Mcp\Input\BookIdentifier;
use App\Mcp\Input\BookSearch;
use App\Repository\BookRepository;
use App\State\Processor\BookPersistProcessor;
use App\State\Processor\BookRemoveProcessor;
use App\State\Processor\BookSearchProcessor;
use App\Validator\BookUrl;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\IdGenerator\UuidGenerator;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Serializer\Normalizer\AbstractNormalizer;
use Symfony\Component\Serializer\Normalizer\AbstractObjectNormalizer;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A book.
 *
 * @see https://schema.org/Book
 */
#[ApiResource(
    uriTemplate: '/admin/books{._format}',
    shortName: 'AdminBook',
    types: [
        'https://schema.org/Book',
        'https://schema.org/Offer',
    ],
    operations: [
        new GetCollection(
            paginationClientItemsPerPage: true,
            itemUriTemplate: '/admin/books/{id}{._format}'
        ),
        new Post(
            processor: BookPersistProcessor::class,
            itemUriTemplate: '/admin/books/{id}{._format}'
        ),
        new Get(
            uriTemplate: '/admin/books/{id}{._format}'
        ),
        new Patch(
            uriTemplate: '/admin/books/{id}{._format}',
            processor: BookPersistProcessor::class
        ),
        new Delete(
            uriTemplate: '/admin/books/{id}{._format}',
            processor: BookRemoveProcessor::class
        ),
    ],
    normalizationContext: [
        AbstractNormalizer::GROUPS => ['Book:read:admin', 'Enum:read'],
        AbstractObjectNormalizer::SKIP_NULL_VALUES => true,
    ],
    denormalizationContext: [
        AbstractNormalizer::GROUPS => ['Book:write'],
    ],
    collectDenormalizationErrors: true,
    mercure: [
        'topics' => [
            '@=iri(object, ' . UrlGeneratorInterface::ABS_URL . ', get_operation(object, "/admin/books/{id}{._format}"))',
            '@=iri(object, ' . UrlGeneratorInterface::ABS_URL . ', get_operation(object, "/books/{id}{._format}"))',
        ],
    ],
    security: 'is_granted("OIDC_ADMIN")',
)]
#[ApiResource(
    types: ['https://schema.org/Book', 'https://schema.org/Offer'],
    operations: [
        new GetCollection(
            itemUriTemplate: '/books/{id}{._format}'
        ),
        new Get(),
    ],
    normalizationContext: [
        AbstractNormalizer::GROUPS => ['Book:read', 'Enum:read'],
        AbstractObjectNormalizer::SKIP_NULL_VALUES => true,
    ],
    mercure: [
        'topics' => [
            '@=iri(object, ' . UrlGeneratorInterface::ABS_URL . ', get_operation(object, "/admin/books/{id}{._format}"))',
            '@=iri(object, ' . UrlGeneratorInterface::ABS_URL . ', get_operation(object, "/books/{id}{._format}"))',
        ],
    ],
    mcp: [
        'search_books' => new McpToolCollection(
            description: 'Search books by title and/or author (30 results max).',
            annotations: ['readOnlyHint' => true],
            input: BookSearch::class,
            processor: BookSearchProcessor::class,
        ),
        'get_book' => new McpTool(
            description: 'Get a book by its identifier.',
            annotations: ['readOnlyHint' => true],
            // the tool argument "id" is used as URI variable by the Doctrine ItemProvider
            // (identifiers are not inferred for MCP operations)
            uriVariables: ['id' => new Link(fromClass: Book::class, identifiers: ['id'])],
            // MCP operations have no route: the item URI template is required to generate the book IRI
            normalizationContext: [
                AbstractNormalizer::GROUPS => ['Book:read', 'Enum:read'],
                AbstractObjectNormalizer::SKIP_NULL_VALUES => true,
                'item_uri_template' => '/books/{id}{._format}',
            ],
            input: BookIdentifier::class,
            provider: ItemProvider::class,
        ),
    ],
)]
#[ORM\Entity(repositoryClass: BookRepository::class)]
#[UniqueEntity(fields: ['book'])]
class Book
{
    /**
     * @see https://schema.org/identifier
     */
    #[ApiProperty(identifier: true, types: ['https://schema.org/identifier'])]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    #[ORM\CustomIdGenerator(class: UuidGenerator::class)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\Id]
    private Uuid $id;

    /**
     * @see https://schema.org/itemOffered
     */
    #[ApiProperty(example: 'https://openlibrary.org/books/OL2055137M.json', types: [
        'https://schema.org/itemOffered',
        'https://purl.org/dc/terms/BibliographicResource',
    ])]
    #[Assert\NotBlank(allowNull: false)]
    #[Assert\Url(protocols: ['https'], requireTld: true)]
    #[BookUrl]
    #[Groups(groups: ['Book:read', 'Book:read:admin', 'Bookmark:read', 'Book:write'])]
    #[ORM\Column(unique: true)]
    public string $book;

    /**
     * @see https://schema.org/name
     */
    #[QueryParameter(key: 'order[:property]', filter: new SortFilter(), castToArray: false)]
    #[QueryParameter(filter: new PartialSearchFilter(), castToArray: false)]
    #[ApiProperty(example: 'Hyperion', iris: ['https://schema.org/name'])]
    #[Groups(groups: ['Book:read', 'Book:read:admin', 'Bookmark:read', 'Review:read:admin'])]
    #[ORM\Column(type: Types::TEXT)]
    public string $title;

    /**
     * @see https://schema.org/author
     */
    #[QueryParameter(filter: new PartialSearchFilter(), castToArray: false)]
    #[ApiProperty(example: 'Dan Simmons', types: ['https://schema.org/author'])]
    #[Groups(groups: ['Book:read', 'Book:read:admin', 'Bookmark:read', 'Review:read:admin'])]
    #[ORM\Column(nullable: true)]
    public ?string $author = null;

    /**
     * @see https://schema.org/OfferItemCondition
     */
    #[QueryParameter(filter: new ExactFilter(), castToArray: false)]
    #[ApiProperty(example: BookCondition::NewCondition->value, types: ['https://schema.org/OfferItemCondition'])]
    #[Assert\NotNull]
    #[Groups(groups: ['Book:read', 'Book:read:admin', 'Bookmark:read', 'Book:write'])]
    #[ORM\Column(name: '`condition`', type: 'string', enumType: BookCondition::class)]
    public BookCondition $condition;

    /**
     * An IRI of reviews.
     *
     * @var Collection<int, Review>
     *
     * @see https://schema.org/reviews
     */
    #[ApiProperty(example: '/books/6acacc80-8321-4d83-9b02-7f2c7bf6eb1d/reviews', types: ['https://schema.org/reviews'], uriTemplate: '/books/{bookId}/reviews{._format}')]
    #[Groups(groups: ['Book:read', 'Bookmark:read'])]
    #[ORM\OneToMany(targetEntity: Review::class, mappedBy: 'book')]
    public Collection $reviews;

    /**
     * The overall rating, based on a collection of reviews or ratings, of the item.
     *
     * @see https://schema.org/aggregateRating
     */
    #[ApiProperty(example: 1, types: ['https://schema.org/aggregateRating'])]
    #[Groups(groups: ['Book:read', 'Book:read:admin', 'Bookmark:read'])]
    public ?int $rating = null;

    /**
     * The cover of the book, read from its third-party source: never stored (Linked Data).
     *
     * @see https://schema.org/image
     */
    #[ApiProperty(example: 'https://covers.openlibrary.org/b/id/8303191-L.jpg', types: ['https://schema.org/image'])]
    #[Groups(groups: ['Book:read', 'Bookmark:read'])]
    public ?string $image = null;

    /**
     * A description of the book, read from its third-party source: never stored (Linked Data).
     *
     * @see https://schema.org/description
     */
    #[ApiProperty(types: ['https://schema.org/description'])]
    #[Groups(groups: ['Book:read', 'Bookmark:read'])]
    public ?string $description = null;

    /**
     * The publication date of the book as written by its third-party source (free text): never stored (Linked Data).
     *
     * @see https://schema.org/datePublished
     */
    #[ApiProperty(example: '1989', types: ['https://schema.org/datePublished'])]
    #[Groups(groups: ['Book:read', 'Bookmark:read'])]
    public ?string $datePublished = null;

    public function __construct()
    {
        $this->reviews = new ArrayCollection();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }
}
