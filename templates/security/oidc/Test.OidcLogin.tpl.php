<?= "<?php\n" ?>
namespace App\Tests;

<?= $use_statements ?>

/**
 * Logs users in through a simulated provider: a MockHttpClient serves its discovery document,
 * its keys, and its token and UserInfo endpoints.
 */
class OidcLoginTest extends WebTestCase
{
    private const ISSUER = '<?= $provider_uri ?>';
    private const CLIENT_ID = '<?= $client_id ?>';
    private const SUBJECT = '248289761001';
    private const EMAIL = 'jane@example.com';
    private const PROVIDER_SESSION = 'provider-session';

    private KernelBrowser $client;
    private JWK $providerKey;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
<?php if (str_starts_with($id_token_algorithm, 'ES')): ?>
        $this->providerKey = JWKFactory::createECKey('<?= ['ES256' => 'P-256', 'ES384' => 'P-384', 'ES512' => 'P-521'][$id_token_algorithm] ?>', ['alg' => '<?= $id_token_algorithm ?>', 'use' => 'sig', 'kid' => 'provider-key']);
<?php else: ?>
        $this->providerKey = JWKFactory::createRSAKey(2048, ['alg' => '<?= $id_token_algorithm ?>', 'use' => 'sig', 'kid' => 'provider-key']);
<?php endif ?>

        static::getContainer()->set('http_client', new MockHttpClient($this->provider(...)));
<?php if ($user_short_name): ?>

        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        foreach ($entityManager->getRepository(<?= $user_short_name ?>::class)->findAll() as $user) {
            $entityManager->remove($user);
        }

        $entityManager->flush();
<?php endif ?>
    }

    public function testLogin(): void
    {
        $this->logIn();

        self::assertResponseRedirects('/');
        self::assertSame(self::SUBJECT, static::getContainer()->get('security.token_storage')->getToken()?->getUserIdentifier());
<?php if ($user_short_name): ?>
        self::assertNotNull(static::getContainer()->get(EntityManagerInterface::class)->getRepository(<?= $user_short_name ?>::class)->findOneBy(['sub' => self::SUBJECT]));
<?php endif ?>

        $this->client->request('GET', '/login/failed');

<?php if ($user_short_name): ?>
        self::assertSame(self::EMAIL, static::getContainer()->get('security.token_storage')->getToken()?->getUser()->getClaims()['email'] ?? null);
<?php else: ?>
        self::assertSame(self::EMAIL, static::getContainer()->get('security.token_storage')->getToken()?->getUser()->getEmail());
<?php endif ?>
    }

    public function testLoginFailsWhenTheStateDoesNotMatch(): void
    {
        $this->client->request('GET', '/oidc/start');
        $this->client->request('<?= $form_post ? 'POST' : 'GET' ?>', '/oidc/callback', ['code' => 'code', 'state' => 'forged']);

        self::assertResponseRedirects('/login/failed');
        $this->client->followRedirect();

        self::assertSelectorExists('.alert-danger');
    }
<?php if ($logout): ?>

    public function testLogout(): void
    {
        $this->logIn();
        $this->client->request('GET', '/logout');

<?php if ($end_session): ?>
        $location = (string) $this->client->getResponse()->headers->get('Location');
        self::assertStringStartsWith(self::ISSUER.'/logout?', $location);
        self::assertStringContainsString('id_token_hint=', $location);
<?php else: ?>
        self::assertResponseRedirects('/');
<?php endif ?>
    }
<?php endif ?>
<?php if ($backchannel_logout): ?>

    public function testBackChannelLogout(): void
    {
        $this->logIn();

        $this->client->request('POST', '/oidc/backchannel-logout', ['logout_token' => $this->sign([
            'iss' => self::ISSUER,
            'aud' => self::CLIENT_ID,
            'iat' => time(),
            'exp' => time() + 120,
            'jti' => bin2hex(random_bytes(16)),
            'sid' => self::PROVIDER_SESSION,
            'events' => ['http://schemas.openid.net/event/backchannel-logout' => new \stdClass()],
        ], 'logout+jwt')]);

        self::assertResponseIsSuccessful();

        $this->client->request('GET', '/login/failed');

        self::assertNull(static::getContainer()->get('security.token_storage')->getToken());
    }
