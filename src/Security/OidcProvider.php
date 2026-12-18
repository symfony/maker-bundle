<?php

/*
 * This file is part of the Symfony MakerBundle package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Symfony\Bundle\MakerBundle\Security;

use Symfony\Bundle\MakerBundle\Exception\RuntimeCommandException;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\Oidc\OidcDiscovery;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * The discovery document of an OpenID Connect provider, read with the rules of oidc_login,
 * from which the strongest settings it announces are proposed.
 *
 * @author Florent Morselli <florent.morselli@spomky-labs.com>
 *
 * @internal
 */
final class OidcProvider
{
    /**
     * The client authentication methods the maker configures, the strongest first.
     */
    public const CLIENT_AUTHENTICATIONS = ['private_key_jwt', 'client_secret_jwt', 'client_secret_basic', 'client_secret_post'];

    /**
     * The signature algorithms oidc_login accepts, in the order they are preferred.
     */
    public const SIGNATURE_ALGORITHMS = ['ES256', 'PS256', 'RS256', 'ES384', 'PS384', 'RS384', 'ES512', 'PS512', 'RS512'];

    /**
     * The MAC algorithms oidc_login keys a "client_secret_jwt" assertion with, in the order they are preferred.
     */
    public const MAC_ALGORITHMS = ['HS256', 'HS384', 'HS512'];

    /**
     * @param array<string, mixed> $metadata
     */
    private function __construct(
        private HttpClientInterface $httpClient,
        private OidcDiscovery $discovery,
        private array $metadata,
    ) {
    }

    public static function discover(HttpClientInterface $httpClient, string $issuer): self
    {
        $discovery = new OidcDiscovery($httpClient, new ArrayAdapter(), issuer: $issuer, checkedEndpoints: ['authorization_endpoint', 'token_endpoint', 'jwks_uri']);

        try {
            return new self($httpClient, $discovery, $discovery->getConfiguration());
        } catch (AuthenticationException $e) {
            throw new RuntimeCommandException(\sprintf('The discovery document of "%s" cannot be used: %s', $issuer, $e->getMessage()), 0, $e);
        }
    }

    public function getIssuer(): string
    {
        return $this->metadata['issuer'];
    }

    /**
     * The client authentication methods both the provider and the maker support, the strongest first.
     *
     * @return list<string>
     */
    public function getClientAuthentications(): array
    {
        $supported = $this->getList('token_endpoint_auth_methods_supported') ?? ['client_secret_basic'];

        return array_values(array_filter(
            array_intersect(self::CLIENT_AUTHENTICATIONS, $supported),
            fn (string $method): bool => !\in_array($method, ['private_key_jwt', 'client_secret_jwt'], true) || null !== $this->getClientAssertionAlgorithm($method),
        ));
    }

    /**
     * The algorithm a "private_key_jwt" or "client_secret_jwt" assertion is signed with.
     */
    public function getClientAssertionAlgorithm(string $method): ?string
    {
        $algorithms = 'client_secret_jwt' === $method ? self::MAC_ALGORITHMS : self::SIGNATURE_ALGORITHMS;

        return array_values(array_intersect($algorithms, $this->getList('token_endpoint_auth_signing_alg_values_supported') ?? []))[0] ?? null;
    }

    /**
     * @return list<string>
     */
    public function getIdTokenAlgorithms(): array
    {
        return $this->getPreferredAlgorithms('id_token_signing_alg_values_supported');
    }

    public function supportsFormPost(): bool
    {
        return \in_array('form_post', $this->getList('response_modes_supported') ?? [], true);
    }

    public function getDpopAlgorithm(): ?string
    {
        return $this->getPreferredAlgorithms('dpop_signing_alg_values_supported')[0] ?? null;
    }

    public function supportsRefreshTokens(): bool
    {
        return \in_array('refresh_token', $this->getList('grant_types_supported') ?? ['authorization_code', 'implicit'], true);
    }

    public function supportsEndSession(): bool
    {
        return \is_string($this->metadata['end_session_endpoint'] ?? null);
    }

