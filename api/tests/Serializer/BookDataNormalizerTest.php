<?php

declare(strict_types=1);

namespace App\Tests\Serializer;

use App\BookRepository\BookData;
use App\BookRepository\BookRepositoryInterface;
use App\BookRepository\CachedBookRepository;
use App\BookRepository\Exception\BookDataUnavailableException;
use App\Entity\Book;
use App\Serializer\BookDataBudget;
use App\Serializer\BookDataNormalizer;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Serializer\Normalizer\AbstractNormalizer;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

final class BookDataNormalizerTest extends TestCase
{
    private NormalizerInterface $innerNormalizer;

    /**
     * @var MockObject&BookRepositoryInterface
     */
    private MockObject $sourceMock;

    private CachedBookRepository $repository;

    private Book $book;

    private BookData $data;

    protected function setUp(): void
    {
        $this->innerNormalizer = $this->createStub(NormalizerInterface::class);
        $this->innerNormalizer->method('normalize')->willReturn(['book' => 'https://openlibrary.org/books/OL2055137M.json']);
        $this->sourceMock = $this->createMock(BookRepositoryInterface::class);
        $this->repository = new CachedBookRepository($this->sourceMock, new ArrayAdapter());
        $this->book = new Book();
        $this->book->book = 'https://openlibrary.org/books/OL2055137M.json';

        $this->data = new BookData($this->book->book, 'Hyperion', 'Dan Simmons', 'https://covers.openlibrary.org/b/id/8303191-L.jpg', 'A novel.', '1990');
    }

    #[AllowMockObjectsWithoutExpectations]
    #[Test]
    public function itSupportsThePublicRepresentationsOfABookOnly(): void
    {
        $normalizer = $this->createNormalizer(new BookDataBudget());

        self::assertFalse($normalizer->supportsNormalization(new \stdClass(), null, [AbstractNormalizer::GROUPS => ['Book:read']]));
        self::assertFalse($normalizer->supportsNormalization($this->book, null, [AbstractNormalizer::GROUPS => ['Book:read:admin']]));
        self::assertFalse($normalizer->supportsNormalization($this->book, null, [AbstractNormalizer::GROUPS => ['Book:read'], BookDataNormalizer::class => true]));
        self::assertTrue($normalizer->supportsNormalization($this->book, null, [AbstractNormalizer::GROUPS => ['Book:read', 'Enum:read']]));
        self::assertTrue($normalizer->supportsNormalization($this->book, null, [AbstractNormalizer::GROUPS => ['Bookmark:read']]));
    }

    #[Test]
    public function itEnrichesTheBookWithTheDataOfItsSource(): void
    {
        $budget = new BookDataBudget();
        $this->sourceMock->expects($this->once())->method('find')->with($this->book->book)->willReturn($this->data);
        $this->innerNormalizer = $this->createMock(NormalizerInterface::class);
        $this->innerNormalizer->expects($this->once())
            ->method('normalize')
            ->with($this->book, 'jsonld', [BookDataNormalizer::class => true, AbstractNormalizer::GROUPS => ['Book:read']])
            ->willReturn(['book' => $this->book->book])
        ;

        self::assertSame(['book' => $this->book->book], $this->createNormalizer($budget)->normalize($this->book, 'jsonld', [AbstractNormalizer::GROUPS => ['Book:read']]));
        self::assertSame('https://covers.openlibrary.org/b/id/8303191-L.jpg', $this->book->image);
        self::assertSame('A novel.', $this->book->description);
        self::assertSame('1990', $this->book->datePublished);
        self::assertFalse($budget->isIncomplete());
    }

    #[Test]
    public function itNormalizesTheBookWhenItsSourceIsUnavailable(): void
    {
        $budget = new BookDataBudget();
        $this->sourceMock->expects($this->once())->method('find')->willThrowException(new BookDataUnavailableException($this->book->book));

        self::assertSame(['book' => $this->book->book], $this->createNormalizer($budget)->normalize($this->book, 'jsonld', [AbstractNormalizer::GROUPS => ['Book:read']]));
        self::assertNull($this->book->image);
        self::assertTrue($budget->isIncomplete());
    }

    #[Test]
    public function itDoesNotRequestTheSourceOnceTheBudgetIsExhausted(): void
    {
        $budget = new BookDataBudget(0.0);
        $this->sourceMock->expects($this->never())->method('find');

        self::assertSame(['book' => $this->book->book], $this->createNormalizer($budget)->normalize($this->book, 'jsonld', [AbstractNormalizer::GROUPS => ['Book:read']]));
        self::assertNull($this->book->image);
        self::assertTrue($budget->isIncomplete());
    }

    #[Test]
    public function itEnrichesTheBookFromTheCacheOnceTheBudgetIsExhausted(): void
    {
        $budget = new BookDataBudget(0.0);
        $this->repository->warm($this->data);
        $this->sourceMock->expects($this->never())->method('find');

        $this->createNormalizer($budget)->normalize($this->book, 'jsonld', [AbstractNormalizer::GROUPS => ['Book:read']]);

        self::assertSame('https://covers.openlibrary.org/b/id/8303191-L.jpg', $this->book->image);
        self::assertFalse($budget->isIncomplete());
    }

    private function createNormalizer(BookDataBudget $budget): BookDataNormalizer
    {
        $normalizer = new BookDataNormalizer($this->repository, $budget, new NullLogger());
        $normalizer->setNormalizer($this->innerNormalizer);

        return $normalizer;
    }
}
