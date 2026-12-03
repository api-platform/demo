<?php

declare(strict_types=1);

namespace App\Serializer;

use App\BookRepository\CachedBookRepository;
use App\BookRepository\Exception\BookDataUnavailableException;
use App\Entity\Book;
use Psr\Log\LoggerInterface;
use Symfony\Component\Serializer\Normalizer\AbstractNormalizer;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareTrait;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * Enriches the public representations of a book with the data of its third-party source (Linked Data):
 * the data is read through the cache and never stored in the database. Once the budget of the request is exhausted,
 * the books absent from the cache are served without it.
 */
final class BookDataNormalizer implements NormalizerInterface, NormalizerAwareInterface
{
    use NormalizerAwareTrait;

    private const array GROUPS = ['Book:read', 'Bookmark:read'];

    public function __construct(
        private readonly CachedBookRepository $bookRepository,
        private readonly BookDataBudget $budget,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @param Book $object
     */
    public function normalize(mixed $object, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        if ($this->budget->isExhausted() && !$this->bookRepository->isCached($object->book)) {
            $this->budget->markIncomplete();

            return $this->normalizer->normalize($object, $format, [self::class => true] + $context);
        }

        try {
            $data = $this->bookRepository->find($object->book);
            $object->image = $data?->image;
            $object->description = $data?->description;
            $object->datePublished = $data?->datePublished;
        } catch (BookDataUnavailableException $bookDataUnavailableException) {
            // the book is still served, without the data of its source
            $this->budget->markIncomplete();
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
