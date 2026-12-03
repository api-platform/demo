<?php

declare(strict_types=1);

namespace App\EventListener;

use ApiPlatform\HttpCache\PurgerInterface;
use ApiPlatform\Metadata\Exception\InvalidArgumentException;
use ApiPlatform\Metadata\Exception\OperationNotFoundException;
use ApiPlatform\Metadata\Exception\RuntimeException;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\IriConverterInterface;
use ApiPlatform\Metadata\Resource\Factory\ResourceMetadataCollectionFactoryInterface;
use ApiPlatform\Metadata\ResourceClassResolverInterface;
use ApiPlatform\Metadata\UrlGeneratorInterface;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\When;
use Symfony\Contracts\Service\ResetInterface;

/**
 * API Platform only purges the IRI of the first resource of an updated or removed item (e.g. /admin/books/{id}):
 * this purges its IRIs in the other resources too (e.g. /books/{id}, and the collections embedding it).
 */
#[AsDoctrineListener(event: Events::onFlush)]
#[AsDoctrineListener(event: Events::postFlush)]
#[When(env: 'prod')]
final class PurgeHttpCacheItemsListener implements ResetInterface
{
    /**
     * @var array<string, string>
     */
    private array $iris = [];

    public function __construct(
        #[Autowire(service: 'app.http_cache.purger.fault_tolerant_souin')]
        private readonly PurgerInterface $purger,
        private readonly IriConverterInterface $iriConverter,
        private readonly ResourceClassResolverInterface $resourceClassResolver,
        private readonly ResourceMetadataCollectionFactoryInterface $resourceMetadataCollectionFactory,
    ) {
    }

    public function onFlush(OnFlushEventArgs $eventArgs): void
    {
        $unitOfWork = $eventArgs->getObjectManager()->getUnitOfWork();
        foreach ([...$unitOfWork->getScheduledEntityUpdates(), ...$unitOfWork->getScheduledEntityDeletions()] as $entity) {
            if (!$this->resourceClassResolver->isResourceClass($entity::class)) {
                continue;
            }

            foreach ($this->resourceMetadataCollectionFactory->create($entity::class) as $resource) {
                foreach ($resource->getOperations() ?? [] as $operation) {
                    if (!$operation instanceof Get) {
                        continue;
                    }

                    try {
                        $iri = $this->iriConverter->getIriFromResource($entity, UrlGeneratorInterface::ABS_PATH, $operation);
                    } catch (InvalidArgumentException|OperationNotFoundException|RuntimeException) {
                        continue;
                    }

                    if (null !== $iri) {
                        $this->iris[$iri] = $iri;
                    }
                }
            }
        }
    }

    public function postFlush(): void
    {
        if ([] === $this->iris) {
            return;
        }

        try {
            $this->purger->purge(array_values($this->iris));
        } finally {
            $this->iris = [];
        }
    }

    public function reset(): void
    {
        $this->iris = [];
    }
}
