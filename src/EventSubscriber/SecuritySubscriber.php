<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Request and response hardening that applies to the whole site
 */
final class SecuritySubscriber implements EventSubscriberInterface
{
    /**
     * Added to every response unless it already has the header
     */
    private const array SECURITY_HEADERS = [
        // No site may show our pages in a frame (clickjacking)
        'X-Frame-Options' => 'DENY',
        'Content-Security-Policy' => "frame-ancestors 'none'",
        // Browsers must not guess a different content type, e.g. run a text response as a script
        'X-Content-Type-Options' => 'nosniff',
        // Other sites only see our origin, never the path of the page a link was clicked on
        'Referrer-Policy' => 'strict-origin-when-cross-origin',
    ];

    /**
     * Rejects state-changing /game/api requests without the X-Requested-With header that our fetch() wrapper
     * (public/js/world/api-fetch.js) adds: other sites can't add that header without CORS, which we don't allow,
     * so this blocks cross-site request forgery even when a browser sends the session cookie along
     */
    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        if ($request->isMethodSafe() || !str_starts_with($request->getPathInfo(), '/game/api/')) {
            return;
        }

        if (!$request->isXmlHttpRequest()) {
            $event->setResponse(new JsonResponse(
                ['success' => false, 'message' => 'Invalid request, please reload the page and try again.'],
                Response::HTTP_FORBIDDEN
            ));
        }
    }

    public function onKernelResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $headers = $event->getResponse()->headers;
        foreach (self::SECURITY_HEADERS as $name => $value) {
            if (!$headers->has($name)) {
                $headers->set($name, $value);
            }
        }
    }

    #[\Override]
    public static function getSubscribedEvents(): array
    {
        return [
            // After routing (32), before the firewall (8) and the request transaction (PlayerRequestSubscriber, 0)
            KernelEvents::REQUEST => ['onKernelRequest', 10],
            KernelEvents::RESPONSE => 'onKernelResponse',
        ];
    }
}
