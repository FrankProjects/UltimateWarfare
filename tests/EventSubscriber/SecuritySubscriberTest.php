<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Tests\EventSubscriber;

use FrankProjects\UltimateWarfare\EventSubscriber\SecuritySubscriber;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

class SecuritySubscriberTest extends TestCase
{
    public function testApiPostWithoutRequestedWithHeaderIsRejected(): void
    {
        $event = $this->createRequestEvent(Request::create('/game/api/fleet/recall/1', 'POST'));

        new SecuritySubscriber()->onKernelRequest($event);

        $response = $event->getResponse();
        self::assertNotNull($response);
        self::assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
    }

    public function testApiPostWithRequestedWithHeaderIsAllowed(): void
    {
        $request = Request::create('/game/api/fleet/recall/1', 'POST');
        $request->headers->set('X-Requested-With', 'XMLHttpRequest');
        $event = $this->createRequestEvent($request);

        new SecuritySubscriber()->onKernelRequest($event);

        self::assertNull($event->getResponse());
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function unaffectedRequestProvider(): array
    {
        return [
            'api GET' => ['/game/api/fleets', 'GET'],
            'form POST outside the api' => ['/forum/topic/remove/1', 'POST'],
            'login POST' => ['/login', 'POST'],
        ];
    }

    #[DataProvider('unaffectedRequestProvider')]
    public function testOtherRequestsAreNotChecked(string $path, string $method): void
    {
        $event = $this->createRequestEvent(Request::create($path, $method));

        new SecuritySubscriber()->onKernelRequest($event);

        self::assertNull($event->getResponse());
    }

    public function testSecurityHeadersAreAdded(): void
    {
        $response = new Response();

        new SecuritySubscriber()->onKernelResponse($this->createResponseEvent($response));

        self::assertSame('DENY', $response->headers->get('X-Frame-Options'));
        self::assertSame("frame-ancestors 'none'", $response->headers->get('Content-Security-Policy'));
        self::assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        self::assertSame('strict-origin-when-cross-origin', $response->headers->get('Referrer-Policy'));
    }

    public function testHeaderSetByTheResponseIsKept(): void
    {
        $response = new Response();
        $response->headers->set('Referrer-Policy', 'no-referrer');

        new SecuritySubscriber()->onKernelResponse($this->createResponseEvent($response));

        self::assertSame('no-referrer', $response->headers->get('Referrer-Policy'));
    }

    private function createRequestEvent(Request $request): RequestEvent
    {
        return new RequestEvent(
            self::createStub(HttpKernelInterface::class),
            $request,
            HttpKernelInterface::MAIN_REQUEST
        );
    }

    private function createResponseEvent(Response $response): ResponseEvent
    {
        return new ResponseEvent(
            self::createStub(HttpKernelInterface::class),
            new Request(),
            HttpKernelInterface::MAIN_REQUEST,
            $response
        );
    }
}
