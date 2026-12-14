<?php

/*
 * This file is part of the Symfony MakerBundle package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Symfony\Bundle\MakerBundle\Renderer;

use PhpParser\ConstExprEvaluationException;
use PhpParser\ConstExprEvaluator;
use PhpParser\Node\Expr;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\ParserFactory;
use Symfony\Bundle\MakerBundle\Exception\RuntimeCommandException;
use Symfony\Bundle\MakerBundle\FileManager;
use Symfony\Bundle\MakerBundle\Generator;
use Symfony\Bundle\MakerBundle\Str;
use Symfony\Bundle\MakerBundle\Util\ClassDetails;
use Symfony\Bundle\MakerBundle\Util\ClassNameDetails;
use Symfony\Bundle\MakerBundle\Util\ClassNameValue;
use Symfony\Bundle\MakerBundle\Util\ClassSourceManipulator;
use Symfony\Bundle\MakerBundle\Util\UseStatementGenerator;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Attribute\AsFormType;
use Symfony\Component\Form\Attribute\FormField;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @internal
 */
final class FormTypeRenderer
{
    public function __construct(
        private Generator $generator,
        private FileManager $fileManager,
    ) {
    }

    public function render(ClassNameDetails $formClassDetails, array $formFields, ?ClassNameDetails $boundClassDetails = null, array $constraintClasses = [], array $extraUseClasses = []): void
    {
        $fieldTypeUseStatements = [];
        $fields = [];
        foreach ($formFields as $name => $fieldTypeOptions) {
            $fieldTypeOptions ??= ['type' => null, 'options_code' => null];

            if (isset($fieldTypeOptions['type'])) {
                $fieldTypeUseStatements[] = $fieldTypeOptions['type'];
                $fieldTypeOptions['type'] = Str::getShortClassName($fieldTypeOptions['type']);
                if (\array_key_exists('extra_use_classes', $fieldTypeOptions) && \count($fieldTypeOptions['extra_use_classes']) > 0) {
                    $extraUseClasses = array_merge($extraUseClasses, $fieldTypeOptions['extra_use_classes'] ?? []);
                    $fieldTypeOptions['options_code'] = str_replace(
                        $fieldTypeOptions['extra_use_classes'],
                        array_map(static fn ($class) => Str::getShortClassName($class), $fieldTypeOptions['extra_use_classes']),
                        $fieldTypeOptions['options_code']
                    );
                }
            }

            $fields[$name] = $fieldTypeOptions;
        }

        $useStatements = new UseStatementGenerator(array_unique(array_merge(
            $fieldTypeUseStatements,
            $extraUseClasses,
            $constraintClasses
        )));

        $useStatements->addUseStatement([
            AbstractType::class,
            FormBuilderInterface::class,
            OptionsResolver::class,
        ]);

        if ($boundClassDetails) {
            $useStatements->addUseStatement($boundClassDetails->getFullName());
        }

        $this->generator->generateClass(
            $formClassDetails->getFullName(),
            'form/Type.tpl.php',
            [
                'use_statements' => $useStatements,
                'bounded_class_name' => $boundClassDetails ? $boundClassDetails->getShortName() : null,
                'form_fields' => $fields,
            ]
        );
    }

    /**
     * Declares the form on its data class instead of generating a form type class (Symfony 8.2+): the class
     * gets the #[AsFormType] attribute, and each property that is a field gets the #[FormField] attribute.
     */
    public function renderOnDataClass(ClassNameDetails $dataClassDetails, array $formFields): void
    {
        $dataClass = new ClassDetails($dataClassDetails->getFullName());

        if ($this->fileManager->isPathInVendor($dataClass->getPath())) {
            throw new RuntimeCommandException(\sprintf('The form cannot be declared on the "%s" class, which lives in vendor/. Create a form type class instead.', $dataClassDetails->getFullName()));
        }

        if ($dataClass->hasAttribute(AsFormType::class)) {
            throw new RuntimeCommandException(\sprintf('The "%s" class already declares a form with the #[AsFormType] attribute.', $dataClassDetails->getFullName()));
        }

        $manipulator = new ClassSourceManipulator(file_get_contents($dataClass->getPath()));
        $manipulator->addAttributeToClass(AsFormType::class, []);

        $undeclaredProperties = [];
        foreach ($formFields as $name => $fieldTypeOptions) {
            $attributeOptions = [];

            if (null !== $type = $fieldTypeOptions['type'] ?? null) {
                $attributeOptions['type'] = new ClassNameValue($manipulator->addUseStatementIfNecessary($type), $type);
            }

            if ($optionsCode = $fieldTypeOptions['options_code'] ?? null) {
                try {
                    $attributeOptions['options'] = self::evaluateOptionsCode($optionsCode, $manipulator);
                } catch (ConstExprEvaluationException $e) {
                    throw new RuntimeCommandException(\sprintf('The form cannot be declared on the "%s" class: the options of the "%s" field cannot be written in the #[FormField] attribute. Create a form type class instead.', $dataClassDetails->getFullName(), $name), 0, $e);
                }
            }

            if (!$manipulator->addAttributeToProperty($name, FormField::class, $attributeOptions)) {
                $undeclaredProperties[] = $name;
            }
        }

        if ($undeclaredProperties) {
            $message = 1 === \count($undeclaredProperties)
                ? 'The form cannot be declared on the "%s" class: the "%s" property comes from a parent class or a trait. Create a form type class instead.'
                : 'The form cannot be declared on the "%s" class: the "%s" properties come from a parent class or a trait. Create a form type class instead.';

            throw new RuntimeCommandException(\sprintf($message, $dataClassDetails->getFullName(), implode('", "', $undeclaredProperties)));
        }

        $this->generator->dumpFile($dataClass->getPath(), $manipulator->getSourceCode());
    }

    /**
     * Turns the options of a field, written as code for the form type class, into values for the #[FormField] attribute.
     */
    private static function evaluateOptionsCode(string $optionsCode, ClassSourceManipulator $manipulator): array
    {
        $optionsExpression = (new ParserFactory())->createForHostVersion()->parse(\sprintf('<?php [%s];', $optionsCode))[0]->expr;

        return (new ConstExprEvaluator(static function (Expr $expression) use ($manipulator): ClassNameValue {
            // a class is written with its fully qualified name, like App\Entity\Category::class
            if ($expression instanceof Expr\ClassConstFetch && $expression->class instanceof Name && $expression->name instanceof Identifier && 'class' === $expression->name->toLowerString()) {
                $class = $expression->class->toString();

                return new ClassNameValue($manipulator->addUseStatementIfNecessary($class), $class);
            }

            throw new ConstExprEvaluationException(\sprintf('The "%s" expression cannot be used in an option of the #[FormField] attribute.', $expression->getType()));
        }))->evaluateDirectly($optionsExpression);
    }
}
