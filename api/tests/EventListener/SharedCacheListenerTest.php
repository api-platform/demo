<?php

declare(strict_types=1);

namespace App\Tests\EventListener;

use App\EventListener\SharedCacheListener;
use App\Serializer\BookDataBudget;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

final class SharedCacheListenerTest extends TestCase
{
    #[Test]
    public function itKeepsTheCacheHeadersOfACompleteResponse(): void
    {
        $response = $this->dispatch(new BookDataBudget(), Request::create('/books'));

        self::assertSame('public', $response->headers->get('Cache-Control'));
    }

    #[Test]
    public function itShortensTheSharedCacheOfAnIncompleteResponse(): void
    {
        $budget = new BookDataBudget();
        $budget->markIncomplete();

        $response = $this->dispatch($budget, Request::create('/books'));

        self::assertSame('60', $response->headers->getCacheControlDirective('s-maxage'));
        self::assertTrue($response->headers->hasCacheControlDirective('public'));
    }

    #[Test]
    public function itKeepsAnAuthenticatedResponseOutOfTheSharedCache(): void
    {
        $budget = new BookDataBudget();
        $budget->markIncomplete();

        $response = $this->dispatch($budget, Request::create('/admin/books', server: ['HTTP_AUTHORIZATION' => 'Bearer token']));

        self::assertTrue($response->headers->hasCacheControlDirective('private'));
        self::assertFalse($response->headers->hasCacheControlDirective('public'));
        self::assertFalse($response->headers->hasCacheControlDirective('s-maxage'));
    }

    private function dispatch(BookDataBudget $budget, Request $request): Response
    {
        $response = new Response();
        $response->setPublic();

        new SharedCacheListener($budget)(new ResponseEvent($this->createStub(HttpKernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST, $response));

        return $response;
    }
}
