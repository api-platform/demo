<?php

declare(strict_types=1);

namespace App\BookRepository;

use App\BookRepository\Exception\BookDataUnavailableException;

interface BookRepositoryInterface
{
    /**
     * @return BookData|null null if the book does not exist
     *
     * @throws BookDataUnavailableException
     */
    public function find(string $url): ?BookData;
}
