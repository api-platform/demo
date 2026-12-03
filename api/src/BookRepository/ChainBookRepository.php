<?php

declare(strict_types=1);

namespace App\BookRepository;

use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

#[AsAlias]
final readonly class ChainBookRepository implements BookRepositoryInterface
{
    /** @param iterable<RestrictedBookRepositoryInterface> $repositories */
    public function __construct(
        #[AutowireIterator(tag: RestrictedBookRepositoryInterface::TAG)]
        private iterable $repositories,
    ) {
    }

    public function find(string $url): ?BookData
    {
        foreach ($this->repositories as $repository) {
            if ($repository->supports($url)) {
                return $repository->find($url);
            }
        }

        return null;
    }
}