<?php endif ?>

    /**
     * Starts the flow, then comes back from the provider with a code that carries the nonce,
     * which the simulated token endpoint puts in the ID token.
     */
    private function logIn(): void
    {
        $this->client->request('GET', '/oidc/start');

        $authorizationUrl = (string) $this->client->getResponse()->headers->get('Location');
        self::assertStringStartsWith(self::ISSUER.'/authorize?', $authorizationUrl);

        parse_str((string) parse_url($authorizationUrl, \PHP_URL_QUERY), $parameters);
        self::assertSame('S256', $parameters['code_challenge_method']);
<?php if ($form_post): ?>
        self::assertSame('form_post', $parameters['response_mode']);
<?php endif ?>
<?php if ($refresh_access_token): ?>
        self::assertContains('offline_access', explode(' ', $parameters['scope']));
<?php endif ?>
<?php if ($dpop): ?>
        self::assertArrayHasKey('dpop_jkt', $parameters);
<?php endif ?>

        $this->client->request('<?= $form_post ? 'POST' : 'GET' ?>', '/oidc/callback', [
            'code' => $parameters['nonce'],
            'state' => $parameters['state'],
        ]);
    }

    private function provider(string $method, string $url, array $options): ResponseInterface
    {
        return match ($url) {
            self::ISSUER.'/.well-known/openid-configuration' => new JsonMockResponse([
                'issuer' => self::ISSUER,
                'authorization_endpoint' => self::ISSUER.'/authorize',
                'token_endpoint' => self::ISSUER.'/token',
                'userinfo_endpoint' => self::ISSUER.'/userinfo',
                'jwks_uri' => self::ISSUER.'/jwks',
                'end_session_endpoint' => self::ISSUER.'/logout',
                'response_types_supported' => ['code'],
                'subject_types_supported' => ['public'],
                'id_token_signing_alg_values_supported' => ['<?= $id_token_algorithm ?>'],
            ]),
            self::ISSUER.'/jwks' => new JsonMockResponse(['keys' => [$this->providerKey->toPublic()->all()]]),
            self::ISSUER.'/token' => new JsonMockResponse([
                'access_token' => 'access-token',
                'token_type' => '<?= $dpop ? 'DPoP' : 'Bearer' ?>',
                'expires_in' => 300,
<?php if ($refresh_access_token): ?>
                'refresh_token' => 'refresh-token',
<?php endif ?>
                'id_token' => $this->idToken($options['body']),
            ]),
            self::ISSUER.'/userinfo' => new JsonMockResponse(['sub' => self::SUBJECT, 'email' => self::EMAIL]),
            default => throw new \LogicException(\sprintf('The simulated provider does not serve "%s %s".', $method, $url)),
        };
    }

    private function idToken(string $tokenRequestBody): string
    {
        parse_str($tokenRequestBody, $tokenRequest);

        return $this->sign([
            'iss' => self::ISSUER,
            'sub' => self::SUBJECT,
            'aud' => self::CLIENT_ID,
            'iat' => time(),
            'exp' => time() + 300,
            'nonce' => $tokenRequest['code'],
            'sid' => self::PROVIDER_SESSION,
            'email' => self::EMAIL,
        ], 'JWT');
    }

    private function sign(array $claims, string $type): string
    {
        $jws = (new JWSBuilder(new AlgorithmManager([new <?= $id_token_algorithm ?>()])))
            ->create()
            ->withPayload(json_encode($claims))
            ->addSignature($this->providerKey, ['alg' => '<?= $id_token_algorithm ?>', 'kid' => $this->providerKey->get('kid'), 'typ' => $type])
            ->build();

        return (new CompactSerializer())->serialize($jws, 0);
    }
}