    /**
     * oidc_login only accepts logout tokens that carry a "sid".
     */
    public function supportsBackChannelLogout(): bool
    {
        return true === ($this->metadata['backchannel_logout_supported'] ?? false) && true === ($this->metadata['backchannel_logout_session_supported'] ?? false);
    }

    public function hasUserInfoEndpoint(): bool
    {
        return \is_string($this->metadata['userinfo_endpoint'] ?? null);
    }

    public function supportsRegistration(): bool
    {
        return \is_string($this->metadata['registration_endpoint'] ?? null);
    }

    /**
     * What the provider requires that oidc_login cannot do.
     *
     * @return list<string>
     */
    public function getWarnings(): array
    {
        $warnings = [];

        if (null !== ($methods = $this->getList('code_challenge_methods_supported')) && !\in_array('S256', $methods, true)) {
            $warnings[] = 'The provider does not announce the "S256" PKCE method, the one oidc_login sends.';
        }

        if (true === ($this->metadata['require_pushed_authorization_requests'] ?? false)) {
            $warnings[] = 'The provider requires pushed authorization requests (RFC 9126), which oidc_login does not send.';
        }

        if (!$this->getIdTokenAlgorithms()) {
            $warnings[] = \sprintf('The provider announces no ID token signature algorithm among "%s".', implode('", "', self::SIGNATURE_ALGORITHMS));
        }

        return $warnings;
    }

    /**
     * Registers a client (RFC 7591, Section 3) and returns the client information response.
     *
     * @param array<string, mixed> $clientMetadata
     *
     * @return array<string, mixed>
     */
    public function register(array $clientMetadata, ?string $initialAccessToken): array
    {
        try {
            $endpoint = $this->discovery->getSecureEndpoint('registration_endpoint');
        } catch (AuthenticationException $e) {
            throw new RuntimeCommandException(\sprintf('The client cannot be registered: %s', $e->getMessage()), 0, $e);
        }

        try {
            $response = $this->httpClient->request('POST', $endpoint, [
                'json' => $clientMetadata,
                'headers' => null !== $initialAccessToken && '' !== $initialAccessToken ? ['Authorization' => 'Bearer '.$initialAccessToken] : [],
                'max_redirects' => 0,
            ]);
            $status = $response->getStatusCode();
            $information = $response->toArray(false);
        } catch (ExceptionInterface $e) {
            throw new RuntimeCommandException(\sprintf('The registration endpoint "%s" did not answer: %s', $endpoint, $e->getMessage()), 0, $e);
        }

        if ($status < 200 || $status >= 300) {
            throw new RuntimeCommandException(\sprintf('The provider refused the registration (HTTP %d): %s', $status, \is_string($information['error_description'] ?? null) ? $information['error_description'] : ($information['error'] ?? 'no reason given')));
        }

        if (!\is_string($information['client_id'] ?? null) || '' === $information['client_id']) {
            throw new RuntimeCommandException('The provider registered the client without returning its "client_id".');
        }

        foreach (['token_endpoint_auth_method', 'token_endpoint_auth_signing_alg'] as $member) {
            if (isset($information[$member], $clientMetadata[$member]) && $information[$member] !== $clientMetadata[$member]) {
                throw new RuntimeCommandException(\sprintf('The provider registered the client "%s" with "%s" as its "%s" instead of "%s": delete it at the provider, or register it by hand.', $information['client_id'], $information[$member], $member, $clientMetadata[$member]));
            }
        }

        if (str_starts_with($clientMetadata['token_endpoint_auth_method'] ?? '', 'client_secret_') && !\is_string($information['client_secret'] ?? null)) {
            throw new RuntimeCommandException(\sprintf('The provider registered the client "%s" without returning its "client_secret".', $information['client_id']));
        }

        return $information;
    }

    /**
     * @return list<string>
     */
    private function getPreferredAlgorithms(string $member): array
    {
        return array_values(array_intersect(self::SIGNATURE_ALGORITHMS, $this->getList($member) ?? []));
    }

    /**
     * @return list<string>|null null when the provider does not announce the member
     */
    private function getList(string $member): ?array
    {
        if (!\is_array($this->metadata[$member] ?? null)) {
            return null;
        }

        return array_values(array_filter($this->metadata[$member], \is_string(...)));
    }
}
