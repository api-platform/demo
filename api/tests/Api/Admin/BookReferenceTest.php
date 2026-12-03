<?php

declare(strict_types=1);

namespace App\Tests\Api\Admin;

use ApiPlatform\Test\ApiTestCase;
use ApiPlatform\Test\Client;
use App\BookRepository\BookRepositoryInterface;
use App\DataFixtures\Factory\UserFactory;
use App\Tests\Api\Admin\Trait\UsersDataProviderTrait;
use App\Tests\Api\Security\TokenGenerator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class BookReferenceTest extends ApiTestCase
{
    use Factories;
    use ResetDatabase;
    use UsersDataProviderTrait;

    private Client $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
    }

    #[Test]
    #[DataProvider(methodName: 'getNonAdminUsers')]
    public function asNonAdminUserICannotSearchBookReferences(int $expectedCode, string $hydraDescription, ?UserFactory $userFactory): void
    {
        $options = [];
        if ($userFactory instanceof UserFactory) {
            $token = self::getContainer()->get(TokenGenerator::class)->generateToken([
                'email' => $userFactory->create()->email,
            ]);
            $options['auth_bearer'] = $token;
        }

        $this->client->request('GET', '/admin/book_references?search=Asimov', $options);

        self::assertResponseStatusCodeSame($expectedCode);
        self::assertResponseHeaderSame('content-type', 'application/problem+json');
        self::assertJsonContains([
            '@type' => 'Error',
            'title' => 'An error occurred',
            'description' => $hydraDescription,
        ]);
    }

    #[Test]
    public function asAdminUserICannotSearchBookReferencesWithoutSearch(): void
    {
        $token = self::getContainer()->get(TokenGenerator::class)->generateToken([
            'email' => UserFactory::createOneAdmin()->email,
        ]);

        $this->client->request('GET', '/admin/book_references', ['auth_bearer' => $token]);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    #[Test]
    public function asAdminUserICanSearchBookReferences(): void
    {
        $token = self::getContainer()->get(TokenGenerator::class)->generateToken([
            'email' => UserFactory::createOneAdmin()->email,
        ]);

        $this->client->request('GET', '/admin/book_references?search=Asimov', ['auth_bearer' => $token]);

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('content-type', 'application/ld+json');
        self::assertJsonContains([
            'member' => [
                [
                    '@type' => 'https://schema.org/Book',
                    'book' => 'https://gutendex.com/books/31547.json',
                    'title' => 'Youth',
                    'author' => 'Asimov, Isaac',
                ],
            ],
        ]);
        self::assertMatchesJsonSchema(file_get_contents(__DIR__ . '/schemas/BookReference/collection.json'));
    }
}
