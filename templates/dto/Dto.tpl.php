<?= "<?php\n" ?>

namespace <?= $class_data->getNamespace(); ?>;

<?= $class_data->getUseStatements(); ?>

<?php if ($map_target): ?>
#[Map(target: <?= $map_target ?>::class)]
<?php endif ?>
<?= $class_data->getClassDeclaration(); ?>

{
<?php if (!$properties): ?>
    // add the properties of the DTO with their validation constraints, e.g.:
    // #[Assert\NotBlank]
    // public ?string $name = null;
<?php endif ?>
<?php foreach ($properties as $index => $property): ?>
<?php if ($index > 0): ?>

<?php endif ?>
<?php foreach ($property['constraints'] as $constraint): ?>
    #[<?= $constraint ?>]
<?php endforeach ?>
    public <?= $property['type'] ?> $<?= $property['name'] ?> = null;
<?php endforeach ?>
}
