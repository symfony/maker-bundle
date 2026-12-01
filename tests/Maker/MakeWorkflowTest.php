<?php

/*
 * This file is part of the Symfony MakerBundle package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Symfony\Bundle\MakerBundle\Tests\Maker;

use Symfony\Bundle\MakerBundle\Maker\MakeWorkflow;
use Symfony\Bundle\MakerBundle\Test\MakerTestCase;
use Symfony\Bundle\MakerBundle\Test\MakerTestDetails;
use Symfony\Bundle\MakerBundle\Test\MakerTestRunner;

class MakeWorkflowTest extends MakerTestCase
{
    private const EXPECTED_PATH = __DIR__.'/../fixtures/make-workflow/expected/';

    protected function getMakerClass(): string
    {
        return MakeWorkflow::class;
    }

    public static function getTestDetails(): \Generator
    {
        yield 'it_generates_a_workflow' => [self::buildWorkflowTest()
            ->addExtraDependencies('orm')
            ->run(static function (MakerTestRunner $runner) {
                $runner->copy('make-workflow/BlogPost.php', 'src/Entity/BlogPost.php');

                $output = $runner->runMaker([
                    // workflow class name
                    'BlogPublishing',
                    // subject class
                    'BlogPost',
                    // first transition, from the initial place
                    'to_review',
                    'draft',
                    'reviewed',
                    // second transition, from the place where the first one leads by default
                    'publish',
                    '',
                    'published',
                    // stop adding transitions
                    '',
                ]);

                self::assertStringContainsString('src/Workflow/BlogPublishingWorkflow.php', $output);
                self::assertStringContainsString('make:migration', $output);
                self::assertStringContainsString('$blogPublishingWorkflow->apply($blogPost, BlogPublishingWorkflow::TO_REVIEW)', $output);
                self::assertFileEquals(self::EXPECTED_PATH.'BlogPublishingWorkflow.php', $runner->getPath('src/Workflow/BlogPublishingWorkflow.php'));
                self::assertFileEquals(self::EXPECTED_PATH.'BlogPost.php', $runner->getPath('src/Entity/BlogPost.php'));

                $runner->copy('make-workflow/services_test.yaml', 'config/services_test.yaml');
                $runner->copy('make-workflow/tests/it_applies_the_transitions.php', 'tests/GeneratedWorkflowTest.php');
                $runner->runTests();
            }),
        ];

        yield 'it_generates_a_workflow_non_interactively' => [self::buildWorkflowTest()
            ->addExtraDependencies('orm')
            ->run(static function (MakerTestRunner $runner) {
                $runner->copy('make-workflow/BlogPost.php', 'src/Entity/BlogPost.php');

                $runner->runMaker([], 'BlogPublishingWorkflow BlogPost --transition=to_review:draft:reviewed --transition=publish:reviewed:published --no-interaction');

                self::assertFileEquals(self::EXPECTED_PATH.'BlogPublishingWorkflow.php', $runner->getPath('src/Workflow/BlogPublishingWorkflow.php'));
                self::assertFileEquals(self::EXPECTED_PATH.'BlogPost.php', $runner->getPath('src/Entity/BlogPost.php'));
            }),
        ];

        yield 'it_keeps_the_marking_property_of_the_subject' => [self::buildWorkflowTest()
            ->addExtraDependencies('orm')
            ->run(static function (MakerTestRunner $runner) {
                $runner->copy('make-workflow/expected/BlogPost.php', 'src/Entity/BlogPost.php');

                $output = $runner->runMaker([], 'BlogPublishingWorkflow BlogPost --transition=to_review:draft:reviewed --transition=publish:reviewed:published --no-interaction');

                self::assertStringNotContainsString('make:migration', $output);
                self::assertFileEquals(self::EXPECTED_PATH.'BlogPost.php', $runner->getPath('src/Entity/BlogPost.php'));
            }),
        ];

        yield 'it_adds_the_marking_property_to_a_class_that_is_not_an_entity' => [self::buildWorkflowTest()
            ->run(static function (MakerTestRunner $runner) {
                $runner->copy('make-workflow/Order.php', 'src/Model/Order.php');

                $output = $runner->runMaker([], 'OrderWorkflow "\App\Model\Order" --transition=pay:pending:paid --no-interaction');

                self::assertStringNotContainsString('make:migration', $output);
                self::assertStringContainsString('#[AsWorkflow(supports: Order::class)]', file_get_contents($runner->getPath('src/Workflow/OrderWorkflow.php')));
                self::assertFileEquals(self::EXPECTED_PATH.'Order.php', $runner->getPath('src/Model/Order.php'));
            }),
        ];

        yield 'it_repeats_the_attribute_of_a_transition_with_several_places_to_start_from' => [self::buildWorkflowTest()
            ->run(static function (MakerTestRunner $runner) {
                $runner->copy('make-workflow/Order.php', 'src/Model/Order.php');

                $runner->runMaker([], 'OrderWorkflow "\App\Model\Order" --transition=pay:pending:paid --transition=pay:overdue:paid --transition=remind:pending:overdue --no-interaction');

                self::assertStringContainsString(<<<'EOF'
                        #[Transition(from: 'pending', to: 'paid')]
                        #[Transition(from: 'overdue', to: 'paid')]
                        public const PAY = 'pay';

                        #[Transition(from: 'pending', to: 'overdue')]
                        public const REMIND = 'remind';
                    EOF, file_get_contents($runner->getPath('src/Workflow/OrderWorkflow.php')));
            }),
        ];

        yield 'it_rejects_invalid_arguments_non_interactively' => [self::buildWorkflowTest()
            ->run(static function (MakerTestRunner $runner) {
                $runner->copy('make-workflow/Order.php', 'src/Model/Order.php');

                $invalidArguments = [
                    '--transition=pay:pending:paid' => 'Pass the name of the class and the class of its subjects',
                    'OrderWorkflow "\App\Model\Order"' => 'Pass at least one transition',
                    'OrderWorkflow "\App\Model\Order" --transition=pay:pending' => 'The transition "pay:pending" must be written as "name:from:to"',
                    'OrderWorkflow "\App\Model\Order" --transition=pay-now:pending:paid' => '"pay-now" is not a valid transition name',
                    'OrderWorkflow "\App\Model\Order" --transition=pay:pending:paid --transition=Pay:overdue:paid' => 'The "pay" and "Pay" transitions would have the same constant: PAY.',
                    'OrderWorkflow Invoice --transition=pay:pending:paid' => 'The "App\Entity\Invoice" class does not exist.',
                ];

                foreach ($invalidArguments as $arguments => $expectedError) {
                    $output = $runner->runMaker([], $arguments.' --no-interaction', allowedToFail: true);

                    self::assertStringContainsString($expectedError, $output, \sprintf('"%s" was not rejected.', $arguments));
                }

                self::assertDirectoryDoesNotExist($runner->getPath('src/Workflow'));
                self::assertFileEquals(\dirname(__DIR__).'/fixtures/make-workflow/Order.php', $runner->getPath('src/Model/Order.php'));
            }),
        ];

        yield 'it_requires_the_attributes_of_symfony_workflow_8_2' => [self::buildMakerTest()
            ->addRequiredPackageVersion('symfony/workflow', '<8.2')
            ->run(static function (MakerTestRunner $runner) {
                $output = $runner->runMaker([], 'BlogPublishingWorkflow BlogPost --transition=publish:draft:published --no-interaction', allowedToFail: true);

                self::assertStringContainsString('requires symfony/workflow 8.2 or higher', $output);
                self::assertDirectoryDoesNotExist($runner->getPath('src/Workflow'));
            }),
        ];
    }

    private static function buildWorkflowTest(): MakerTestDetails
    {
        // the #[AsWorkflow] attribute exists since Symfony 8.2
        return self::buildMakerTest()->addRequiredPackageVersion('symfony/workflow', '>=8.2');
    }
}
