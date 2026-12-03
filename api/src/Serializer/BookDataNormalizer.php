<?php

declare(strict_types=1);

namespace App\Serializer;

use App\BookRepository\BookRepositoryInterface;
use App\BookRepository\Exception\BookDataUnavailableException;
use App\Entity\Book;
use Psr\Log\LoggerInterface;
use Symfony\Component\Serializer\Normalizer\AbstractNormalizer;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareTrait;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * Enriches the public representations of a book with the data of its third-party source (Linked Data):
 * the data is read through the cache and never stored in the database.
 */
final class BookDataNormalizer implements NormalizerInterface, NormalizerAwareInterface
{
    use NormalizerAwareTrait;

    private const array GROUPS = ['Book:read', 'Bookmark:read'];

    public function __construct(
        private readonly BookRepositoryInterface $bookRepository,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @param Book $object
     */
    public function normalize(mixed $object, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        try {
            $data = $this->bookRepository->find($object->book);
            $object->image = $data?->image;
            $object->description = $data?->description;
            $object->datePublished = $data?->datePublished;
        } catch (BookDataUnavailableException $bookDataUnavailableException) {
            // the book is still served, without the data of its source
            $this->logger->warning('Cannot enrich the book {book}: {message}', [
                'book' => $object->book,
                'message' => $bookDataUnavailableException->getMessage(),
                'exception' => $bookDataUnavailableException,
            ]);
        }

        return $this->normalizer->normalize($object, $format, [self::class => true] + $context);
    }

    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof Book
            && !isset($context[self::class])
            && [] !== array_intersect(self::GROUPS, (array) ($context[AbstractNormalizer::GROUPS] ?? []));
    }

    public function getSupportedTypes(?string $format): array
    {
        return [
            Book::class => false,
        ];
    }
}
