<?php

/*
 * This file is part of the Symfony MakerBundle package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Symfony\Bundle\MakerBundle\Maker\Security;

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Doctrine\ORM\EntityManagerInterface;
use Jose\Component\Core\AlgorithmManager;
use Jose\Component\Core\JWK;
use Jose\Component\KeyManagement\JWKFactory;
use Jose\Component\Signature\JWSBuilder;
use Jose\Component\Signature\Serializer\CompactSerializer;
use PhpParser\Builder\Param;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Bundle\MakerBundle\ConsoleStyle;
use Symfony\Bundle\MakerBundle\DependencyBuilder;
use Symfony\Bundle\MakerBundle\Doctrine\EntityClassGenerator;
use Symfony\Bundle\MakerBundle\Doctrine\ORMDependencyBuilder;
use Symfony\Bundle\MakerBundle\Exception\RuntimeCommandException;
use Symfony\Bundle\MakerBundle\FileManager;
use Symfony\Bundle\MakerBundle\Generator;
use Symfony\Bundle\MakerBundle\InputConfiguration;
use Symfony\Bundle\MakerBundle\Maker\AbstractMaker;
use Symfony\Bundle\MakerBundle\Maker\Common\CanGenerateTestsTrait;
use Symfony\Bundle\MakerBundle\Security\InteractiveSecurityHelper;
use Symfony\Bundle\MakerBundle\Security\OidcProvider;
use Symfony\Bundle\MakerBundle\Security\SecurityConfigUpdater;
use Symfony\Bundle\MakerBundle\Security\SecurityControllerBuilder;
use Symfony\Bundle\MakerBundle\Security\UserClassBuilder;
use Symfony\Bundle\MakerBundle\Security\UserClassConfiguration;
use Symfony\Bundle\MakerBundle\Util\ClassSourceManipulator;
use Symfony\Bundle\MakerBundle\Util\UseStatementGenerator;
use Symfony\Bundle\MakerBundle\Util\YamlSourceManipulator;
use Symfony\Bundle\MakerBundle\Validator;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\AttributesBasedUserProviderInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;
use Symfony\Component\Security\Http\Event\TokenDeauthenticatedEvent;
use Symfony\Component\Security\Http\Exception\OidcSessionEndedException;
use Symfony\Component\Security\Http\Oidc\OidcDiscovery;
use Symfony\Component\Yaml\Yaml;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Generates the code needed to log users in with the oidc_login authenticator of SecurityBundle 8.2+.
 *
 * Given the issuer of the provider, it reads its discovery document to propose the strongest
 * settings the provider announces, and can register the client there (RFC 7591).
 *
 * @see https://symfony.com/doc/current/security/oidc_login.html
 *
 * @author Florent Morselli <florent.morselli@spomky-labs.com>
 *
 * @internal
 */
final class MakeOidcLogin extends AbstractMaker
{
    use CanGenerateTestsTrait;

    private const SECURITY_CONFIG_PATH = 'config/packages/security.yaml';
    private const OIDC_LOGIN_FACTORY = 'Symfony\Bundle\SecurityBundle\DependencyInjection\Security\Factory\OidcLoginFactory';
    private const GENERIC_CLIENT_AUTHENTICATIONS = ['client_secret_basic', 'private_key_jwt', 'client_secret_jwt', 'client_secret_post'];
    private const INTERACTIVE_AUTHENTICATORS = ['form_login', 'form_login_ldap', 'json_login', 'json_login_ldap', 'http_basic', 'http_basic_ldap', 'login_link', 'custom_authenticator', 'custom_authenticators', 'oidc_login'];
    private const DEFAULT_APP_URL = 'https://localhost:8000';
    private const FORM_POST_RELAY = 'Symfony\Component\Security\Http\Firewall\OidcCallbackRelayListener';
    private const TEST_PROVIDER_URI = 'https://provider.example.com';
    private const TEST_CLIENT_ID = 'test-client';

    /**
     * The providers already discovered, by issuer, so that interact() and generate() read each document once.
     *
     * @var array<string, OidcProvider>
     */
    private array $discoveredProviders = [];

    public function __construct(
        private FileManager $fileManager,
        private SecurityConfigUpdater $securityConfigUpdater,
        private SecurityControllerBuilder $securityControllerBuilder,
        private UserClassBuilder $userClassBuilder,
        private EntityClassGenerator $entityClassGenerator,
    ) {
    }

    public static function getCommandName(): string
    {
        return 'make:security:oidc';
    }

    public static function getCommandDescription(): string
    {
        return 'Generate the code needed to log users in with an OpenID Connect provider';
    }

