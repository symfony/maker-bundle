<?php

namespace App\Security;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Security\Http\Event\TokenDeauthenticatedEvent;
use Symfony\Component\Security\Http\Exception\OidcSessionEndedException;

/**
 * Invalidates the session of a user whose session the provider ended, as logging out does.
 */
final class OidcSessionEndedListener
{
    #[AsEventListener]
    public function onTokenDeauthenticated(TokenDeauthenticatedEvent $event): void
    {
        if ($event->getException() instanceof OidcSessionEndedException) {
            $event->getRequest()->getSession()->invalidate();
        }
    }
}
