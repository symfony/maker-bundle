<?php

/*
 * This file is part of the Symfony MakerBundle package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Symfony\Bundle\MakerBundle\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\MakerBundle\FileManager;
use Symfony\Bundle\MakerBundle\GeneratorTwigHelper;

class GeneratorTwigHelperTest extends TestCase
{
    /**
     * @dataProvider getEntityFieldPrintCodeTests
     */
    #[DataProvider('getEntityFieldPrintCodeTests')]
    public function testGetEntityFieldPrintCode(string $entity, string $fieldName, string $fieldType, string $expect, ?string $enumType = null)
    {
        $generator = new GeneratorTwigHelper($this->createMock(FileManager::class));
        $field = [];
        $field['fieldName'] = $fieldName;
        $field['type'] = $fieldType;
        $field['enumType'] = $enumType;

        $result = $generator->getEntityFieldPrintCode($entity, $field);

        $this->assertSame($expect, $result);
    }

    public static function getEntityFieldPrintCodeTests()
    {
        yield 'normal' => [
            'entity',
            'normal',
            'string',
            'entity.normal',
        ];

        yield 'normal_upper' => [
            'entity',
            'normalUpper',
            'string',
            'entity.normalUpper',
        ];

        yield 'underscore' => [
            'entity',
            'with_underscore',
            'string',
            'entity.withUnderscore',
        ];

        yield 'underscore_number' => [
            'entity',
            'field_100',
            'string',
            'entity.field100',
        ];

        yield 'underscore_first' => [
            'entity',
            '_field',
            'string',
            'entity.field',
        ];

        yield 'normal_datetime' => [
            'entity',
            'normal',
            'datetime',
            'entity.normal ? entity.normal|date(\'Y-m-d H:i:s\') : \'\'',
        ];

        yield 'normal_date' => [
            'entity',
            'normal',
            'date',
            'entity.normal ? entity.normal|date(\'Y-m-d\') : \'\'',
        ];

        yield 'normal_time' => [
            'entity',
            'normal',
            'time',
            'entity.normal ? entity.normal|date(\'H:i:s\') : \'\'',
        ];

        yield 'normal_date_point' => [
            'entity',
            'normal',
            'date_point',
            'entity.normal ? entity.normal|date(\'Y-m-d H:i:s\') : \'\'',
        ];

        yield 'normal_day_point' => [
            'entity',
            'normal',
            'day_point',
            'entity.normal ? entity.normal|date(\'Y-m-d\') : \'\'',
        ];

        yield 'normal_time_point' => [
            'entity',
            'normal',
            'time_point',
            'entity.normal ? entity.normal|date(\'H:i:s\') : \'\'',
        ];

        yield 'normal_jsonb' => [
            'entity',
            'normal',
            'jsonb',
            'entity.normal ? entity.normal|json_encode : \'\'',
        ];

        yield 'normal_array' => [
            'entity',
            'normal',
            'array',
            'entity.normal ? entity.normal|join(\', \') : \'\'',
        ];

        yield 'normal_boolean' => [
            'entity',
            'normal',
            'boolean',
            'entity.normal ? \'Yes\' : \'No\'',
        ];

        yield 'enum' => [
            'entity',
            'status',
            'string',
            'entity.status ? entity.status.name : \'\'',
            'App\\Enum\\Status',
        ];

        yield 'enum_multiple' => [
            'entity',
            'statuses',
            'json',
            'entity.statuses ? entity.statuses|json_encode : \'\'',
            'App\\Enum\\Status',
        ];
    }
}
