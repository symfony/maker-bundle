<?= "<?php\n" ?>

namespace <?= $class_data->getNamespace(); ?>;

<?= $class_data->getUseStatements(); ?>

#[AsWorkflow(supports: <?= $subject_class ?>::class)]
<?= $class_data->getClassDeclaration(); ?>

{
    use WorkflowTrait;
<?php foreach ($transitions as $constant => $transition): ?>

<?php foreach ($transition['arcs'] as [$from, $to]): ?>
    #[Transition(from: '<?= $from ?>', to: '<?= $to ?>')]
<?php endforeach ?>
    public const <?= $constant ?> = '<?= $transition['name'] ?>';
<?php endforeach ?>
}
