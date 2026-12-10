<?= "<?php\n" ?>

namespace <?= $namespace; ?>;

use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\DefaultActionTrait;

#[AsLiveComponent]
<?= $class_data->getClassDeclaration()."\n" ?>
{
    use DefaultActionTrait;
}
