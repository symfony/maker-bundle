<?php

namespace App\Security;

use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\AttributesBasedUserProviderInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Loads the users by the "sub" claim of the provider, and creates them on their first login.
 *
 * @implements AttributesBasedUserProviderInterface<User>
 */
final class OidcUserProvider implements AttributesBasedUserProviderInterface
{
    public function __construct(
        private UserRepository $userRepository,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * $attributes holds the claims of the provider when the user logs in, kept on the user for the
     * session only; it is empty when another feature loads the user (e.g. switch_user), which never
     * creates one.
     */
    public function loadUserByIdentifier(string $identifier, array $attributes = []): User
    {
        $user = $this->userRepository->findOneByIdentifier($identifier);

        if (null === $user) {
            if (!$attributes) {
                $exception = new UserNotFoundException();
                $exception->setUserIdentifier($identifier);

                throw $exception;
            }

            $user = (new User())->setSub($identifier);
            $this->entityManager->persist($user);
            $this->entityManager->flush();
        }

        return $user->setClaims($attributes);
    }

    /**
     * Reloads the user from the database, with the claims the session kept.
     */
    public function refreshUser(UserInterface $user): User
    {
        if (!$user instanceof User) {
            throw new UnsupportedUserException(\sprintf('Invalid user class "%s".', $user::class));
        }

        return $this->loadUserByIdentifier($user->getUserIdentifier())->setClaims($user->getClaims());
    }

    public function supportsClass(string $class): bool
    {
        return User::class === $class || is_subclass_of($class, User::class);
    }
}
