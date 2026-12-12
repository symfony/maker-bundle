<?= "<?php\n" ?>

namespace <?= $class_data->getNamespace(); ?>;

<?= $class_data->getUseStatements(); ?>

<?= $class_data->getClassDeclaration() ?>

{
    public const EDIT = 'POST_EDIT';
    public const VIEW = 'POST_VIEW';

    protected function supports(string $attribute, mixed $subject): bool
    {
        // replace with your own logic
        // https://symfony.com/doc/current/security/voters.html
        return in_array($attribute, [self::EDIT, self::VIEW])
            && $subject instanceof \App\Entity\<?= str_replace('Voter', '', $class_data->getClassName()) ?>;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): <?= $can_abstain ? '?bool' : 'bool' ?>

    {
        $user = $token->getUser();

<?php if ($can_abstain): ?>
        // abstain if the user isn't one this voter decides for (here, an
        // anonymous user): if no other voter decides, access is denied,
        // unless the "allow_if_all_abstain" security option is true
<?php else: ?>
        // if the user is anonymous, do not grant access
<?php endif ?>
        if (!$user instanceof UserInterface) {
            $vote?->addReason('The user must be logged in to access this resource.');

            return <?= $can_abstain ? 'null' : 'false' ?>;
        }

        // ... (check conditions and return true to grant permission) ...
        switch ($attribute) {
            case self::EDIT:
                // logic to determine if the user can EDIT
                // return true or false
                break;

            case self::VIEW:
                // logic to determine if the user can VIEW
                // return true or false
                break;
        }

        return <?= $can_abstain ? 'null' : 'false' ?>;
    }
}
