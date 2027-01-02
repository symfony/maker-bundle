<?php

/*
 * This file is part of the Symfony MakerBundle package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Symfony\Bundle\MakerBundle\Tests\Maker\Security;

use Symfony\Bundle\MakerBundle\Maker\Security\MakeOidcLogin;
use Symfony\Bundle\MakerBundle\Test\MakerTestCase;
use Symfony\Bundle\MakerBundle\Test\MakerTestRunner;
use Symfony\Component\Process\Process;

class MakeOidcLoginTest extends MakerTestCase
{
    private const FIXTURES = __DIR__.'/../../fixtures/security/make-oidc-login/expected';

    protected function getMakerClass(): string
    {
        return MakeOidcLogin::class;
    }

    public static function getTestDetails(): \Generator
    {
        yield 'generates_oidc_login_with_an_entity_using_defaults' => [self::buildMakerTest()
            ->addExtraDependencies('doctrine')
            ->run(static function (MakerTestRunner $runner) {
                self::skipBelowSymfony82($runner);

                $output = $runner->runMaker([
                    '', // controller name
                    '', // issuer of the provider
                    'y', // store the users in an entity
                    '', // entity name
                    '', // client authentication
                    '', // form_post
                    '', // refresh the access token
                    '', // DPoP
                    'y', // logout
                    'y', // log out of the provider
                    'y', // back-channel logout
                    'y', // tests
                ]);

                self::assertStringContainsString('Success', $output);
                self::assertStringContainsString('Run make:migration to create the table of the User entity.', $output);

                self::assertFileEquals(self::FIXTURES.'/SecurityController.php', $runner->getPath('src/Controller/SecurityController.php'));
                self::assertFileEquals(self::FIXTURES.'/login_failed.html.twig', $runner->getPath('templates/security/login_failed.html.twig'));
                self::assertFileEquals(self::FIXTURES.'/OidcUserProvider.php', $runner->getPath('src/Security/OidcUserProvider.php'));
                self::assertFileEquals(self::FIXTURES.'/UserRepository.php', $runner->getPath('src/Repository/UserRepository.php'));
                self::assertFileEquals(self::FIXTURES.'/OidcSessionEndedListener.php', $runner->getPath('src/Security/OidcSessionEndedListener.php'));

                self::assertFileEquals(self::FIXTURES.'/User.php', $runner->getPath('src/Entity/User.php'));

                $securityConfig = $runner->readYaml('config/packages/security.yaml');
                self::assertSame(['id' => 'App\Security\OidcUserProvider'], $securityConfig['security']['providers']['app_user_provider']);
                self::assertSame('app_user_provider', $securityConfig['security']['firewalls']['main']['provider']);
                self::assertSame([
                    'provider_uri' => '%env(OIDC_PROVIDER_URI)%',
                    'client_id' => '%env(OIDC_CLIENT_ID)%',
                    'client_authentication' => ['client_secret_basic' => '%env(OIDC_CLIENT_SECRET)%'],
                    'scope' => ['openid', 'profile', 'email'],
                    'failure_path' => 'app_login_failed',
                    'enable_end_session' => true,
                    'backchannel_logout' => true,
                ], $securityConfig['security']['firewalls']['main']['oidc_login']);
                self::assertSame(['path' => 'app_logout'], $securityConfig['security']['firewalls']['main']['logout']);

                self::assertStringContainsString("OIDC_PROVIDER_URI=\nOIDC_CLIENT_ID=\nOIDC_CLIENT_SECRET=\n", file_get_contents($runner->getPath('.env')));

                $runner->configureDatabase();
                $runner->runTests();
            }),
        ];

        yield 'generates_oidc_login_with_the_oidc_provider_non_interactively' => [self::buildMakerTest()
            ->run(static function (MakerTestRunner $runner) {
                self::skipBelowSymfony82($runner);

                $output = $runner->runMaker([], '--no-interaction --end-session --backchannel-logout --with-tests');

                self::assertStringContainsString('Success', $output);
                self::assertFileEquals(self::FIXTURES.'/SecurityController.php', $runner->getPath('src/Controller/SecurityController.php'));
                self::assertFileDoesNotExist($runner->getPath('src/Security/OidcUserProvider.php'));

                $securityConfig = $runner->readYaml('config/packages/security.yaml');
                self::assertSame(['oidc' => null], $securityConfig['security']['providers']['app_user_provider']);
                self::assertArrayNotHasKey('users_in_memory', $securityConfig['security']['providers']);
                self::assertSame(['openid', 'profile', 'email'], $securityConfig['security']['firewalls']['main']['oidc_login']['scope']);
                self::assertTrue($securityConfig['security']['firewalls']['main']['oidc_login']['enable_end_session']);
                self::assertSame(['path' => 'app_logout'], $securityConfig['security']['firewalls']['main']['logout']);

                $runner->runTests();
            }),
        ];

        yield 'generates_oidc_login_with_a_private_key_non_interactively' => [self::buildMakerTest()
            ->addExtraDependencies('doctrine')
            ->run(static function (MakerTestRunner $runner) {
                self::skipBelowSymfony82($runner);

                $output = $runner->runMaker([], '--no-interaction --user-entity=User --client-authentication=private_key_jwt --logout --with-tests');

                self::assertStringContainsString('Success', $output);
                self::assertStringContainsString('Register this public key at the provider', $output);
                self::assertFileEquals(self::FIXTURES.'/OidcUserProvider.php', $runner->getPath('src/Security/OidcUserProvider.php'));
                self::assertFileEquals(self::FIXTURES.'/UserRepository.php', $runner->getPath('src/Repository/UserRepository.php'));
                self::assertFileDoesNotExist($runner->getPath('src/Security/OidcSessionEndedListener.php'));

                $oidcLogin = $runner->readYaml('config/packages/security.yaml')['security']['firewalls']['main']['oidc_login'];
                self::assertSame(['private_key_jwt' => ['key' => '%env(OIDC_CLIENT_SIGNING_KEY)%', 'algorithm' => 'ES256']], $oidcLogin['client_authentication']);
                self::assertArrayNotHasKey('enable_end_session', $oidcLogin);
                self::assertArrayNotHasKey('backchannel_logout', $oidcLogin);

                self::assertStringContainsString("OIDC_CLIENT_SIGNING_KEY=\n", file_get_contents($runner->getPath('.env')));
                self::assertMatchesRegularExpression('/^OIDC_CLIENT_SIGNING_KEY=\'\{"alg":"ES256",.*"d":"[^"]+".*\}\'$/m', file_get_contents($runner->getPath('.env.local')));

                $runner->configureDatabase();
                $runner->runTests();
            }),
        ];

        yield 'generates_oidc_login_without_options_non_interactively' => [self::buildMakerTest()
            ->run(static function (MakerTestRunner $runner) {
                self::skipBelowSymfony82($runner);

                $runner->runMaker([], '--no-interaction');

                self::assertFileEquals(self::FIXTURES.'/SecurityControllerWithoutLogout.php', $runner->getPath('src/Controller/SecurityController.php'));
                self::assertFileDoesNotExist($runner->getPath('src/Security/OidcSessionEndedListener.php'));
                self::assertFileDoesNotExist($runner->getPath('tests/OidcLoginTest.php'));

                $firewall = $runner->readYaml('config/packages/security.yaml')['security']['firewalls']['main'];
                self::assertArrayNotHasKey('logout', $firewall);
                self::assertArrayNotHasKey('enable_end_session', $firewall['oidc_login']);
                self::assertArrayNotHasKey('backchannel_logout', $firewall['oidc_login']);
            }),
        ];

        yield 'generates_oidc_login_from_the_discovery_document_and_registers_the_client' => [self::buildMakerTest()
            ->addExtraDependencies('doctrine')
            ->run(static function (MakerTestRunner $runner) {
                self::skipBelowSymfony82($runner);

                self::withProvider(static function (string $baseUrl, string $log) use ($runner) {
                    $output = $runner->runMaker([], \sprintf('--no-interaction --provider-uri=%s/full --user-entity=User --form-post --refresh-access-token --dpop --end-session --backchannel-logout --register --with-tests', $baseUrl), envVars: ['OIDC_INITIAL_ACCESS_TOKEN' => 'initial-token']);

                    self::assertStringContainsString('as the client registered-client, for https://localhost:8000 only', $output);
                    if (80300 > $runner->getSymfonyVersion()) {
                        self::assertStringContainsString('cookie_samesite', $output);
                    } else {
                        self::assertStringNotContainsString('cookie_samesite', $output);
                    }

                    $oidcLogin = $runner->readYaml('config/packages/security.yaml')['security']['firewalls']['main']['oidc_login'];
                    self::assertSame(['private_key_jwt' => ['key' => '%env(OIDC_CLIENT_SIGNING_KEY)%', 'algorithm' => 'ES256']], $oidcLogin['client_authentication']);
                    self::assertSame(['openid', 'profile', 'email', 'offline_access'], $oidcLogin['scope']);
                    self::assertSame(['algorithms' => ['ES256']], $oidcLogin['id_token_signature']);
                    self::assertSame(['response_mode' => 'form_post'], $oidcLogin['authorization_params']);
                    self::assertSame(['key' => '%env(OIDC_DPOP_KEY)%', 'algorithm' => 'ES256'], $oidcLogin['dpop']);
                    self::assertTrue($oidcLogin['refresh_access_token']);

                    self::assertStringContainsString(\sprintf("OIDC_PROVIDER_URI=%s/full\n", $baseUrl), file_get_contents($runner->getPath('.env')));
                    $envLocal = file_get_contents($runner->getPath('.env.local'));
                    self::assertStringContainsString("OIDC_CLIENT_ID=registered-client\n", $envLocal);
                    self::assertStringContainsString("OIDC_REGISTRATION_ACCESS_TOKEN=registration-token\n", $envLocal);
                    self::assertStringContainsString(\sprintf("OIDC_REGISTRATION_CLIENT_URI=%s/full/register/registered-client\n", $baseUrl), $envLocal);
                    self::assertMatchesRegularExpression('/^OIDC_DPOP_KEY=\'\{"alg":"ES256",.*"d":"[^"]+".*\}\'$/m', $envLocal);

                    $registration = json_decode(file_get_contents($log), true);
                    self::assertSame('Bearer initial-token', $registration['authorization']);
                    self::assertSame(['client_name', 'application_type', 'redirect_uris', 'response_types', 'grant_types', 'scope', 'token_endpoint_auth_method', 'token_endpoint_auth_signing_alg', 'id_token_signed_response_alg', 'jwks', 'dpop_bound_access_tokens', 'post_logout_redirect_uris', 'backchannel_logout_uri', 'backchannel_logout_session_required'], array_keys($registration['metadata']));
                    self::assertSame('web', $registration['metadata']['application_type']);
                    self::assertSame('ES256', $registration['metadata']['token_endpoint_auth_signing_alg']);
                    self::assertSame(['https://localhost:8000/oidc/callback'], $registration['metadata']['redirect_uris']);
                    self::assertSame(['https://localhost:8000/'], $registration['metadata']['post_logout_redirect_uris']);
                    self::assertSame('https://localhost:8000/oidc/backchannel-logout', $registration['metadata']['backchannel_logout_uri']);
                    self::assertSame(['authorization_code', 'refresh_token'], $registration['metadata']['grant_types']);
                    self::assertSame('ES256', $registration['metadata']['id_token_signed_response_alg']);
                    self::assertTrue($registration['metadata']['dpop_bound_access_tokens']);
                    self::assertArrayNotHasKey('d', $registration['metadata']['jwks']['keys'][0]);
                });

                $runner->configureDatabase();
                $runner->runTests();
            }),
        ];

        yield 'registers_a_client_secret_jwt_client_with_every_other_option_non_interactively' => [self::buildMakerTest()
            ->run(static function (MakerTestRunner $runner) {
                self::skipBelowSymfony82($runner);

                self::withProvider(static function (string $baseUrl, string $log) use ($runner) {
                    $output = $runner->runMaker([], \sprintf('--no-interaction --firewall-name=main --controller-name=AuthController --provider-uri=%s/full --client-authentication=client_secret_jwt --logout --register --app-url=https://app.localhost:8443/ --with-tests', $baseUrl), envVars: ['OIDC_INITIAL_ACCESS_TOKEN' => 'initial-token']);

                    self::assertStringContainsString('as the client registered-client, for https://app.localhost:8443 only', $output);
                    self::assertFileExists($runner->getPath('src/Controller/AuthController.php'));
                    self::assertFileExists($runner->getPath('templates/auth/login_failed.html.twig'));

                    $oidcLogin = $runner->readYaml('config/packages/security.yaml')['security']['firewalls']['main']['oidc_login'];
                    self::assertSame(['client_secret_jwt' => ['secret' => '%env(OIDC_CLIENT_SECRET)%', 'algorithm' => 'HS256']], $oidcLogin['client_authentication']);
                    self::assertArrayNotHasKey('dpop', $oidcLogin);
                    self::assertArrayNotHasKey('authorization_params', $oidcLogin);

                    self::assertStringContainsString("OIDC_CLIENT_SECRET=registered-secret\n", file_get_contents($runner->getPath('.env.local')));
                    self::assertMatchesRegularExpression('/^OIDC_CLIENT_SECRET=[0-9a-f]{64}$/m', file_get_contents($runner->getPath('.env.test')));

                    $metadata = json_decode(file_get_contents($log), true)['metadata'];
                    self::assertSame('client_secret_jwt', $metadata['token_endpoint_auth_method']);
                    self::assertSame('HS256', $metadata['token_endpoint_auth_signing_alg']);
                    self::assertArrayNotHasKey('jwks', $metadata);
                    self::assertSame(['https://app.localhost:8443/oidc/callback'], $metadata['redirect_uris']);
                });

                $runner->runTests();
            }),
        ];

        yield 'rejects_an_insecure_app_url' => [self::buildMakerTest()
            ->run(static function (MakerTestRunner $runner) {
                self::skipBelowSymfony82($runner);

                $output = $runner->runMaker([], '--no-interaction --app-url=http://app.example.com', allowedToFail: true);

                self::assertStringContainsString('must be an origin over HTTPS', $output);
                self::assertArrayNotHasKey('oidc_login', $runner->readYaml('config/packages/security.yaml')['security']['firewalls']['main']);
            }),
        ];

        yield 'defaults_to_the_strongest_settings_the_provider_announces' => [self::buildMakerTest()
            ->run(static function (MakerTestRunner $runner) {
                self::skipBelowSymfony82($runner);

                self::withProvider(static function (string $baseUrl) use ($runner) {
                    $runner->runMaker([
                        '', // controller name
                        $baseUrl.'/full', // issuer of the provider
                        '', // client authentication
                        '', // form_post
                        '', // refresh the access token
                        '', // DPoP
                        '', // logout
                        '', // log out of the provider
                        '', // back-channel logout
                        'n', // register the client
                        'n', // tests
                    ]);

                    $oidcLogin = $runner->readYaml('config/packages/security.yaml')['security']['firewalls']['main']['oidc_login'];
                    self::assertSame(['private_key_jwt' => ['key' => '%env(OIDC_CLIENT_SIGNING_KEY)%', 'algorithm' => 'ES256']], $oidcLogin['client_authentication']);
                    self::assertSame(['key' => '%env(OIDC_DPOP_KEY)%', 'algorithm' => 'ES256'], $oidcLogin['dpop']);
                    self::assertArrayNotHasKey('refresh_access_token', $oidcLogin);
                    self::assertTrue($oidcLogin['enable_end_session']);
                    self::assertTrue($oidcLogin['backchannel_logout']);

                    if (80300 > $runner->getSymfonyVersion()) {
                        self::assertArrayNotHasKey('authorization_params', $oidcLogin);
                    } else {
                        self::assertSame(['response_mode' => 'form_post'], $oidcLogin['authorization_params']);
                    }
                });
            }),
        ];

        yield 'asks_only_what_the_provider_announces' => [self::buildMakerTest()
            ->run(static function (MakerTestRunner $runner) {
                self::skipBelowSymfony82($runner);

                self::withProvider(static function (string $baseUrl) use ($runner) {
                    $output = $runner->runMaker([
                        '', // controller name
                        $baseUrl.'/minimal', // issuer of the provider
                        'y', // logout
                        'n', // tests
                    ]);

                    self::assertStringContainsString('Success', $output);
                    self::assertStringNotContainsString('Client authentication method', $output);
                    self::assertStringNotContainsString('form_post', $output);
                    self::assertStringNotContainsString('DPoP', $output);
                    self::assertStringNotContainsString('RP-Initiated Logout', $output);
                    self::assertStringNotContainsString('Back-Channel Logout', $output);
                    self::assertStringNotContainsString('Dynamic Client Registration', $output);

                    $oidcLogin = $runner->readYaml('config/packages/security.yaml')['security']['firewalls']['main']['oidc_login'];
                    self::assertSame(['client_secret_basic' => '%env(OIDC_CLIENT_SECRET)%'], $oidcLogin['client_authentication']);
                    self::assertArrayNotHasKey('id_token_signature', $oidcLogin);
                    self::assertStringContainsString(\sprintf('Register the application at %s/minimal', $baseUrl), $output);
                });
            }),
        ];

        yield 'rejects_a_registration_the_provider_refuses' => [self::buildMakerTest()
            ->run(static function (MakerTestRunner $runner) {
                self::skipBelowSymfony82($runner);

                self::withProvider(static function (string $baseUrl) use ($runner) {
                    $output = $runner->runMaker([], \sprintf('--no-interaction --provider-uri=%s/full --register', $baseUrl), allowedToFail: true, envVars: ['OIDC_INITIAL_ACCESS_TOKEN' => 'stolen-token']);

                    self::assertStringContainsString('The provider refused the registration (HTTP 401)', $output);
                    self::assertArrayNotHasKey('oidc_login', $runner->readYaml('config/packages/security.yaml')['security']['firewalls']['main']);
                    self::assertFileDoesNotExist($runner->getPath('.env.local'));
                });
            }),
        ];

        yield 'rejects_an_option_the_provider_does_not_announce' => [self::buildMakerTest()
            ->run(static function (MakerTestRunner $runner) {
                self::skipBelowSymfony82($runner);

                self::withProvider(static function (string $baseUrl) use ($runner) {
                    $output = $runner->runMaker([], \sprintf('--no-interaction --provider-uri=%s/minimal --dpop', $baseUrl), allowedToFail: true);

                    self::assertStringContainsString('remove the "--dpop" option', $output);
                    self::assertArrayNotHasKey('oidc_login', $runner->readYaml('config/packages/security.yaml')['security']['firewalls']['main']);
                });
            }),
        ];

        yield 'rejects_a_registration_without_provider' => [self::buildMakerTest()
            ->run(static function (MakerTestRunner $runner) {
                self::skipBelowSymfony82($runner);

                $output = $runner->runMaker([], '--no-interaction --register', allowedToFail: true);

                self::assertStringContainsString('The "--register" option needs the issuer', $output);
            }),
        ];

        yield 'rejects_an_unknown_client_authentication' => [self::buildMakerTest()
            ->run(static function (MakerTestRunner $runner) {
                self::skipBelowSymfony82($runner);

                $output = $runner->runMaker([], '--no-interaction --client-authentication=tls_client_auth', allowedToFail: true);

                self::assertStringContainsString('The "--client-authentication" option must be one of', $output);
                self::assertStringContainsString('"tls_client_auth" given', $output);
                self::assertArrayNotHasKey('oidc_login', $runner->readYaml('config/packages/security.yaml')['security']['firewalls']['main']);
                self::assertFileDoesNotExist($runner->getPath('src/Controller/SecurityController.php'));
            }),
        ];

        yield 'rejects_an_existing_user_class' => [self::buildMakerTest()
            ->addExtraDependencies('doctrine')
            ->run(static function (MakerTestRunner $runner) {
                self::skipBelowSymfony82($runner);

                $runner->runConsole('make:user', [], 'User --is-entity --identity-property-name=email --with-password --no-interaction');

                $output = $runner->runMaker([], '--no-interaction --user-entity=User', allowedToFail: true);

                self::assertStringContainsString('"App\Entity\User" class already exists', $output);
                self::assertArrayNotHasKey('oidc_login', $runner->readYaml('config/packages/security.yaml')['security']['firewalls']['main']);
            }),
        ];

        yield 'rejects_an_existing_controller_before_writing_anything' => [self::buildMakerTest()
            ->addExtraDependencies('doctrine')
            ->run(static function (MakerTestRunner $runner) {
                self::skipBelowSymfony82($runner);

                $runner->writeFile('src/Controller/SecurityController.php', "<?php\n\nnamespace App\\Controller;\n\nclass SecurityController\n{\n}\n");

                $output = $runner->runMaker([], '--no-interaction --user-entity=User', allowedToFail: true);

                self::assertStringContainsString('already exists', $output);
                self::assertFileDoesNotExist($runner->getPath('src/Entity/User.php'));
                self::assertFileDoesNotExist($runner->getPath('src/Security/OidcUserProvider.php'));
                self::assertArrayNotHasKey('oidc_login', $runner->readYaml('config/packages/security.yaml')['security']['firewalls']['main']);
            }),
        ];

        yield 'rejects_an_existing_app_user_provider' => [self::buildMakerTest()
            ->addExtraDependencies('doctrine')
            ->run(static function (MakerTestRunner $runner) {
                self::skipBelowSymfony82($runner);

                $runner->runConsole('make:user', [], 'User --is-entity --identity-property-name=email --with-password --no-interaction');

                $output = $runner->runMaker([], '--no-interaction', allowedToFail: true);

                self::assertStringContainsString('A user provider named "app_user_provider"', $output);
                self::assertArrayNotHasKey('oidc_login', $runner->readYaml('config/packages/security.yaml')['security']['firewalls']['main']);
                self::assertFileDoesNotExist($runner->getPath('src/Controller/SecurityController.php'));
            }),
        ];

        yield 'rejects_a_firewall_that_already_logs_users_in' => [self::buildMakerTest()
            ->run(static function (MakerTestRunner $runner) {
                self::skipBelowSymfony82($runner);

                $runner->modifyYamlFile('config/packages/security.yaml', static function (array $config) {
                    $config['security']['firewalls']['main']['form_login'] = ['login_path' => 'app_login'];

                    return $config;
                });

                $output = $runner->runMaker([], '--no-interaction', allowedToFail: true);

                self::assertStringContainsString('The "main" firewall already logs users in', $output);
                self::assertArrayNotHasKey('oidc_login', $runner->readYaml('config/packages/security.yaml')['security']['firewalls']['main']);
            }),
        ];

        yield 'rejects_a_firewall_that_already_logs_users_in_before_asking_anything' => [self::buildMakerTest()
            ->run(static function (MakerTestRunner $runner) {
                self::skipBelowSymfony82($runner);

                $runner->modifyYamlFile('config/packages/security.yaml', static function (array $config) {
                    $config['security']['firewalls']['main']['form_login'] = ['login_path' => 'app_login'];

                    return $config;
                });

                $output = $runner->runMaker([], allowedToFail: true);

                self::assertStringContainsString('The "main" firewall already logs users in', $output);
                self::assertStringNotContainsString('Controller class name', $output);
            }),
        ];

        yield 'rejects_symfony_below_8_2' => [self::buildMakerTest()
            ->run(static function (MakerTestRunner $runner) {
                if (80200 <= $runner->getSymfonyVersion()) {
                    self::markTestSkipped('Requires Symfony < 8.2');
                }

                $output = $runner->runMaker([], '--no-interaction', allowedToFail: true);

                self::assertStringContainsString('needs SecurityBundle 8.2 or higher', $output);
            }),
        ];
    }

    /**
     * Serves tests/fixtures/security/make-oidc-login/provider.php with "php -S" while $test runs.
     *
     * @param \Closure(string, string): void $test receives the base URL and the file the registrations are logged in
     */
    private static function withProvider(\Closure $test): void
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $address = stream_socket_get_name($socket, false);
        fclose($socket);

        $log = tempnam(sys_get_temp_dir(), 'oidc_provider_');
        $server = new Process([\PHP_BINARY, '-S', $address, \dirname(self::FIXTURES).'/provider.php'], null, ['OIDC_PROVIDER_LOG' => $log]);
        $server->start();

        try {
            for ($attempt = 0; $attempt < 50 && !@fsockopen('127.0.0.1', (int) substr(strrchr($address, ':'), 1)); ++$attempt) {
                usleep(100000);
            }

            $test('http://'.$address, $log);
        } finally {
            $server->stop();
            @unlink($log);
        }
    }

    private static function skipBelowSymfony82(MakerTestRunner $runner): void
    {
        if (80200 > $runner->getSymfonyVersion()) {
            self::markTestSkipped('Requires Symfony 8.2+');
        }
    }
}
