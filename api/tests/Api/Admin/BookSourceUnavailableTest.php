<?php

declare(strict_types=1);

namespace App\Tests\Api\Admin;

use Ackintosh\Ganesha;
use ApiPlatform\Test\ApiTestCase;
use ApiPlatform\Test\Client;
use App\DataFixtures\Factory\UserFactory;
use App\Enum\BookCondition;
use App\Tests\Api\Mock\OpenLibraryMock;
use App\Tests\Api\Security\TokenGenerator;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class BookSourceUnavailableTest extends ApiTestCase
{
    use Factories;
    use ResetDatabase;

    private Client $client;

    private ?string $token = null;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        // the state of the circuit breaker is stored in the Redis database of the tests
        self::getContainer()->get('app.redis')->flushDB();
    }

    protected function tearDown(): void
    {
        self::getContainer()->get('app.redis')->flushDB();

        parent::tearDown();
    }

    #[Test]
    public function asAdminUserICannotCreateABookWhoseSourceIsUnavailable(): void
    {
        $this->createBook(OpenLibraryMock::UNAVAILABLE_URL);

        self::assertResponseStatusCodeSame(Response::HTTP_SERVICE_UNAVAILABLE);
        self::assertResponseHeaderSame('content-type', 'application/problem+json');
        self::assertResponseHeaderSame('retry-after', '30');
    }

    #[Test]
    public function theCircuitOpensAfterRepeatedFailuresOfTheSource(): void
    {
        $ganesha = self::getContainer()->get(Ganesha::class);
        self::assertTrue($ganesha->isAvailable('openlibrary.org'));

        for ($i = 0; $i < 3; ++$i) {
            $this->createBook(OpenLibraryMock::UNAVAILABLE_URL);
            self::assertResponseStatusCodeSame(Response::HTTP_SERVICE_UNAVAILABLE);
        }

        self::assertFalse($ganesha->isAvailable('openlibrary.org'));

        // the circuit is open: even an existing book of this source is rejected without requesting it
        $this->createBook('https://openlibrary.org/books/OL2055137M.json');
        self::assertResponseStatusCodeSame(Response::HTTP_SERVICE_UNAVAILABLE);
        self::assertResponseHeaderSame('retry-after', '30');

        // the other sources are not affected
        $this->createBook('https://gutendex.com/books/31547.json');
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
    }

    private function createBook(string $url): void
    {
        $this->token ??= self::getContainer()->get(TokenGenerator::class)->generateToken([
            'email' => UserFactory::createOneAdmin()->email,
        ]);

        $this->client->request('POST', '/admin/books', [
            'auth_bearer' => $this->token,
            'json' => [
                'book' => $url,
                'condition' => BookCondition::NewCondition->value,
            ],
            'headers' => [
                'Content-Type' => 'application/ld+json',
                'Accept' => 'application/ld+json',
            ],
        ]);
    }
}
