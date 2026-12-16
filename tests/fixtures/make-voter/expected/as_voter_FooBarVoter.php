<?php

namespace App\Security\Voter;

use Symfony\Component\Security\Core\Attribute\AsVoter;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\User\UserInterface;

final class FooBarVoter
{
    public const EDIT = 'POST_EDIT';
    public const VIEW = 'POST_VIEW';

    #[AsVoter(self::EDIT)]
    public function canEdit(mixed $subject, TokenInterface $token, ?Vote $vote): ?true
    {
        // replace with your own logic: return true to grant access, or null to abstain
        // (a rule that denies access declares ?false and returns false instead of true)
        // https://symfony.com/doc/current/security/voters.html
        // type $subject with the class of your subjects to vote on them only

        $user = $token->getUser();

        // if the user is anonymous, do not grant access
        if (!$user instanceof UserInterface) {
            $vote?->addReason('The user must be logged in to access this resource.');

            return null;
        }

        // ... (check conditions and return true to grant permission) ...

        return null;
    }

    #[AsVoter(self::VIEW)]
    public function canView(mixed $subject): ?true
    {
        // ... (check conditions and return true to grant permission) ...

        return null;
    }
}
