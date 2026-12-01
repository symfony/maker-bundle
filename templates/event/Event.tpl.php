<?= "<?php\n" ?>

namespace <?= $class_data->getNamespace(); ?>;

<?= $class_data->getUseStatements(); ?>

<?= $class_data->getClassDeclaration(); ?>

{
<?php if ($properties): ?>
    public function __construct(
<?php foreach ($properties as $property): ?>
        public readonly <?= $property['type'] ?> $<?= $property['name'] ?>,
<?php endforeach ?>
    ) {
    }
<?php endif ?>
}
