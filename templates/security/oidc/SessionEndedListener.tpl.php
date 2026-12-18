<?= "<?php\n" ?>

namespace <?= $namespace; ?>;

<?= $use_statements; ?>

/**
 * Invalidates the session of a user whose session the provider ended, as logging out does.
 */
final class <?= $class_name."\n" ?>
{
    #[AsEventListener]
    public function onTokenDeauthenticated(TokenDeauthenticatedEvent $event): void
    {
        if ($event->getException() instanceof OidcSessionEndedException) {
            $event->getRequest()->getSession()->invalidate();
        }
    }
}
