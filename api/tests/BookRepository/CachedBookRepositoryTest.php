<?php

declare(strict_types=1);

namespace App\Tests\BookRepository;

use Ackintosh\Ganesha\Exception\RejectedException;
use App\BookRepository\BookData;
use App\BookRepository\BookRepositoryInterface;
use App\BookRepository\CachedBookRepository;
use App\BookRepository\Exception\BookDataUnavailableException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;

final class CachedBookRepositoryTest extends TestCase
{
    private const string URL = 'https://openlibrary.org/books/OL2055137M.json';

    /**
     * @var MockObject&BookRepositoryInterface
     */
    private MockObject $decoratedMock;

    private ArrayAdapter $cache;

    private CachedBookRepository $repository;

    protected function setUp(): void
    {
        $this->decoratedMock = $this->createMock(BookRepositoryInterface::class);
        $this->cache = new ArrayAdapter();
        $this->repository = new CachedBookRepository($this->decoratedMock, $this->cache);
    }

    #[Test]
    public function itRequestsTheSourceOnACacheMissOnly(): void
    {
        $data = new BookData(self::URL, 'Hyperion');
        $this->decoratedMock->expects($this->once())->method('find')->with(self::URL)->willReturn($data);

        self::assertEquals($data, $this->repository->find(self::URL));
        self::assertEquals($data, $this->repository->find(self::URL));
    }

    #[Test]
    public function itTellsWhetherABookIsCached(): void
    {
        $this->decoratedMock->expects($this->never())->method('find');

        self::assertFalse($this->repository->isCached(self::URL));
        $this->repository->warm(new BookData(self::URL, 'Hyperion'));
        self::assertTrue($this->repository->isCached(self::URL));
    }

    #[Test]
    public function itCachesAnUnknownBook(): void
    {
        $this->decoratedMock->expects($this->once())->method('find')->willReturn(null);

        self::assertNull($this->repository->find(self::URL));
        self::assertNull($this->repository->find(self::URL));
    }

    #[Test]
    public function itRequestsAnUnknownBookAgainOnceItsEntryExpired(): void
    {
        $clock = new MockClock();
        $repository = new CachedBookRepository($this->decoratedMock, new ArrayAdapter(clock: $clock));
        $data = new BookData(self::URL, 'Hyperion');
        $this->decoratedMock->expects($this->exactly(2))->method('find')->willReturnOnConsecutiveCalls(null, $data);

        self::assertNull($repository->find(self::URL));
        $clock->sleep(86400 + 1);
        self::assertEquals($data, $repository->find(self::URL));
    }

    #[Test]
    public function itDoesNotCacheAnUnavailableSource(): void
    {
        $data = new BookData(self::URL, 'Hyperion');
        $this->decoratedMock->expects($this->exactly(2))->method('find')->willReturnOnConsecutiveCalls(
            self::throwException(new BookDataUnavailableException(self::URL)),
            $data,
        );

        try {
            $this->repository->find(self::URL);
            self::fail('An exception should have been thrown.');
        } catch (BookDataUnavailableException) {
        }
        self::assertEquals($data, $this->repository->find(self::URL));
    }

    #[Test]
    public function itDoesNotRefreshAFreshEntry(): void
    {
        $this->decoratedMock->expects($this->never())->method('find');
        $this->repository->warm(new BookData(self::URL, 'Hyperion'));

        self::assertFalse($this->repository->refresh(self::URL));
    }

    #[Test]
    public function itRefreshesAStaleEntry(): void
    {
        $data = new BookData(self::URL, 'Hyperion', 'Dan Simmons');
        $this->decoratedMock->expects($this->once())->method('find')->willReturn($data);
        $this->cacheStaleEntry(new BookData(self::URL, 'Hyperion'));

        self::assertTrue($this->repository->refresh(self::URL));
        self::assertEquals($data, $this->repository->find(self::URL));
    }

    #[Test]
    public function itKeepsAStaleEntryWhenTheSourceIsUnavailable(): void
    {
        $data = new BookData(self::URL, 'Hyperion');
        $this->decoratedMock->expects($this->once())->method('find')->willThrowException(new BookDataUnavailableException(self::URL));
        $this->cacheStaleEntry($data);

        self::assertTrue($this->repository->refresh(self::URL));
        self::assertEquals($data, $this->repository->find(self::URL));
    }

    #[Test]
    public function itReportsAnOpenCircuitWhenRefreshingAStaleEntry(): void
    {
        $data = new BookData(self::URL, 'Hyperion');
        $this->decoratedMock->expects($this->once())->method('find')->willThrowException(new BookDataUnavailableException(self::URL, new RejectedException()));
        $this->cacheStaleEntry($data);

        try {
            $this->repository->refresh(self::URL);
            self::fail('The open circuit is not reported.');
        } catch (BookDataUnavailableException) {
        }

        self::assertEquals($data, $this->repository->find(self::URL));
    }

    #[Test]
    public function itCannotRefreshAMissingEntryWhenTheSourceIsUnavailable(): void
    {
        $this->decoratedMock->expects($this->once())->method('find')->willThrowException(new BookDataUnavailableException(self::URL));

        $this->expectException(BookDataUnavailableException::class);

        $this->repository->refresh(self::URL);
    }

    #[Test]
    public function itWarmsTheCacheUpWithoutRequestingTheSource(): void
    {
        $data = new BookData(self::URL, 'Hyperion');
        $this->decoratedMock->expects($this->never())->method('find');

        $this->repository->warm($data);

        self::assertEquals($data, $this->repository->find(self::URL));
    }

    private function cacheStaleEntry(BookData $data): void
    {
        $this->repository->warm($data);
        foreach ($this->cache->getValues() as $key => $value) {
            $item = $this->cache->getItem($key);
            $this->cache->save($item->set(['refreshAt' => time() - 1] + $item->get()));
        }
    }
}
