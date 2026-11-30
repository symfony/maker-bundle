<?php

namespace App\Tests;

use App\Entity\User;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\Cookie;
use Symfony\Component\Security\Core\Authentication\Token\RememberMeToken;

class RegistrationFormTest extends WebTestCase
{
    public function testOnlyTheLoggedInUserVerifiesTheirEmail()
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/register');

        $form = $crawler->selectButton('Register')->form();
        $form['registration_form[email]'] = 'jr@rushlow.dev';
        $form['registration_form[plainPassword]'] = 'makeDockerComingSoon!';
        $form['registration_form[agreeTerms]'] = true;

        $client->submit($form);

        self::assertEmailCount(1);

        // Group "1" contains just the signed url from the email
        preg_match('/(http.*)(")/', self::getMailerMessage()->getHtmlBody(), $signedUrl);

        // the link alone does not verify the address: the user has to be logged in
        $client->request('GET', $signedUrl[1]);

        self::assertResponseStatusCodeSame(401);
        self::assertFalse(self::findUser()->isVerified());

        // a user remembered by a cookie has to log in again (IS_AUTHENTICATED_FULLY)
        self::storeToken($client, new RememberMeToken(self::findUser(), 'main'));
        $client->request('GET', $signedUrl[1]);

        self::assertResponseStatusCodeSame(401);
        self::assertFalse(self::findUser()->isVerified());

        $client->loginUser(self::findUser());
        $client->request('GET', $signedUrl[1]);

        self::assertResponseRedirects('/register');
        self::assertTrue(self::findUser()->isVerified());
    }

    private static function findUser(): User
    {
        return static::getContainer()->get('doctrine')->getRepository(User::class)->findOneBy(['email' => 'jr@rushlow.dev']);
    }

    /**
     * Same as KernelBrowser::loginUser(), which only creates a fully authenticated token.
     */
    private static function storeToken(KernelBrowser $client, RememberMeToken $token): void
    {
        $session = static::getContainer()->get('session.factory')->createSession();
        $session->set('_security_main', serialize($token));
        $session->save();

        $client->getCookieJar()->set(new Cookie($session->getName(), $session->getId()));
    }
}
