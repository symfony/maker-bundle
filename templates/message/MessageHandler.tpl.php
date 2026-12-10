<?= "<?php\n" ?>

namespace <?= $namespace; ?>;

<?= $use_statements; ?>

#[AsMessageHandler]
<?= $class_data->getClassDeclaration()."\n" ?>
{
    public function __invoke(<?= $message_class_name ?> $message): void
    {
        // do something with your message
    }
}
