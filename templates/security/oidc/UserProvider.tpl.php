<?= "<?php\n" ?>

namespace <?= $namespace; ?>;

<?= $use_statements; ?>

/**
 * Loads the users by the "sub" claim of the provider, and creates them on their first login.
 *
 * @implements AttributesBasedUserProviderInterface<<?= $user_short_name ?>>
 */
final class <?= $class_name ?> implements AttributesBasedUserProviderInterface
{
    public function __construct(
        private <?= $repository_short_name ?> $userRepository,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * $attributes holds the claims of the provider when the user logs in, kept on the user for the
     * session only; it is empty when another feature loads the user (e.g. switch_user), which never
     * creates one.
     */
    public function loadUserByIdentifier(string $identifier, array $attributes = []): <?= $user_short_name."\n" ?>
    {
        $user = $this->userRepository->findOneByIdentifier($identifier);

        if (null === $user) {
            if (!$attributes) {
                $exception = new UserNotFoundException();
                $exception->setUserIdentifier($identifier);

                throw $exception;
            }

            $user = (new <?= $user_short_name ?>())->setSub($identifier);
            $this->entityManager->persist($user);
            $this->entityManager->flush();
        }

        return $user->setClaims($attributes);
    }

    /**
     * Reloads the user from the database, with the claims the session kept.
     */
    public function refreshUser(UserInterface $user): <?= $user_short_name."\n" ?>
    {
        if (!$user instanceof <?= $user_short_name ?>) {
            throw new UnsupportedUserException(\sprintf('Invalid user class "%s".', $user::class));
        }

        return $this->loadUserByIdentifier($user->getUserIdentifier())->setClaims($user->getClaims());
    }

    public function supportsClass(string $class): bool
    {
        return <?= $user_short_name ?>::class === $class || is_subclass_of($class, <?= $user_short_name ?>::class);
    }
}
