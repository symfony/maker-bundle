<?php

namespace App\Tests;

use App\Entity\BlogPost;
use App\Workflow\BlogPublishingWorkflow;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Workflow\Registry;

class GeneratedWorkflowTest extends KernelTestCase
{
    public function testTheSubjectsStartInTheFirstPlace()
    {
        $workflow = self::getContainer()->get(BlogPublishingWorkflow::class);
        $post = new BlogPost();

        $this->assertTrue($workflow->can($post, BlogPublishingWorkflow::TO_REVIEW));
        $this->assertFalse($workflow->can($post, BlogPublishingWorkflow::PUBLISH));
        $this->assertSame('draft', $post->getMarking());
    }

    public function testTheTransitionsMoveTheSubjects()
    {
        $workflow = self::getContainer()->get(BlogPublishingWorkflow::class);
        $post = new BlogPost();

        $workflow->apply($post, BlogPublishingWorkflow::TO_REVIEW);
        $this->assertSame('reviewed', $post->getMarking());

        $workflow->apply($post, BlogPublishingWorkflow::PUBLISH);
        $this->assertSame('published', $post->getMarking());
    }

    public function testTheWorkflowSupportsTheSubjects()
    {
        $registry = self::getContainer()->get(Registry::class);

        $this->assertSame('blog_publishing', $registry->get(new BlogPost())->getName());
    }
}