    public function configureCommand(Command $command, InputConfiguration $inputConfig): void
    {
        $command
            ->addOption('controller-name', null, InputOption::VALUE_REQUIRED, 'The controller class name (e.g. <fg=yellow>SecurityController</>)')
            ->addOption('firewall-name', null, InputOption::VALUE_REQUIRED, 'The firewall to update')
            ->addOption('provider-uri', null, InputOption::VALUE_REQUIRED, 'The issuer URL, whose discovery document sets the defaults (e.g. <fg=yellow>https://accounts.example.com</>)')
            ->addOption('user-entity', null, InputOption::VALUE_REQUIRED, 'The Doctrine entity to create, which keeps only the <fg=yellow>sub</> claim (e.g. <fg=yellow>User</>); without it, the built-in <fg=yellow>oidc</> provider creates the users')
            ->addOption('client-authentication', null, InputOption::VALUE_REQUIRED, 'The client authentication method: <fg=yellow>private_key_jwt</>, <fg=yellow>client_secret_jwt</>, <fg=yellow>client_secret_basic</> or <fg=yellow>client_secret_post</>')
            ->addOption('form-post', null, InputOption::VALUE_NONE, 'Receive the authorization response by POST (form_post)')
            ->addOption('refresh-access-token', null, InputOption::VALUE_NONE, 'Renew the access token with a refresh token')
            ->addOption('dpop', null, InputOption::VALUE_NONE, 'Bind the access tokens to a key (DPoP)')
            ->addOption('logout', null, InputOption::VALUE_NONE, 'Generate a <fg=yellow>/logout</> URL')
            ->addOption('end-session', null, InputOption::VALUE_NONE, 'Also log users out of the provider (RP-Initiated Logout); implies <fg=yellow>--logout</>')
            ->addOption('backchannel-logout', null, InputOption::VALUE_NONE, 'Log users out when their provider session ends (Back-Channel Logout)')
            ->addOption('register', null, InputOption::VALUE_NONE, 'Register the client at the provider (Dynamic Client Registration), with the initial access token of <fg=yellow>OIDC_INITIAL_ACCESS_TOKEN</>')
            ->addOption('app-url', null, InputOption::VALUE_REQUIRED, \sprintf('The URL of the application in development (default: <fg=yellow>%s</>)', self::DEFAULT_APP_URL))
            ->setHelp($this->getHelpFileContents('security/MakeOidcLogin.txt'))
        ;

        $this->configureCommandWithTestsOption($command);
    }

    public function configureDependencies(DependencyBuilder $dependencies, ?InputInterface $input = null): void
    {
        $dependencies->addClassDependency(SecurityBundle::class, 'security');
        $dependencies->addClassDependency(TwigBundle::class, 'twig');
        $dependencies->addClassDependency(Yaml::class, 'yaml');
        $dependencies->addClassDependency(HttpClient::class, 'symfony/http-client');
        $dependencies->addClassDependency(JWSBuilder::class, 'web-token/jwt-library');

        if (null !== $input && $input->getOption('user-entity')) {
            ORMDependencyBuilder::buildDependencies($dependencies);
        }
    }

    public function interact(InputInterface $input, ConsoleStyle $io, Command $command): void
    {
        $this->checkOidcLoginIsAvailable();
        $securityData = $this->readSecurityData();

        if (!$input->getOption('firewall-name')) {
            $input->setOption('firewall-name', (new InteractiveSecurityHelper())->guessFirewallName($io, $securityData));
        }

        $this->checkFirewallIsFree($securityData, $input->getOption('firewall-name'));
        $this->checkUserProviderIsFree($securityData);

        if (!$input->getOption('controller-name')) {
            $input->setOption('controller-name', $io->ask(
                'Controller class name',
                'SecurityController',
                Validator::validateClassName(...)
            ));
        }

        if (null === $input->getOption('provider-uri')) {
            $input->setOption('provider-uri', $io->ask(
                'Issuer URL of the provider (empty to set <fg=yellow>OIDC_PROVIDER_URI</> later)',
                null,
                function (?string $issuer): ?string {
                    if (null !== $issuer && '' !== trim($issuer)) {
                        $this->discover(trim($issuer));
                    }

                    return null !== $issuer ? trim($issuer) : null;
                }
            ));
        }

        $provider = $input->getOption('provider-uri') ? $this->discover($input->getOption('provider-uri')) : null;

        foreach ($provider?->getWarnings() ?? [] as $warning) {
            $io->warning($warning);
        }

        if (!$input->getOption('user-entity') && class_exists(DoctrineBundle::class) && $io->confirm('Store the users in a Doctrine entity (keeps only their <fg=yellow>sub</>)?', true)) {
            $input->setOption('user-entity', $io->ask(
                'User entity name',
                'User',
                Validator::validateClassName(...)
            ));
        }

        if (!$input->getOption('client-authentication')) {
            $clientAuthentications = $this->getClientAuthentications($provider);
            $input->setOption('client-authentication', 1 === \count($clientAuthentications) ? $clientAuthentications[0] : $io->choice(
                'Client authentication method',
                $clientAuthentications,
                $clientAuthentications[0]
            ));
        }

        if (!$input->getOption('form-post') && (null === $provider || $provider->supportsFormPost())) {
            $input->setOption('form-post', $io->confirm('Receive the authorization response by POST (form_post)?', null !== $provider && class_exists(self::FORM_POST_RELAY)));
        }

        if (!$input->getOption('refresh-access-token') && (null === $provider || $provider->supportsRefreshTokens())) {
            $input->setOption('refresh-access-token', $io->confirm('Renew the access token to call APIs (refresh token)?', false));
        }

        if (!$input->getOption('dpop') && (null === $provider || null !== $provider->getDpopAlgorithm())) {
            $input->setOption('dpop', $io->confirm('Bind the access tokens to a key (DPoP)?', null !== $provider));
        }

        if (!$input->getOption('logout') && !$input->getOption('end-session')) {
            $input->setOption('logout', $io->confirm('Generate a <fg=yellow>/logout</> URL?'));
        }

        if ($input->getOption('logout') && !$input->getOption('end-session') && (null === $provider || $provider->supportsEndSession())) {
            $input->setOption('end-session', $io->confirm('Also log users out of the provider (RP-Initiated Logout)?'));
        }

        if (!$input->getOption('backchannel-logout') && (null === $provider || $provider->supportsBackChannelLogout())) {
            $input->setOption('backchannel-logout', $io->confirm('Log users out when their provider session ends (Back-Channel Logout)?'));
        }

        if (!$input->getOption('register') && null !== $provider && $provider->supportsRegistration()) {
            $input->setOption('register', $io->confirm('Register the client now (Dynamic Client Registration)?'));
        }

        if ($input->getOption('register') && !$input->getOption('app-url')) {
            $input->setOption('app-url', $io->ask(
                'URL of the application in development',
                self::DEFAULT_APP_URL,
                self::validateAppUrl(...)
            ));
        }

        $this->interactSetGenerateTests($input, $io);
    }

