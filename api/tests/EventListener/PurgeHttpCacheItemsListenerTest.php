<?php

declare(strict_types=1);

namespace App\Tests\EventListener;

use ApiPlatform\HttpCache\PurgerInterface;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Exception\InvalidArgumentException;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\HttpOperation;
use ApiPlatform\Metadata\IriConverterInterface;
use ApiPlatform\Metadata\Operations;
use ApiPlatform\Metadata\Resource\Factory\ResourceMetadataCollectionFactoryInterface;
use ApiPlatform\Metadata\Resource\ResourceMetadataCollection;
use ApiPlatform\Metadata\ResourceClassResolverInterface;
use App\Entity\Book;
use App\EventListener\PurgeHttpCacheItemsListener;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\UnitOfWork;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class PurgeHttpCacheItemsListenerTest extends TestCase
{
    /**
     * @var MockObject&PurgerInterface
     */
    private MockObject $purgerMock;

    private PurgeHttpCacheItemsListener $listener;

    protected function setUp(): void
    {
        $this->purgerMock = $this->createMock(PurgerInterface::class);

        $resourceClassResolver = $this->createStub(ResourceClassResolverInterface::class);
        $resourceClassResolver->method('isResourceClass')->willReturnCallback(static fn (string $class): bool => Book::class === $class);

        $resourceMetadataCollectionFactory = $this->createStub(ResourceMetadataCollectionFactoryInterface::class);
        $resourceMetadataCollectionFactory->method('create')->willReturn(new ResourceMetadataCollection(Book::class, [
            new ApiResource()->withOperations(new Operations([
                'admin_get_collection' => new GetCollection(uriTemplate: '/admin/books'),
                'admin_get' => new Get(uriTemplate: '/admin/books/{id}'),
            ])),
            new ApiResource()->withOperations(new Operations([
                'get' => new Get(uriTemplate: '/books/{id}'),
                'mcp_get' => new Get(uriTemplate: '/mcp/books/{id}'),
            ])),
        ]));

        $iriConverter = $this->createStub(IriConverterInterface::class);
        $iriConverter->method('getIriFromResource')->willReturnCallback(static function (object $resource, int $referenceType, HttpOperation $operation): string {
            if ('/mcp/books/{id}' === $operation->getUriTemplate()) {
                throw new InvalidArgumentException('No route.');
            }

            return str_replace('{id}', '1', (string) $operation->getUriTemplate());
        });

        $this->listener = new PurgeHttpCacheItemsListener($this->purgerMock, $iriConverter, $resourceClassResolver, $resourceMetadataCollectionFactory);
    }

    #[Test]
    public function itPurgesTheIrisOfAnUpdatedItemInAllItsResources(): void
    {
        $this->purgerMock->expects($this->once())->method('purge')->with(['/admin/books/1', '/books/1']);

        $this->listener->onFlush($this->createEventArgs(updates: [new Book(), new \stdClass()]));
        $this->listener->postFlush();
        // the IRIs are purged once
        $this->listener->postFlush();
    }

    #[Test]
    public function itPurgesTheIrisOfARemovedItem(): void
    {
        $this->purgerMock->expects($this->once())->method('purge')->with(['/admin/books/1', '/books/1']);

        $this->listener->onFlush($this->createEventArgs(deletions: [new Book()]));
        $this->listener->postFlush();
    }

    #[Test]
    public function itDoesNotPurgeWithoutUpdatesNorDeletions(): void
    {
        $this->purgerMock->expects($this->never())->method('purge');

        $this->listener->onFlush($this->createEventArgs());
        $this->listener->postFlush();
    }

    /**
     * @param list<object> $updates
     * @param list<object> $deletions
     */
    private function createEventArgs(array $updates = [], array $deletions = []): OnFlushEventArgs
    {
        $unitOfWork = $this->createStub(UnitOfWork::class);
        $unitOfWork->method('getScheduledEntityUpdates')->willReturn($updates);
        $unitOfWork->method('getScheduledEntityDeletions')->willReturn($deletions);

        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('getUnitOfWork')->willReturn($unitOfWork);

        return new OnFlushEventArgs($entityManager);
    }
}
