<?php

namespace App\Tests;

use App\Entity\User;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;

class LoginTest extends WebTestCase
{
    public function testLogin()
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/login');

        self::assertResponseStatusCodeSame(200, 'Failed to get \'/login\'.');

        $em = static::getContainer()->get('doctrine')->getManager();

        $user = (new User())
            ->setEmail('jr@rushlow.dev')
            ->setPassword('wordpass')
        ;

        $em->persist($user);
        $em->flush();

        $form = $crawler->filter('form')->form();

        $form->setValues([
            '_username' => 'jr@rushlow.dev',
            '_password' => 'badPass',
        ]);


        $client->submit($form);

        self::assertResponseStatusCodeSame(302, 'Login with bad password is not status 302');
        $client->followRedirect();
        self::assertResponseStatusCodeSame(200, 'Problem with redirect after entering a bad password.');
        self::assertStringContainsString('Invalid credentials', $client->getResponse()->getContent());

        $form->setValues([
            '_username' => 'jr@rushlow.dev',
            '_password' => 'wordpass',
        ]);

        $client->submit($form);

        self::assertInstanceOf(User::class, $this->getToken()->getUser());

{% if logout_with_button %}
        // the logout is triggered by a form: a link, which is a GET request, is refused
        $client->request('GET', '/logout');
        self::assertResponseStatusCodeSame(405);

        $client->request('GET', '/login');
        self::assertSelectorTextContains('body', 'You are logged in as jr@rushlow.dev.');
        $client->submitForm('Logout');
{% else %}
        $client->request('GET', '/logout');
{% endif %}
        self::assertNull($this->getToken());
    }

    private function getToken(): ?TokenInterface
    {
        $tokenStorage = static::getContainer()->get('security.token_storage');
        $tokenStorage->disableUsageTracking();

        return $tokenStorage->getToken();
    }
}
