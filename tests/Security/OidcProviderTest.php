<?php

/*
 * This file is part of the Symfony MakerBundle package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Symfony\Bundle\MakerBundle\Tests\Security;

use PHPUnit\Framework\TestCase;
use Symfony\Bundle\MakerBundle\Exception\RuntimeCommandException;
use Symfony\Bundle\MakerBundle\Security\OidcProvider;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\Security\Http\Oidc\OidcDiscovery;

class OidcProviderTest extends TestCase
{
    private const ISSUER = 'https://provider.example.com';

    protected function setUp(): void
    {
        if (!class_exists(OidcDiscovery::class)) {
            self::markTestSkipped('Requires Symfony 8.2+');
        }
    }

    public function testItProposesTheStrongestSettingsTheProviderAnnounces()
    {
        $provider = OidcProvider::discover(new MockHttpClient(new JsonMockResponse(self::metadata([
            'token_endpoint_auth_methods_supported' => ['client_secret_basic', 'private_key_jwt', 'client_secret_post', 'client_secret_jwt', 'tls_client_auth'],
            'token_endpoint_auth_signing_alg_values_supported' => ['RS256', 'ES256', 'HS256'],
            'id_token_signing_alg_values_supported' => ['RS256', 'EdDSA', 'PS256', 'none'],
            'response_modes_supported' => ['query', 'form_post'],
            'dpop_signing_alg_values_supported' => ['RS256', 'ES256'],
            'grant_types_supported' => ['authorization_code', 'refresh_token'],
            'end_session_endpoint' => self::ISSUER.'/logout',
            'backchannel_logout_supported' => true,
            'backchannel_logout_session_supported' => true,
            'registration_endpoint' => self::ISSUER.'/register',
        ]))), self::ISSUER);

        self::assertSame(self::ISSUER, $provider->getIssuer());
        self::assertSame(['private_key_jwt', 'client_secret_jwt', 'client_secret_basic', 'client_secret_post'], $provider->getClientAuthentications());
        self::assertSame('ES256', $provider->getClientAssertionAlgorithm('private_key_jwt'));
        self::assertSame('HS256', $provider->getClientAssertionAlgorithm('client_secret_jwt'));
        self::assertSame(['PS256', 'RS256'], $provider->getIdTokenAlgorithms());
        self::assertTrue($provider->supportsFormPost());
        self::assertSame('ES256', $provider->getDpopAlgorithm());
        self::assertTrue($provider->supportsRefreshTokens());
        self::assertTrue($provider->supportsEndSession());
        self::assertTrue($provider->supportsBackChannelLogout());
        self::assertTrue($provider->hasUserInfoEndpoint());
        self::assertTrue($provider->supportsRegistration());
        self::assertSame([], $provider->getWarnings());
    }

    public function testItFallsBackToTheDefaultsOfRfc8414()
    {
        $provider = OidcProvider::discover(new MockHttpClient(new JsonMockResponse(self::metadata([]))), self::ISSUER);

        self::assertSame(['client_secret_basic'], $provider->getClientAuthentications());
        self::assertNull($provider->getClientAssertionAlgorithm('private_key_jwt'));
        self::assertNull($provider->getClientAssertionAlgorithm('client_secret_jwt'));
        self::assertSame(['RS256'], $provider->getIdTokenAlgorithms());
        self::assertFalse($provider->supportsFormPost());
        self::assertNull($provider->getDpopAlgorithm());
        self::assertFalse($provider->supportsRefreshTokens());
        self::assertFalse($provider->supportsEndSession());
        self::assertFalse($provider->supportsBackChannelLogout());
        self::assertFalse($provider->supportsRegistration());
    }

    /**
     * @dataProvider getAssertionsWithoutAlgorithm
     */
    public function testItLeavesOutAnAssertionMethodWithoutAnAlgorithmToSignWith(string $method, string $algorithm)
    {
        $provider = OidcProvider::discover(new MockHttpClient(new JsonMockResponse(self::metadata([
            'token_endpoint_auth_methods_supported' => [$method, 'client_secret_basic'],
            'token_endpoint_auth_signing_alg_values_supported' => [$algorithm],
        ]))), self::ISSUER);

        self::assertSame(['client_secret_basic'], $provider->getClientAuthentications());
    }

    public static function getAssertionsWithoutAlgorithm(): \Generator
    {
        yield 'private_key_jwt with a MAC algorithm only' => ['private_key_jwt', 'HS256'];
        yield 'client_secret_jwt with a signature algorithm only' => ['client_secret_jwt', 'ES256'];
    }

    public function testItIgnoresABackChannelLogoutWithoutSessionId()
    {
        $provider = OidcProvider::discover(new MockHttpClient(new JsonMockResponse(self::metadata([
            'backchannel_logout_supported' => true,
        ]))), self::ISSUER);

        self::assertFalse($provider->supportsBackChannelLogout());
    }

    public function testItWarnsAboutWhatOidcLoginCannotDo()
    {
        $provider = OidcProvider::discover(new MockHttpClient(new JsonMockResponse(self::metadata([
            'code_challenge_methods_supported' => ['plain'],
            'require_pushed_authorization_requests' => true,
            'id_token_signing_alg_values_supported' => ['HS256'],
        ]))), self::ISSUER);

        self::assertCount(3, $provider->getWarnings());
    }

    public function testItRejectsAnotherIssuer()
    {
        $this->expectException(RuntimeCommandException::class);
        $this->expectExceptionMessage('does not match the configured issuer');

        OidcProvider::discover(new MockHttpClient(new JsonMockResponse(['issuer' => 'https://other.example.com'] + self::metadata([]))), self::ISSUER);
    }

    public function testItRejectsAnIssuerOverPlainHttp()
    {
        $this->expectException(RuntimeCommandException::class);
        $this->expectExceptionMessage('must use HTTPS');

        OidcProvider::discover(new MockHttpClient(), 'http://provider.example.com');
    }

    public function testItRegistersTheClient()
    {
        $requests = [];
        $httpClient = new MockHttpClient(static function (string $method, string $url, array $options) use (&$requests) {
            $requests[] = [$method, $url, $options];

            return self::ISSUER.'/register' === $url
                ? new JsonMockResponse(['client_id' => 'abc', 'client_secret' => 's3cr3t', 'token_endpoint_auth_method' => 'client_secret_basic'], ['http_code' => 201])
                : new JsonMockResponse(self::metadata(['registration_endpoint' => self::ISSUER.'/register']));
        });

        $information = OidcProvider::discover($httpClient, self::ISSUER)->register(['token_endpoint_auth_method' => 'client_secret_basic', 'redirect_uris' => ['https://localhost:8000/oidc/callback']], 'initial-token');

        self::assertSame('abc', $information['client_id']);
        [$method, , $options] = $requests[1];
        self::assertSame('POST', $method);
        self::assertContains('Authorization: Bearer initial-token', $options['headers']);
        self::assertSame(['token_endpoint_auth_method' => 'client_secret_basic', 'redirect_uris' => ['https://localhost:8000/oidc/callback']], json_decode($options['body'], true));
    }

    public function testItRegistersWithoutInitialAccessToken()
    {
        $requests = [];
        $httpClient = new MockHttpClient(static function (string $method, string $url, array $options) use (&$requests) {
            $requests[] = $options;

            return self::ISSUER.'/register' === $url
                ? new JsonMockResponse(['client_id' => 'abc', 'token_endpoint_auth_method' => 'private_key_jwt'], ['http_code' => 201])
                : new JsonMockResponse(self::metadata(['registration_endpoint' => self::ISSUER.'/register']));
        });

        OidcProvider::discover($httpClient, self::ISSUER)->register(['token_endpoint_auth_method' => 'private_key_jwt'], '');

        self::assertEmpty(preg_grep('/^Authorization:/i', $requests[1]['headers']));
    }

    /**
     * @dataProvider getRefusedRegistrations
     *
     * @param array<string, mixed> $clientMetadata
     */
    public function testItRejectsARegistration(array $clientMetadata, JsonMockResponse $response, string $expectedMessage)
    {
        $httpClient = new MockHttpClient(static fn (string $method, string $url) => self::ISSUER.'/register' === $url
            ? $response
            : new JsonMockResponse(self::metadata(['registration_endpoint' => self::ISSUER.'/register'])));

        $this->expectException(RuntimeCommandException::class);
        $this->expectExceptionMessage($expectedMessage);

        OidcProvider::discover($httpClient, self::ISSUER)->register($clientMetadata, 'initial-token');
    }

    public static function getRefusedRegistrations(): \Generator
    {
        $basic = ['token_endpoint_auth_method' => 'client_secret_basic'];
        $jwt = ['token_endpoint_auth_method' => 'client_secret_jwt', 'token_endpoint_auth_signing_alg' => 'HS256'];

        yield 'refused' => [$basic, new JsonMockResponse(['error' => 'invalid_token', 'error_description' => 'The initial access token expired.'], ['http_code' => 401]), 'The provider refused the registration (HTTP 401): The initial access token expired.'];
        yield 'no client_id' => [$basic, new JsonMockResponse(['client_secret' => 's3cr3t'], ['http_code' => 201]), 'without returning its "client_id"'];
        yield 'another method' => [$basic, new JsonMockResponse(['client_id' => 'abc', 'client_secret' => 's3cr3t', 'token_endpoint_auth_method' => 'client_secret_post'], ['http_code' => 201]), 'with "client_secret_post" as its "token_endpoint_auth_method" instead of "client_secret_basic"'];
        yield 'another assertion algorithm' => [$jwt, new JsonMockResponse(['client_id' => 'abc', 'client_secret' => 's3cr3t', 'token_endpoint_auth_signing_alg' => 'HS512'], ['http_code' => 201]), 'with "HS512" as its "token_endpoint_auth_signing_alg" instead of "HS256"'];
        yield 'no secret' => [$basic, new JsonMockResponse(['client_id' => 'abc'], ['http_code' => 201]), 'without returning its "client_secret"'];
        yield 'no secret to key the assertions with' => [$jwt, new JsonMockResponse(['client_id' => 'abc'], ['http_code' => 201]), 'without returning its "client_secret"'];
    }

    public function testItRefusesToRegisterAtAPlainHttpEndpoint()
    {
        $provider = OidcProvider::discover(new MockHttpClient(new JsonMockResponse(self::metadata(['registration_endpoint' => 'http://provider.example.com/register']))), self::ISSUER);

        $this->expectException(RuntimeCommandException::class);
        $this->expectExceptionMessage('must use HTTPS');

        $provider->register(['token_endpoint_auth_method' => 'client_secret_basic'], 'initial-token');
    }

    /**
     * @param array<string, mixed> $metadata
     *
     * @return array<string, mixed>
     */
    private static function metadata(array $metadata): array
    {
        return $metadata + [
            'issuer' => self::ISSUER,
            'authorization_endpoint' => self::ISSUER.'/authorize',
            'token_endpoint' => self::ISSUER.'/token',
            'userinfo_endpoint' => self::ISSUER.'/userinfo',
            'jwks_uri' => self::ISSUER.'/jwks',
            'response_types_supported' => ['code'],
            'subject_types_supported' => ['public'],
            'id_token_signing_alg_values_supported' => ['RS256'],
        ];
    }
}
