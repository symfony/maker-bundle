<?php

/*
 * This file is part of the Symfony MakerBundle package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Symfony\Bundle\MakerBundle\Doctrine;

use Doctrine\Persistence\Mapping\ClassMetadata;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\TimeType;

/**
 * @author Sadicov Vladimir <sadikoff@gmail.com>
 *
 * @internal
 */
final class EntityDetails
{
    public function __construct(
        private ClassMetadata $metadata,
    ) {
    }

    public function getRepositoryClass(): ?string
    {
        return $this->metadata->customRepositoryClassName;
    }

    public function getIdentifier()
    {
        return $this->metadata->identifier[0];
    }

    public function getDisplayFields(): array
    {
        return $this->metadata->fieldMappings;
    }

    public function getFormFields(): array
    {
        $fields = (array) $this->metadata->fieldNames;
        // Remove the primary key field if it's not managed manually
        if (!$this->metadata->isIdentifierNatural()) {
            $fields = array_diff($fields, $this->metadata->identifier);
        }
        $fields = array_values($fields);

        if (!empty($this->metadata->embeddedClasses)) {
            foreach (array_keys($this->metadata->embeddedClasses) as $embeddedClassKey) {
                $fields = array_filter($fields, static fn ($v) => !str_starts_with($v, $embeddedClassKey.'.'));
            }
        }

        $fieldsWithTypes = [];
        foreach ($fields as $field) {
            $fieldsWithTypes[$field] = null;
        }

        // The generated identifier and the columns of the embeddables were removed above: do not add them back
        foreach (array_intersect_key($this->metadata->fieldMappings, $fieldsWithTypes) as $fieldName => $fieldMapping) {
            $columnType = $fieldMapping['type'];
            $propType = DoctrineHelper::getPropertyTypeForColumn($columnType);
            if (($propType === '\\'.\DateTimeImmutable::class)
                || ($propType === '\\'.\DateTimeInterface::class)) {
                $fieldsWithTypes[$fieldName] = [
                    'type' => null,
                    'options_code' => "'widget' => 'single_text'",
                ];
            }

            // The form type guessers do not know the types that store a DatePoint: they fall back to a text field,
            // or to a date and time whatever the column stores since Symfony 8.2.
            $datePointFormType = match ($columnType) {
                'date_point' => DateTimeType::class,
                'day_point' => DateType::class,
                'time_point' => TimeType::class,
                default => null,
            };

            if (null !== $datePointFormType) {
                $fieldsWithTypes[$fieldName] = [
                    'type' => $datePointFormType,
                    'options_code' => "'input' => 'date_point',\n                'widget' => 'single_text',",
                ];
            }
        }
        foreach ($this->metadata->associationMappings as $fieldName => $relation) {
            if (\Doctrine\ORM\Mapping\ClassMetadata::ONE_TO_MANY === $relation['type']) {
                continue;
            }
            $fieldsWithTypes[$fieldName] = [
                'type' => EntityType::class,
                'options_code' => \sprintf('\'class\' => %s::class,', $relation['targetEntity'])."\n                'choice_label' => 'id',",
                'extra_use_classes' => [$relation['targetEntity']],
            ];
            if (\Doctrine\ORM\Mapping\ClassMetadata::MANY_TO_MANY === $relation['type']) {
                $fieldsWithTypes[$fieldName]['options_code'] .= "\n                'multiple' => true,";
            }
        }

        return $fieldsWithTypes;
    }
}
