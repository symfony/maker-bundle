<?= "<?php\n" ?>

namespace <?= $namespace; ?>;

<?= $use_statements; ?>

<?php if ($bus): ?>
#[AsMessageMiddleware(bus: '<?= $bus ?>')]
<?php endif ?>
final class <?= $class_name; ?> implements MiddlewareInterface
{
    public function handle(Envelope $envelope, StackInterface $stack): Envelope
    {
        // ...
        return $stack->next()->handle($envelope, $stack);
    }
}
