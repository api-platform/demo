<?php

declare(strict_types=1);

namespace App\Validator;

use App\BookRepository\BookData;
use App\BookRepository\BookRepositoryInterface;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

final class BookUrlValidator extends ConstraintValidator
{
    public function __construct(
        private readonly BookRepositoryInterface $bookRepository,
    ) {
    }

    /**
     * @param string|null $value
     */
    public function validate($value, Constraint $constraint): void
    {
        if (!$constraint instanceof BookUrl) {
            throw new UnexpectedTypeException($constraint, BookUrl::class);
        }

        if (null === $value || '' === $value) {
            return;
        }

        // an unavailable source throws a BookDataUnavailableException: 503 instead of a misleading violation
        if (!$this->bookRepository->find($value) instanceof BookData) {
            $this->context->buildViolation($constraint->message)->addViolation();
        }
    }
}