    public function generate(InputInterface $input, ConsoleStyle $io, Generator $generator): void
    {
        $this->checkOidcLoginIsAvailable();
        $securityData = $this->readSecurityData();

        $controllerName = $input->getOption('controller-name') ?: 'SecurityController';
        $firewallName = $input->getOption('firewall-name') ?: (new InteractiveSecurityHelper())->findFirewallName($securityData);
        $userEntity = $input->getOption('user-entity');
        $formPost = $input->getOption('form-post');
        $refreshAccessToken = $input->getOption('refresh-access-token');
        $dpop = $input->getOption('dpop');
        $endSession = $input->getOption('end-session');
        $logout = $endSession || $input->getOption('logout');
        $backchannelLogout = $input->getOption('backchannel-logout');
        $register = $input->getOption('register');

        if (!$firewallName) {
            throw new RuntimeCommandException('The firewall to update cannot be guessed from "security.yaml", pass it with "--firewall-name".');
        }

        $provider = $input->getOption('provider-uri') ? $this->discover($input->getOption('provider-uri')) : null;

        if (null !== $provider && !$input->isInteractive()) {
            foreach ($provider->getWarnings() as $warning) {
                $io->warning($warning);
            }
        }

        $clientAuthentications = $this->getClientAuthentications($provider);
        $clientAuthentication = $input->getOption('client-authentication') ?: $clientAuthentications[0];

        if (!\in_array($clientAuthentication, $clientAuthentications, true)) {
            throw new RuntimeCommandException(\sprintf('The "--client-authentication" option must be one of "%s"%s, "%s" given.', implode('", "', $clientAuthentications), null !== $provider ? ', the methods the provider announces' : '', $clientAuthentication));
        }

        if (null !== $provider) {
            $this->checkProviderSupports($provider, [
                'form-post' => [$formPost, $provider->supportsFormPost(), '"form_post" response mode'],
                'refresh-access-token' => [$refreshAccessToken, $provider->supportsRefreshTokens(), '"refresh_token" grant'],
                'dpop' => [$dpop, null !== $provider->getDpopAlgorithm(), 'DPoP algorithm that oidc_login signs with'],
                'end-session' => [$endSession, $provider->supportsEndSession(), '"end_session_endpoint"'],
                'backchannel-logout' => [$backchannelLogout, $provider->supportsBackChannelLogout(), 'back-channel logout with a session ID'],
                'register' => [$register, $provider->supportsRegistration(), '"registration_endpoint"'],
            ]);
        } elseif ($register) {
            throw new RuntimeCommandException('The "--register" option needs the issuer of the provider: pass it with "--provider-uri".');
        }

        $appUrl = $input->getOption('app-url') || $register ? self::validateAppUrl($input->getOption('app-url') ?: self::DEFAULT_APP_URL) : null;

        $this->checkFirewallIsFree($securityData, $firewallName);

        $userClassNameDetails = null;
        $userProviderClass = null;

        if ($userEntity) {
            if (!class_exists(DoctrineBundle::class)) {
                throw new RuntimeCommandException('The "--user-entity" option needs Doctrine: run "composer require orm", or omit the option to use the built-in "oidc" provider.');
            }

            $userClassNameDetails = $generator->createClassNameDetails($userEntity, 'Entity\\');

            if (class_exists($userClassNameDetails->getFullName())) {
                throw new RuntimeCommandException(\sprintf('The "%s" class already exists. This command creates a user entity that only keeps the "sub" claim: pass another name with "--user-entity", or omit it to use the built-in "oidc" provider.', $userClassNameDetails->getFullName()));
            }
        }

        $this->checkUserProviderIsFree($securityData);

        $assertionAlgorithm = match ($clientAuthentication) {
            'private_key_jwt' => $provider?->getClientAssertionAlgorithm($clientAuthentication) ?? 'ES256',
            'client_secret_jwt' => $provider?->getClientAssertionAlgorithm($clientAuthentication) ?? 'HS256',
            default => null,
        };
        $signingKey = 'private_key_jwt' === $clientAuthentication ? self::createKey($assertionAlgorithm) : null;
        $dpopAlgorithm = $dpop ? ($provider?->getDpopAlgorithm() ?? 'ES256') : null;
        $dpopKey = null !== $dpopAlgorithm ? self::createKey($dpopAlgorithm) : null;
        $idTokenAlgorithms = $provider?->getIdTokenAlgorithms() ?: ['RS256'];
        $scope = $refreshAccessToken ? ['openid', 'profile', 'email', 'offline_access'] : ['openid', 'profile', 'email'];

        $registration = null;
        if (null !== $provider && $register) {
            $registration = $provider->register($this->buildClientMetadata($appUrl, $clientAuthentication, $assertionAlgorithm, $signingKey, $idTokenAlgorithms[0], $scope, $refreshAccessToken, $dpop, $endSession, $backchannelLogout), $this->getInitialAccessToken($input, $io));
            $idTokenAlgorithms = [$registration['id_token_signed_response_alg'] ?? $idTokenAlgorithms[0]];

            if (!\in_array($idTokenAlgorithms[0], OidcProvider::SIGNATURE_ALGORITHMS, true)) {
                throw new RuntimeCommandException(\sprintf('The provider registered the client "%s" to sign its ID tokens with "%s", which oidc_login does not verify: delete it at the provider, or register it by hand.', $registration['client_id'], $idTokenAlgorithms[0]));
            }
        }

        if (null !== $userClassNameDetails) {
            $repositoryClassNameDetails = $generator->createClassNameDetails($userClassNameDetails->getRelativeName(), 'Repository\\', 'Repository');
            $userClassPath = $this->entityClassGenerator->generateEntityClass(
                entityClassDetails: $userClassNameDetails,
                apiResource: false,
                generateRepositoryClass: false,
            );
            $this->entityClassGenerator->generateRepositoryClass($repositoryClassNameDetails->getFullName(), $userClassNameDetails->getFullName(), false, false);

            $manipulator = new ClassSourceManipulator(
                sourceCode: $generator->getFileContentsForPendingOperation($userClassPath),
                overwrite: true,
            );
            $manipulator->setIo($io);
            $this->userClassBuilder->addUserInterfaceImplementation($manipulator, new UserClassConfiguration(true, 'sub', false, 255));
            $manipulator->addProperty('claims', [], [], ['@var array<string, mixed> The claims of the provider, kept in the session and never in the database'], 'array');
            $manipulator->addGetter('claims', 'array', false, ['@return array<string, mixed>']);
            $manipulator->addSetter('claims', 'array', false, ['@param array<string, mixed> $claims']);
            $generator->dumpFile($userClassPath, $manipulator->getSourceCode());

            $repositoryPath = $this->fileManager->getRelativePathForFutureClass($repositoryClassNameDetails->getFullName());
            $manipulator = new ClassSourceManipulator($generator->getFileContentsForPendingOperation($repositoryPath));
            $findMethod = $manipulator->createMethodBuilder('findOneByIdentifier', $userClassNameDetails->getShortName(), true, ['Finds the user by the "sub" claim of the provider.']);
            $findMethod->addParam((new Param('identifier'))->setType('string'));
            $manipulator->addMethodBody($findMethod, <<<'CODE'
                <?php
                return $this->findOneBy(['sub' => $identifier]);
                CODE
            );
            $manipulator->addMethodBuilder($findMethod);
            $generator->dumpFile($repositoryPath, $manipulator->getSourceCode());

            $userProviderClass = $generator->getRootNamespace().'\\Security\\OidcUserProvider';
            $generator->generateClass(
                $userProviderClass,
                'security/oidc/UserProvider.tpl.php',
                [
                    'use_statements' => new UseStatementGenerator([
                        $userClassNameDetails->getFullName(),
                        $repositoryClassNameDetails->getFullName(),
                        EntityManagerInterface::class,
                        UnsupportedUserException::class,
                        UserNotFoundException::class,
                        AttributesBasedUserProviderInterface::class,
                        UserInterface::class,
                    ]),
                    'user_short_name' => $userClassNameDetails->getShortName(),
                    'repository_short_name' => $repositoryClassNameDetails->getShortName(),
                ]
            );
        }

        $controllerNameDetails = $generator->createClassNameDetails($controllerName, 'Controller\\', 'Controller');
        $templatePath = strtolower($controllerNameDetails->getRelativeNameWithoutSuffix());

        $controllerPath = $generator->generateController(
            $controllerNameDetails->getFullName(),
            'security/oidc/SecurityController.tpl.php',
            [
                'use_statements' => new UseStatementGenerator([
                    AbstractController::class,
                    Response::class,
                    Route::class,
                    AuthenticationUtils::class,
                ]),
                'controller_name' => $controllerNameDetails->getShortName(),
                'template_path' => $templatePath,
            ]
        );

        if ($logout) {
            $manipulator = new ClassSourceManipulator($generator->getFileContentsForPendingOperation($controllerPath));
            $this->securityControllerBuilder->addLogoutMethod($manipulator);
            $generator->dumpFile($controllerPath, $manipulator->getSourceCode());
        }

        $generator->generateTemplate(
            \sprintf('%s/login_failed.html.twig', $templatePath),
            'security/oidc/login_failed.tpl.php',
            ['firewall_name' => $firewallName]
        );

        if ($backchannelLogout) {
            $generator->generateClass(
                $generator->getRootNamespace().'\\Security\\OidcSessionEndedListener',
                'security/oidc/SessionEndedListener.tpl.php',
                [
                    'use_statements' => new UseStatementGenerator([
                        AsEventListener::class,
                        TokenDeauthenticatedEvent::class,
                        OidcSessionEndedException::class,
                    ]),
                ]
            );
        }

        $oidcLogin = [
            'provider_uri' => '%env(OIDC_PROVIDER_URI)%',
            'client_id' => '%env(OIDC_CLIENT_ID)%',
            'client_authentication' => match ($clientAuthentication) {
                'private_key_jwt' => ['private_key_jwt' => ['key' => '%env(OIDC_CLIENT_SIGNING_KEY)%', 'algorithm' => $assertionAlgorithm]],
                'client_secret_jwt' => ['client_secret_jwt' => ['secret' => '%env(OIDC_CLIENT_SECRET)%', 'algorithm' => $assertionAlgorithm]],
                default => [$clientAuthentication => '%env(OIDC_CLIENT_SECRET)%'],
            },
            'scope' => $scope,
        ];

        if (['RS256'] !== $idTokenAlgorithms) {
            $oidcLogin['id_token_signature'] = ['algorithms' => $idTokenAlgorithms];
        }

        if (null !== $provider && !$provider->hasUserInfoEndpoint()) {
            $oidcLogin['user_data_source'] = 'id_token';
        }

        if ($formPost) {
            $oidcLogin['authorization_params'] = ['response_mode' => 'form_post'];
        }

        if (null !== $dpopAlgorithm) {
            $oidcLogin['dpop'] = ['key' => '%env(OIDC_DPOP_KEY)%', 'algorithm' => $dpopAlgorithm];
        }

        if ($refreshAccessToken) {
            $oidcLogin['refresh_access_token'] = true;
        }

        $oidcLogin['failure_path'] = 'app_login_failed';

        if ($endSession) {
            $oidcLogin['enable_end_session'] = true;
        }

        if ($backchannelLogout) {
            $oidcLogin['backchannel_logout'] = true;
        }

        $generator->dumpFile(self::SECURITY_CONFIG_PATH, $this->securityConfigUpdater->updateForOidcLogin(
            $this->fileManager->getFileContents(self::SECURITY_CONFIG_PATH),
            $firewallName,
            $oidcLogin,
            $userProviderClass,
            $logout
        ));

        $credentialVariable = 'private_key_jwt' === $clientAuthentication ? 'OIDC_CLIENT_SIGNING_KEY' : 'OIDC_CLIENT_SECRET';
        $envVariables = ['OIDC_PROVIDER_URI' => $provider?->getIssuer() ?? '', 'OIDC_CLIENT_ID' => '', $credentialVariable => ''];
        if (null !== $dpopKey) {
            $envVariables['OIDC_DPOP_KEY'] = '';
        }
        $this->addEnvVariables($generator, '.env', $envVariables);

        $localVariables = [];
        if (null !== $registration) {
            $localVariables['OIDC_CLIENT_ID'] = $registration['client_id'];

            if (\is_string($registration['client_secret'] ?? null)) {
                $localVariables['OIDC_CLIENT_SECRET'] = $registration['client_secret'];
            }

            if (\is_string($registration['registration_access_token'] ?? null)) {
                $localVariables['OIDC_REGISTRATION_ACCESS_TOKEN'] = $registration['registration_access_token'];
            }

            if (\is_string($registration['registration_client_uri'] ?? null)) {
                $localVariables['OIDC_REGISTRATION_CLIENT_URI'] = $registration['registration_client_uri'];
            }
        }
        if (null !== $signingKey) {
            $localVariables['OIDC_CLIENT_SIGNING_KEY'] = json_encode($signingKey, \JSON_UNESCAPED_SLASHES);
        }
        if (null !== $dpopKey) {
            $localVariables['OIDC_DPOP_KEY'] = json_encode($dpopKey, \JSON_UNESCAPED_SLASHES);
        }
        $this->addEnvVariables($generator, '.env.local', $localVariables);

        if ($this->shouldGenerateTests($input)) {
            $testVariables = [
                'OIDC_PROVIDER_URI' => self::TEST_PROVIDER_URI,
                'OIDC_CLIENT_ID' => self::TEST_CLIENT_ID,
                $credentialVariable => null !== $signingKey ? json_encode(self::createKey($assertionAlgorithm), \JSON_UNESCAPED_SLASHES) : bin2hex(random_bytes(32)),
            ];
            if (null !== $dpopAlgorithm) {
                $testVariables['OIDC_DPOP_KEY'] = json_encode(self::createKey($dpopAlgorithm), \JSON_UNESCAPED_SLASHES);
            }
            $this->addEnvVariables($generator, '.env.test', $testVariables);

            $testUseStatements = [
                AlgorithmManager::class,
                JWK::class,
                JWKFactory::class,
                'Jose\\Component\\Signature\\Algorithm\\'.$idTokenAlgorithms[0],
                JWSBuilder::class,
                CompactSerializer::class,
                KernelBrowser::class,
                WebTestCase::class,
                MockHttpClient::class,
                JsonMockResponse::class,
                ResponseInterface::class,
            ];

            if (null !== $userClassNameDetails) {
                $testUseStatements[] = $userClassNameDetails->getFullName();
                $testUseStatements[] = EntityManagerInterface::class;
            }

            $generator->generateFile(
                targetPath: 'tests/OidcLoginTest.php',
                templateName: 'security/oidc/Test.OidcLogin.tpl.php',
                variables: [
                    'use_statements' => new UseStatementGenerator($testUseStatements),
                    'user_short_name' => $userClassNameDetails?->getShortName(),
                    'firewall_name' => $firewallName,
                    'id_token_algorithm' => $idTokenAlgorithms[0],
                    'form_post' => $formPost,
                    'refresh_access_token' => $refreshAccessToken,
                    'dpop' => null !== $dpopAlgorithm,
                    'logout' => $logout,
                    'end_session' => $endSession,
                    'backchannel_logout' => $backchannelLogout,
                    'provider_uri' => self::TEST_PROVIDER_URI,
                    'client_id' => self::TEST_CLIENT_ID,
                ],
            );

            if (!class_exists(TestCase::class)) {
                $io->caution('You\'ll need to install the `symfony/test-pack` to execute the tests for your new controller.');
            }
        }

        $generator->writeChanges();

        $this->writeSuccessMessage($io);

        $io->text('Next:');
        $io->text($this->getNextSteps($provider?->getIssuer(), $registration, $appUrl ?: 'https://your-domain', $clientAuthentication, $signingKey, null !== $userClassNameDetails ? $userClassNameDetails->getShortName() : null, $formPost, $endSession, $backchannelLogout));
    }

