<?php

declare(strict_types=1);

namespace App\Tests\Serializer;

use App\BookRepository\BookData;
use App\BookRepository\BookRepositoryInterface;
use App\BookRepository\Exception\BookDataUnavailableException;
use App\Entity\Book;
use App\Serializer\BookDataNormalizer;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Serializer\Normalizer\AbstractNormalizer;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

final class BookDataNormalizerTest extends TestCase
{
    /**
     * @var MockObject&NormalizerInterface
     */
    private MockObject $normalizerMock;

    /**
     * @var MockObject&BookRepositoryInterface
     */
    private MockObject $repositoryMock;

    private Book $book;

    private BookDataNormalizer $normalizer;

    protected function setUp(): void
    {
        $this->normalizerMock = $this->createMock(NormalizerInterface::class);
        $this->repositoryMock = $this->createMock(BookRepositoryInterface::class);
        $this->book = new Book();
        $this->book->book = 'https://openlibrary.org/books/OL2055137M.json';

        $this->normalizer = new BookDataNormalizer($this->repositoryMock, new NullLogger());
        $this->normalizer->setNormalizer($this->normalizerMock);
    }

    #[AllowMockObjectsWithoutExpectations]
    #[Test]
    public function itSupportsThePublicRepresentationsOfABookOnly(): void
    {
        self::assertFalse($this->normalizer->supportsNormalization(new \stdClass(), null, [AbstractNormalizer::GROUPS => ['Book:read']]));
        self::assertFalse($this->normalizer->supportsNormalization($this->book, null, [AbstractNormalizer::GROUPS => ['Book:read:admin']]));
        self::assertFalse($this->normalizer->supportsNormalization($this->book, null, [AbstractNormalizer::GROUPS => ['Book:read'], BookDataNormalizer::class => true]));
        self::assertTrue($this->normalizer->supportsNormalization($this->book, null, [AbstractNormalizer::GROUPS => ['Book:read', 'Enum:read']]));
        self::assertTrue($this->normalizer->supportsNormalization($this->book, null, [AbstractNormalizer::GROUPS => ['Bookmark:read']]));
    }

    #[Test]
    public function itEnrichesTheBookWithTheDataOfItsSource(): void
    {
        $this->repositoryMock->expects($this->once())
            ->method('find')
            ->with('https://openlibrary.org/books/OL2055137M.json')
            ->willReturn(new BookData($this->book->book, 'Hyperion', 'Dan Simmons', 'https://covers.openlibrary.org/b/id/8303191-L.jpg', 'A novel.', '1990'))
        ;
        $this->normalizerMock->expects($this->once())
            ->method('normalize')
            ->with($this->book, 'jsonld', [BookDataNormalizer::class => true, AbstractNormalizer::GROUPS => ['Book:read']])
            ->willReturn(['book' => $this->book->book])
        ;

        self::assertSame(['book' => $this->book->book], $this->normalizer->normalize($this->book, 'jsonld', [AbstractNormalizer::GROUPS => ['Book:read']]));
        self::assertSame('https://covers.openlibrary.org/b/id/8303191-L.jpg', $this->book->image);
        self::assertSame('A novel.', $this->book->description);
        self::assertSame('1990', $this->book->datePublished);
    }

    #[Test]
    public function itNormalizesTheBookWhenItsSourceIsUnavailable(): void
    {
        $this->repositoryMock->expects($this->once())
            ->method('find')
            ->willThrowException(new BookDataUnavailableException($this->book->book))
        ;
        $this->normalizerMock->expects($this->once())
            ->method('normalize')
            ->willReturn(['book' => $this->book->book])
        ;

        self::assertSame(['book' => $this->book->book], $this->normalizer->normalize($this->book, 'jsonld', [AbstractNormalizer::GROUPS => ['Book:read']]));
        self::assertNull($this->book->image);
    }
}
