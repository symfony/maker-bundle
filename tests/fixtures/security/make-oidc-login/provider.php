<?php

/*
 * This file is part of the Symfony MakerBundle package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

/**
 * A provider served by "php -S" for the tests of make:security:oidc. The first segment of the
 * path is the issuer of a profile: "full" announces every feature and registers clients with
 * the "initial-token" initial access token, "minimal" only announces what discovery requires.
 * Each registration request is appended to the file named by OIDC_PROVIDER_LOG.
 */
$path = (string) parse_url($_SERVER['REQUEST_URI'], \PHP_URL_PATH);
[$profile, $endpoint] = explode('/', ltrim($path, '/'), 2) + ['', ''];
$issuer = 'http://'.$_SERVER['HTTP_HOST'].'/'.$profile;

$respond = static function (int $status, array $body): void {
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($body, \JSON_UNESCAPED_SLASHES);
};

$metadata = [
    'issuer' => $issuer,
    'authorization_endpoint' => $issuer.'/authorize',
    'token_endpoint' => $issuer.'/token',
    'userinfo_endpoint' => $issuer.'/userinfo',
    'jwks_uri' => $issuer.'/jwks',
    'response_types_supported' => ['code'],
    'subject_types_supported' => ['public'],
    'id_token_signing_alg_values_supported' => ['RS256'],
];

if ('full' === $profile) {
    $metadata += [
        'registration_endpoint' => $issuer.'/register',
        'end_session_endpoint' => $issuer.'/logout',
        'token_endpoint_auth_methods_supported' => ['client_secret_basic', 'private_key_jwt', 'client_secret_jwt'],
        'token_endpoint_auth_signing_alg_values_supported' => ['RS256', 'ES256', 'HS256'],
        'response_modes_supported' => ['query', 'form_post'],
        'grant_types_supported' => ['authorization_code', 'refresh_token'],
        'dpop_signing_alg_values_supported' => ['ES256'],
        'code_challenge_methods_supported' => ['S256'],
        'backchannel_logout_supported' => true,
        'backchannel_logout_session_supported' => true,
    ];
    $metadata['id_token_signing_alg_values_supported'] = ['RS256', 'ES256'];
} elseif ('minimal' !== $profile) {
    $respond(404, ['error' => 'unknown profile']);

    return;
}

if ('.well-known/openid-configuration' === $endpoint && 'GET' === $_SERVER['REQUEST_METHOD']) {
    $respond(200, $metadata);

    return;
}

if ('register' === $endpoint && 'POST' === $_SERVER['REQUEST_METHOD'] && isset($metadata['registration_endpoint'])) {
    $request = json_decode((string) file_get_contents('php://input'), true);
    file_put_contents((string) getenv('OIDC_PROVIDER_LOG'), json_encode(['authorization' => $_SERVER['HTTP_AUTHORIZATION'] ?? null, 'metadata' => $request])."\n", \FILE_APPEND);

    if ('Bearer initial-token' !== ($_SERVER['HTTP_AUTHORIZATION'] ?? null)) {
        $respond(401, ['error' => 'invalid_token', 'error_description' => 'The initial access token is not valid.']);

        return;
    }

    $information = ['client_id' => 'registered-client', 'registration_access_token' => 'registration-token', 'registration_client_uri' => $issuer.'/register/registered-client'] + $request;
    if ('private_key_jwt' !== $request['token_endpoint_auth_method']) {
        $information['client_secret'] = 'registered-secret';
    }

    $respond(201, $information);

    return;
}

$respond(404, ['error' => 'not served']);
