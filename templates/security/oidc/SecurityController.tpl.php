<?= "<?php\n" ?>

namespace <?= $namespace; ?>;

<?= $use_statements; ?>

class <?= $controller_name ?> extends AbstractController
{
    #[Route(path: '/login/failed', name: 'app_login_failed')]
    public function loginFailed(AuthenticationUtils $authenticationUtils): Response
    {
        return $this->render('<?= $template_path ?>/login_failed.html.twig', [
            'error' => $authenticationUtils->getLastAuthenticationError(),
        ]);
    }
}
