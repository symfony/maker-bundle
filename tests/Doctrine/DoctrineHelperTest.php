<?php

/*
 * This file is part of the Symfony MakerBundle package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Symfony\Bundle\MakerBundle\Tests\Doctrine;

use Composer\InstalledVersions;
use Composer\Semver\VersionParser;
use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Doctrine\DBAL\Platforms\OraclePlatform;
use Doctrine\DBAL\Types\Types;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\MakerBundle\Doctrine\DoctrineHelper;
use Symfony\Bundle\MakerBundle\MakerBundle;
use Symfony\Bundle\MakerBundle\Tests\Doctrine\fixtures\doctrine_helper\Entity\Book;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Kernel;

class DoctrineHelperTest extends TestCase
{
    private ?Kernel $kernel = null;

    protected function tearDown(): void
    {
        $this->kernel?->shutdown();
    }

    public function testGetEntitiesForAutocomplete()
    {
        $doctrineHelper = $this->bootDoctrineHelper();

        $this->assertSame(['Author', 'Book'], $doctrineHelper->getEntitiesForAutocomplete());
        // listing the entities needs none of their metadata
        $this->assertSame([], $this->getLoadedMetadata());
    }

    public function testCreateDoctrineDetails()
    {
        $doctrineHelper = $this->bootDoctrineHelper();

        $this->assertSame('id', $doctrineHelper->createDoctrineDetails(Book::class)->getIdentifier());
        // the metadata of the other entities is not loaded
        $this->assertSame([Book::class], $this->getLoadedMetadata());

        $this->assertNull($doctrineHelper->createDoctrineDetails(self::class));
        $this->assertNull($doctrineHelper->createDoctrineDetails(Book::class.'Missing'));
    }

    public function testIsClassAMappedEntity()
    {
        $doctrineHelper = $this->bootDoctrineHelper();

        $this->assertTrue($doctrineHelper->isClassAMappedEntity(Book::class));
        // the metadata of the other entities is not loaded
        $this->assertSame([Book::class], $this->getLoadedMetadata());

        $this->assertFalse($doctrineHelper->isClassAMappedEntity(self::class));
        // the name of the Book entity starts with this one, which is no entity
        $this->assertFalse($doctrineHelper->isClassAMappedEntity(substr(Book::class, 0, -1)));
    }

    /**
     * @dataProvider getTypeConstantTests
     */
    #[DataProvider('getTypeConstantTests')]
    public function testGetTypeConstant(string $columnType, ?string $expectedConstant)
    {
        $this->assertSame($expectedConstant, DoctrineHelper::getTypeConstant($columnType));
    }

    public static function getTypeConstantTests(): \Generator
    {
        yield 'unknown_type' => ['foo', null];
        yield 'string' => ['string', 'Types::STRING'];
        yield 'datetimetz_immutable' => ['datetimetz_immutable', 'Types::DATETIMETZ_IMMUTABLE'];
    }

    /**
     * @dataProvider getCanColumnTypeBeInferredTests
     */
    #[DataProvider('getCanColumnTypeBeInferredTests')]
    public function testCanColumnTypeBeInferredByPropertyType(string $columnType, string $propertyType, bool $expected)
    {
        $this->assertSame($expected, DoctrineHelper::canColumnTypeBeInferredByPropertyType($columnType, $propertyType));
    }

    public static function getCanColumnTypeBeInferredTests(): \Generator
    {
        yield 'non_matching' => [Types::TEXT, 'string', false];
        yield 'yes_matching' => [Types::STRING, 'string', true];
        yield 'json_is_inferred_from_array' => [Types::JSON, 'array', true];
        yield 'jsonb_is_not_inferred_from_array' => ['jsonb', 'array', false];

        // Since Symfony 8.2, the Doctrine bridge maps the DatePoint properties to the "date_point" type
        $isDatePointInferred = version_compare(InstalledVersions::getVersion('symfony/doctrine-bridge'), '8.2', '>=');

        yield 'date_point_is_inferred_from_date_point_since_symfony_8_2' => ['date_point', '\\Symfony\\Component\\Clock\\DatePoint', $isDatePointInferred];
        yield 'day_point_is_not_inferred_from_date_point' => ['day_point', '\\Symfony\\Component\\Clock\\DatePoint', false];
        yield 'date_point_is_not_inferred_from_date_time_immutable' => ['date_point', '\\DateTimeImmutable', false];
    }

    /**
     * @dataProvider getIsReservedKeywordTests
     */
    #[DataProvider('getIsReservedKeywordTests')]
    public function testIsReservedKeyword(string $name, bool $expected)
    {
        $platform = new OraclePlatform();

        if (!method_exists($platform, 'getReservedKeywordsList')) {
            $this->markTestSkipped('DBAL 5 removes reserved keyword lists.');
        }

        $this->assertSame($expected, DoctrineHelper::isReservedKeyword($platform, $name));
    }

    public static function getIsReservedKeywordTests(): \Generator
    {
        yield 'reserved_keyword' => ['select', true];
        yield 'reserved_keyword_uppercase' => ['SELECT', true];
        yield 'regular_name' => ['product', false];
    }

    /**
     * @dataProvider getPropertyTypeForColumnTests
     */
    #[DataProvider('getPropertyTypeForColumnTests')]
    public function testGetPropertyTypeForColumn(string $columnType, ?string $expectedPropertyType)
    {
        $this->assertSame($expectedPropertyType, DoctrineHelper::getPropertyTypeForColumn($columnType));
    }

    public static function getPropertyTypeForColumnTests(): \Generator
    {
        yield 'unknown_type' => ['foo', null];
        yield 'string' => [Types::STRING, 'string'];
        yield 'ascii_string' => [Types::ASCII_STRING, 'string'];
        yield 'json' => [Types::JSON, 'array'];
        yield 'jsonb' => ['jsonb', 'array'];
        yield 'simple_array' => ['simple_array', 'array'];
        yield 'datetime_immutable' => [Types::DATETIME_IMMUTABLE, '\\DateTimeImmutable'];
    }

    private function bootDoctrineHelper(): DoctrineHelper
    {
        $this->kernel = new DoctrineHelperTestKernel('dev', true);
        // compiling the container warms up its cache, which loads the metadata of every entity to
        // generate their proxies with ORM 2: boot again to get an entity manager that loaded none
        $this->kernel->boot();
        $this->kernel->shutdown();
        $this->kernel->boot();

        return $this->kernel->getContainer()->get('maker.doctrine_helper');
    }

    /**
     * @return string[] The classes whose metadata the entity manager loaded
     */
    private function getLoadedMetadata(): array
    {
        return array_keys($this->kernel->getContainer()->get('doctrine')->getManager()->getMetadataFactory()->getLoadedMetadata());
    }
}

