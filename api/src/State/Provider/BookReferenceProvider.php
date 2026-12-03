<?php

declare(strict_types=1);

namespace App\State\Provider;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\BookReference;
use App\BookRepository\CachedBookRepository;
use App\BookRepository\GutendexBookRepository;

/**
 * @implements ProviderInterface<BookReference>
 */
final readonly class BookReferenceProvider implements ProviderInterface
{
    public function __construct(
        private GutendexBookRepository $gutendexBookRepository,
        private CachedBookRepository $cachedBookRepository,
    ) {
    }

    /**
     * @return list<BookReference>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        // the parameter is required, its validation rejects the requests without it
        $search = (string) $operation->getParameters()?->get('search')?->getValue();

        $references = [];
        foreach ($this->gutendexBookRepository->search($search) as $data) {
            // the admin creates a book from one of these results: caching their data now lets the creation
            // succeed without requesting Gutendex again
            $this->cachedBookRepository->warm($data);
            $references[] = new BookReference($data->url, $data->title, $data->author);
        }

        return $references;
    }
}
