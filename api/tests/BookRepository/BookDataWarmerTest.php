<?php

declare(strict_types=1);

namespace App\Tests\BookRepository;

use Ackintosh\Ganesha\Exception\RejectedException;
use App\BookRepository\BookData;
use App\BookRepository\BookDataWarmer;
use App\BookRepository\BookRepositoryInterface;
use App\BookRepository\CachedBookRepository;
use App\BookRepository\Exception\BookDataUnavailableException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

final class BookDataWarmerTest extends TestCase
{
    /**
     * @var MockObject&BookRepositoryInterface
     */
    private MockObject $decoratedMock;

    private CachedBookRepository $repository;

    private BookDataWarmer $warmer;

    protected function setUp(): void
    {
        $this->decoratedMock = $this->createMock(BookRepositoryInterface::class);
        $this->repository = new CachedBookRepository($this->decoratedMock, new ArrayAdapter());
        $this->warmer = new BookDataWarmer($this->repository, new NullLogger(), 0);
    }

    #[Test]
    public function itRequestsTheMissingEntriesOnly(): void
    {
        $this->repository->warm(new BookData('https://openlibrary.org/books/OL1M.json', 'Cached'));
        $this->decoratedMock->expects($this->once())
            ->method('find')
            ->with('https://openlibrary.org/books/OL2M.json')
            ->willReturn(new BookData('https://openlibrary.org/books/OL2M.json', 'Missing'))
        ;

        $this->warmer->warmUp(['https://openlibrary.org/books/OL1M.json', 'https://openlibrary.org/books/OL2M.json'], 10);
    }

    #[Test]
    public function itGoesOnAfterAnUnavailableSource(): void
    {
        $this->decoratedMock->expects($this->exactly(2))
            ->method('find')
            ->willThrowException(new BookDataUnavailableException('https://openlibrary.org/books/OL1M.json'))
        ;

        $this->warmer->warmUp(['https://openlibrary.org/books/OL1M.json', 'https://openlibrary.org/books/OL2M.json'], 10);
    }

    #[Test]
    public function itStopsWhenTheCircuitIsOpen(): void
    {
        $this->decoratedMock->expects($this->once())
            ->method('find')
            ->willThrowException(new BookDataUnavailableException('https://openlibrary.org/books/OL1M.json', RejectedException::withServiceName('openlibrary.org')))
        ;

        $this->warmer->warmUp(['https://openlibrary.org/books/OL1M.json', 'https://openlibrary.org/books/OL2M.json'], 10);
    }

    #[Test]
    public function itStopsAtTheTimeLimit(): void
    {
        $this->decoratedMock->expects($this->never())->method('find');

        $this->warmer->warmUp(['https://openlibrary.org/books/OL1M.json'], 0);
    }
}