class DoctrineHelperTestKernel extends Kernel implements CompilerPassInterface
{
    use MicroKernelTrait;

    public function registerBundles(): array
    {
        return [
            new FrameworkBundle(),
            new DoctrineBundle(),
            new MakerBundle(),
        ];
    }

    protected function configureContainer(ContainerBuilder $c, LoaderInterface $loader): void
    {
        $c->loadFromExtension('framework', [
            'secret' => 123,
            'router' => [
                'utf8' => true,
            ],
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'php_errors' => [
                'log' => true,
            ],
        ]);

        $c->loadFromExtension('maker', [
            'root_namespace' => 'Symfony\Bundle\MakerBundle\Tests\Doctrine\fixtures\doctrine_helper',
        ]);

        $orm = [
            'mappings' => [
                'DoctrineHelper' => [
                    'is_bundle' => false,
                    'dir' => __DIR__.'/fixtures/doctrine_helper/Entity',
                    'prefix' => 'Symfony\Bundle\MakerBundle\Tests\Doctrine\fixtures\doctrine_helper\Entity',
                    'type' => 'attribute',
                ],
            ],
        ];

        if (InstalledVersions::satisfies(new VersionParser(), 'doctrine/doctrine-bundle', '<3.1')) {
            // Deprecated since doctrine-bundle 3.1 and only accepts false since 3.0
            $orm['controller_resolver'] = [
                'auto_mapping' => false,
            ];
        }

        if (InstalledVersions::satisfies(new VersionParser(), 'doctrine/doctrine-bundle', '^2.8')) {
            $orm['enable_lazy_ghost_objects'] = true;
        }

        if (\PHP_VERSION_ID >= 80400 && InstalledVersions::satisfies(new VersionParser(), 'doctrine/doctrine-bundle', '^2.15')) {
            $orm['enable_native_lazy_objects'] = true;
        }

        $c->prependExtensionConfig('doctrine', [
            'dbal' => [
                'driver' => 'pdo_sqlite',
                'url' => 'sqlite:///fake',
            ],
            'orm' => $orm,
        ]);
    }

    public function process(ContainerBuilder $container): void
    {
        $container->getDefinition('maker.doctrine_helper')->setPublic(true);
    }

    public function getProjectDir(): string
    {
        return __DIR__.'/../tmp/doctrine_helper';
    }
}
