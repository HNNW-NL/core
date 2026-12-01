<?php

namespace App\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Exception\LogoutException;
use Symfony\Component\Security\Http\Event\LogoutEvent;

final class AccountSessionSecuritySubscriber implements EventSubscriberInterface
{
    public function __construct(private readonly UrlGeneratorInterface $router)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::RESPONSE => [
                // Remember session usage before Symfony saves it at priority -1000.
                ['markPrivateResponse', -128],
                ['protectPrivateResponse', -1024],
            ],
            KernelEvents::EXCEPTION => ['handleInvalidLogout', 8],
            // Symfony invalidates the session at priority 0; add the notice to the new session.
            LogoutEvent::class => ['confirmLogout', -64],
        ];
    }

    public function markPrivateResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $protectedPath = preg_match('~^/(?:account|auth|admin|org)(?:/|$)~', $request->getPathInfo());
        $usesSession = $request->hasPreviousSession()
            || ($request->hasSession(true) && $request->getSession()->isStarted());

        // Project pages and public layouts can also contain data from the current session.
        if ($protectedPath || $usesSession) {
            $request->attributes->set('_hnnw_private_response', true);
        }
    }

    public function protectPrivateResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest() || !$event->getRequest()->attributes->get('_hnnw_private_response', false)) {
            return;
        }

        $headers = $event->getResponse()->headers;
        $headers->set('Cache-Control', 'private, no-store, max-age=0, must-revalidate');
        $headers->set('Pragma', 'no-cache');
        $headers->set('Expires', 'Thu, 01 Jan 1970 00:00:00 GMT');
    }

    public function handleInvalidLogout(ExceptionEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || !$event->getThrowable() instanceof LogoutException
            || $request->attributes->get('_route') !== 'auth.logout' || !$request->isMethod('POST')) {
            return;
        }

        // Symfony has rejected the token before dispatching logout; keep the session intact.
        $request->getSession()->getFlashBag()->set('error', ['Uitloggen is niet gelukt. Het formulier is verlopen. Probeer het opnieuw.']);
        $event->setResponse(new RedirectResponse($this->router->generate('account.signoff'), Response::HTTP_SEE_OTHER));
    }

    public function confirmLogout(LogoutEvent $event): void
    {
        if ($event->getRequest()->attributes->get('_route') !== 'auth.logout' || $event->getToken() === null) {
            return;
        }

        $event->getRequest()->getSession()->getFlashBag()->add('logout_success', 'Je bent uitgelogd.');
    }
}