    /**
     * @return list<string>
     */
    private function getClientAuthentications(?OidcProvider $provider): array
    {
        if (null === $provider) {
            return self::GENERIC_CLIENT_AUTHENTICATIONS;
        }

        return $provider->getClientAuthentications() ?: throw new RuntimeCommandException(\sprintf('The provider announces none of the client authentication methods this command configures: "%s".', implode('", "', OidcProvider::CLIENT_AUTHENTICATIONS)));
    }

    /**
     * @param array<string, array{bool, bool, string}> $features by option: whether it was requested, whether the provider supports it, and what it then lacks
     */
    private function checkProviderSupports(OidcProvider $provider, array $features): void
    {
        foreach ($features as $option => [$requested, $supported, $missing]) {
            if ($requested && !$supported) {
                throw new RuntimeCommandException(\sprintf('The provider "%s" announces no %s: remove the "--%s" option.', $provider->getIssuer(), $missing, $option));
            }
        }
    }

    /**
     * The members of RFC 7591 and OIDC Registration 1.0 the configuration relies on.
     *
     * @param list<string> $scope
     *
     * @return array<string, mixed>
     */
    private function buildClientMetadata(string $appUrl, string $clientAuthentication, ?string $assertionAlgorithm, ?JWK $signingKey, string $idTokenAlgorithm, array $scope, bool $refreshAccessToken, bool $dpop, bool $endSession, bool $backchannelLogout): array
    {
        $metadata = [
            'client_name' => basename($this->fileManager->getRootDirectory()),
            'application_type' => 'web',
            'redirect_uris' => [$appUrl.'/oidc/callback'],
            'response_types' => ['code'],
            'grant_types' => $refreshAccessToken ? ['authorization_code', 'refresh_token'] : ['authorization_code'],
            'scope' => implode(' ', $scope),
            'token_endpoint_auth_method' => $clientAuthentication,
        ];

        if (null !== $assertionAlgorithm) {
            $metadata['token_endpoint_auth_signing_alg'] = $assertionAlgorithm;
        }

        $metadata['id_token_signed_response_alg'] = $idTokenAlgorithm;

        if (null !== $signingKey) {
            $metadata['jwks'] = ['keys' => [$signingKey->toPublic()->all()]];
        }

        if ($dpop) {
            $metadata['dpop_bound_access_tokens'] = true;
        }

        if ($endSession) {
            $metadata['post_logout_redirect_uris'] = [$appUrl.'/'];
        }

        if ($backchannelLogout) {
            $metadata['backchannel_logout_uri'] = $appUrl.'/oidc/backchannel-logout';
            $metadata['backchannel_logout_session_required'] = true;
        }

        return $metadata;
    }

