<?= "<?php\n" ?>

namespace <?= $namespace; ?>;

<?= $use_statements; ?>

#[AsEntityListener(event: <?= $event ?>, entity: <?= $entity ?>::class)]
<?= $class_data->getClassDeclaration()."\n" ?>
{
    public function __invoke(<?= $entity_arg ?>, <?= $event_arg ?>): void
    {
        // ...
    }
}
