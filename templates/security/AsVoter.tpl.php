<?= "<?php\n" ?>

namespace <?= $class_data->getNamespace(); ?>;

<?= $class_data->getUseStatements(); ?>

<?= $class_data->getClassDeclaration() ?>

{
    public const EDIT = 'POST_EDIT';
    public const VIEW = 'POST_VIEW';

    #[AsVoter(self::EDIT)]
    public function canEdit(<?= $subject_type ?? 'mixed' ?> $<?= $subject_variable ?>, TokenInterface $token, ?Vote $vote): ?true
    {
        // replace with your own logic: return true to grant access, or null to abstain
        // (a rule that denies access declares ?false and returns false instead of true)
        // https://symfony.com/doc/current/security/voters.html
<?php if (null === $subject_type): ?>
        // type $<?= $subject_variable ?> with the class of your subjects to vote on them only
<?php endif ?>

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
    public function canView(<?= $subject_type ?? 'mixed' ?> $<?= $subject_variable ?>): ?true
    {
        // ... (check conditions and return true to grant permission) ...

        return null;
    }
}