    /**
     * Read from the environment, or asked with a hidden question, so that it never shows in a command line.
     */
    private function getInitialAccessToken(InputInterface $input, ConsoleStyle $io): ?string
    {
        $token = $_SERVER['OIDC_INITIAL_ACCESS_TOKEN'] ?? $_ENV['OIDC_INITIAL_ACCESS_TOKEN'] ?? getenv('OIDC_INITIAL_ACCESS_TOKEN');

        if (\is_string($token) && '' !== $token) {
            return $token;
        }

        if (!$input->isInteractive()) {
            return null;
        }

        return $io->askHidden('Initial access token (empty for an open registration)', static fn (?string $token): ?string => $token);
    }

    /**
     * @param array<string, mixed>|null $registration
     *
     * @return list<string>
     */
    private function getNextSteps(?string $issuer, ?array $registration, string $appUrl, string $clientAuthentication, ?JWK $signingKey, ?string $userShortName, bool $formPost, bool $endSession, bool $backchannelLogout): array
    {
        $steps = [];

        if (null !== $registration) {
            $steps[] = \sprintf('The application is registered at <info>%s</info> as the client <info>%s</info>, for <info>%s</info> only: production registers its own client. Its credentials and its registration access token are in <info>.env.local</info>.', $issuer, $registration['client_id'], $appUrl);
        } else {
            $steps[] = null === $issuer
                ? 'Register the application at your provider, with these URLs, and put its issuer and client identifier in <info>OIDC_PROVIDER_URI</info> and <info>OIDC_CLIENT_ID</info>:'
                : \sprintf('Register the application at <info>%s</info>, with these URLs, and put its client identifier in <info>OIDC_CLIENT_ID</info>:', $issuer);
            $steps[] = \sprintf('  - redirect URI: <info>%s/oidc/callback</info>', $appUrl);

            if ($endSession) {
                $steps[] = \sprintf('  - post-logout redirect URI: <info>%s/</info>', $appUrl);
            }

            if ($backchannelLogout) {
                $steps[] = \sprintf('  - back-channel logout URI: <info>%s/oidc/backchannel-logout</info>, with <info>backchannel_logout_session_required</info>', $appUrl);
            }

            $steps[] = null === $signingKey
                ? \sprintf('Put the client secret issued by the provider in <info>OIDC_CLIENT_SECRET</info>, in <info>.env.local</info> or with <comment>secrets:set</comment>, never in <info>.env</info>; the client authenticates with <info>%s</info>.', $clientAuthentication)
                : \sprintf("Register this public key at the provider; its private half is in <info>.env.local</info>, and production needs its own, set with <comment>secrets:set OIDC_CLIENT_SIGNING_KEY</comment>:\n\n%s\n", json_encode($signingKey->toPublic(), \JSON_UNESCAPED_SLASHES));
        }

        if (null !== $userShortName) {
            $steps[] = \sprintf('Run <comment>make:migration</comment> to create the table of the <info>%s</info> entity.', $userShortName);
        }

        if ($formPost && !class_exists(self::FORM_POST_RELAY)) {
            $steps[] = 'SecurityBundle 8.2 loses the session when a provider on another site posts the <info>form_post</info> response: set <info>framework.session.cookie_samesite</info> to <info>none</info> then, or remove <info>response_mode</info>.';
        }

        if ($backchannelLogout) {
            $steps[] = 'In production, the <info>cache.security</info> pool must be shared by every server and must not evict items early, or back-channel logouts get lost.';
        }

        if ($endSession && class_exists('Symfony\UX\Turbo\TurboBundle')) {
            $steps[] = 'Add <info>data-turbo="false"</info> to your logout links: Turbo cannot follow the redirect to the provider.';
        }

        return array_map(static fn (string $step): string => str_starts_with($step, '  ') ? '  '.$step : '  - '.$step, $steps);
    }

