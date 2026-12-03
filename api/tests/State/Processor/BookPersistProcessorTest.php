<?php

declare(strict_types=1);

namespace App\Tests\State\Processor;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\BookRepository\BookData;
use App\BookRepository\BookRepositoryInterface;
use App\Entity\Book;
use App\State\Processor\BookPersistProcessor;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

final class BookPersistProcessorTest extends TestCase
{
    /**
     * @var MockObject&ProcessorInterface
     */
    private MockObject $persistProcessorMock;

    /**
     * @var MockObject&BookRepositoryInterface
     */
    private MockObject $bookRepositoryMock;

    /**
     * @var Stub&Book
     */
    private Stub $objectMock;

    /**
     * @var Stub&Operation
     */
    private Stub $operationMock;

    private BookPersistProcessor $processor;

    protected function setUp(): void
    {
        $this->persistProcessorMock = $this->createMock(ProcessorInterface::class);
        $this->bookRepositoryMock = $this->createMock(BookRepositoryInterface::class);
        $this->objectMock = $this->createStub(Book::class);
        $this->objectMock->book = 'https://openlibrary.org/books/OL2055137M.json';

        $this->operationMock = $this->createStub(Operation::class);

        $this->processor = new BookPersistProcessor(
            $this->persistProcessorMock,
            $this->bookRepositoryMock
        );
    }

    #[Test]
    public function itUpdatesBookDataBeforeSaveAndSendMercureUpdates(): void
    {
        $expectedData = $this->objectMock;
        $expectedData->title = 'Foundation';
        $expectedData->author = 'Dan Simmons';

        $this->bookRepositoryMock
            ->expects($this->once())
            ->method('find')
            ->with('https://openlibrary.org/books/OL2055137M.json')
            ->willReturn(new BookData('https://openlibrary.org/books/OL2055137M.json', 'Foundation', 'Dan Simmons'))
        ;
        $this->persistProcessorMock
            ->expects($this->once())
            ->method('process')
            ->with($expectedData, $this->operationMock, [], [])
            ->willReturn($expectedData)
        ;

        $this->assertEquals($expectedData, $this->processor->process($this->objectMock, $this->operationMock));
    }
}
