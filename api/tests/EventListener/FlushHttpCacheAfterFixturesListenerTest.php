<?php

declare(strict_types=1);

namespace App\Tests\EventListener;

use App\EventListener\FlushHttpCacheAfterFixturesListener;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Event\ConsoleTerminateEvent;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;

final class FlushHttpCacheAfterFixturesListenerTest extends TestCase
{
    #[Test]
    public function itFlushesTheHttpCacheAfterLoadingTheFixtures(): void
    {
        $redis = $this->createMock(\Redis::class);
        $redis->expects($this->once())->method('flushDB');

        new FlushHttpCacheAfterFixturesListener($redis, new NullLogger())($this->createEvent('doctrine:fixtures:load', Command::SUCCESS));
    }

    #[Test]
    #[DataProvider(methodName: 'getOtherCommands')]
    public function itDoesNotFlushTheHttpCacheAfterOtherCommands(string $name, int $exitCode): void
    {
        $redis = $this->createMock(\Redis::class);
        $redis->expects($this->never())->method('flushDB');

        new FlushHttpCacheAfterFixturesListener($redis, new NullLogger())($this->createEvent($name, $exitCode));
    }

    public static function getOtherCommands(): iterable
    {
        yield 'other command' => ['cache:clear', Command::SUCCESS];
        yield 'failed fixtures load' => ['doctrine:fixtures:load', Command::FAILURE];
    }

    #[Test]
    public function itIgnoresAnUnavailableRedis(): void
    {
        $redis = $this->createStub(\Redis::class);
        $redis->method('flushDB')->willThrowException(new \RedisException('Connection refused'));

        new FlushHttpCacheAfterFixturesListener($redis, new NullLogger())($this->createEvent('doctrine:fixtures:load', Command::SUCCESS));

        $this->expectNotToPerformAssertions();
    }

    private function createEvent(string $name, int $exitCode): ConsoleTerminateEvent
    {
        return new ConsoleTerminateEvent(new Command($name), new ArrayInput([]), new NullOutput(), $exitCode);
    }
}
