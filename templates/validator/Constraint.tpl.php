<?= "<?php\n" ?>

namespace <?= $class_data->getNamespace(); ?>;

<?= $class_data->getUseStatements(); ?>

#[\Attribute(\Attribute::TARGET_PROPERTY | \Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE)]
<?= $class_data->getClassDeclaration(); ?>

{
    public string $message = 'The string "{{ value }}" contains an illegal character: it can only contain letters or numbers.';

    // All configurable options must be passed to the constructor.
    // Remove the default value of an option to make it required.
    #[HasNamedArguments]
    public function __construct(
        public string $mode = 'strict',
        ?array $groups = null,
        mixed $payload = null,
    ) {
        parent::__construct(null, $groups, $payload);
    }
}
