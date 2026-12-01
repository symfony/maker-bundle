<?= "<?php\n" ?>

namespace <?= $class_data->getNamespace(); ?>;

<?= $class_data->getUseStatements(); ?>

<?= $class_data->getClassDeclaration(); ?>

{
<?php if ($properties): ?>
    public function __construct(
<?php foreach ($properties as $property): ?>
        private <?= $property['type'] ?> $<?= $property['name'] ?>,
<?php endforeach ?>
    ) {
    }
<?php foreach ($properties as $property): ?>

    public function <?= $property['getter'] ?>(): <?= $property['type']."\n" ?>
    {
        return $this-><?= $property['name'] ?>;
    }
<?php endforeach ?>
<?php endif ?>
}