    private function discover(string $issuer): OidcProvider
    {
        return $this->discoveredProviders[$issuer] ??= OidcProvider::discover(HttpClient::create(), $issuer);
    }

    private function checkOidcLoginIsAvailable(): void
    {
        if (!class_exists(self::OIDC_LOGIN_FACTORY)) {
            throw new RuntimeCommandException('The oidc_login authenticator needs SecurityBundle 8.2 or higher: run "composer require symfony/security-bundle:^8.2".');
        }
    }

    /**
     * @param array<string, mixed> $securityData
     */
    private function checkFirewallIsFree(array $securityData, string $firewallName): void
    {
        $firewallAuthenticators = array_intersect(self::INTERACTIVE_AUTHENTICATORS, array_keys($securityData['security']['firewalls'][$firewallName] ?? []));

        if ($firewallAuthenticators) {
            throw new RuntimeCommandException(\sprintf('The "%s" firewall already logs users in with "%s". Remove it from "security.yaml", or pass another firewall with "--firewall-name".', $firewallName, implode('", "', $firewallAuthenticators)));
        }
    }

    /**
     * @param array<string, mixed> $securityData
     */
    private function checkUserProviderIsFree(array $securityData): void
    {
        if (isset($securityData['security']['providers']['app_user_provider'])) {
            throw new RuntimeCommandException('A user provider named "app_user_provider" is already configured in "security.yaml". Remove it, or rename it, before running this command again.');
        }
    }

