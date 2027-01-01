<?= "<?php\n" ?>

namespace <?= $namespace; ?>;

<?= $use_statements; ?>

#[AsDoctrineListener(event: <?= $event ?>)]
<?= $class_data->getClassDeclaration()."\n" ?>
{
    public function <?= $method_name ?>(<?= $event_arg ?>): void
    {
        // ...
    }
}