    private static function validateAppUrl(?string $url): string
    {
        $url = rtrim(trim((string) $url), '/');

        if (!preg_match('#^https?://[^/?\#]+$#i', $url) || !OidcDiscovery::isSecureUrl($url)) {
            throw new RuntimeCommandException(\sprintf('The URL of the application must be an origin over HTTPS, or over HTTP on a loopback host (e.g. "%s"), "%s" given.', self::DEFAULT_APP_URL, $url));
        }

        return $url;
    }

    /**
     * The curve of an ECDSA key follows from its algorithm (RFC 7518, Section 3.4); RSA keys take 3072 bits.
     */
    private static function createKey(string $algorithm): JWK
    {
        $parameters = ['alg' => $algorithm, 'use' => 'sig'];
        $key = match ($algorithm) {
            'ES256' => JWKFactory::createECKey('P-256', $parameters),
            'ES384' => JWKFactory::createECKey('P-384', $parameters),
            'ES512' => JWKFactory::createECKey('P-521', $parameters),
            default => JWKFactory::createRSAKey(3072, $parameters),
        };

        return new JWK($key->all() + ['kid' => $key->thumbprint('sha256')]);
    }

    /**
     * Appends the variables the file does not define yet, creating it if needed.
     *
     * @param array<string, string> $variables
     */
    private function addEnvVariables(Generator $generator, string $path, array $variables): void
    {
        $contents = $this->fileManager->fileExists($path) ? $this->fileManager->getFileContents($path) : '';

        $lines = [];
        foreach ($variables as $name => $value) {
            if (!preg_match('/^'.preg_quote($name, '/').'=/m', $contents)) {
                $lines[] = $name.'='.self::quoteEnvValue($value);
            }
        }

        if (!$lines) {
            return;
        }

        array_unshift($lines, '# OpenID Connect, see https://symfony.com/doc/current/security/oidc_login.html');
        $contents = rtrim($contents, "\n");

        $generator->dumpFile($path, ('' === $contents ? '' : $contents."\n\n").implode("\n", $lines)."\n");
    }

    private static function quoteEnvValue(string $value): string
    {
        if (preg_match('#^[A-Za-z0-9_.:/+=~-]*$#', $value)) {
            return $value;
        }

        if (!str_contains($value, "'")) {
            return "'".$value."'";
        }

        return '"'.addcslashes($value, '\\"$').'"';
    }

    /**
     * @return array<string, mixed>
     */
    private function readSecurityData(): array
    {
        if (!$this->fileManager->fileExists(self::SECURITY_CONFIG_PATH)) {
            throw new RuntimeCommandException(\sprintf('The file "%s" does not exist. PHP & XML configuration formats are currently not supported.', self::SECURITY_CONFIG_PATH));
        }

        return (new YamlSourceManipulator($this->fileManager->getFileContents(self::SECURITY_CONFIG_PATH)))->getData();
    }
}
