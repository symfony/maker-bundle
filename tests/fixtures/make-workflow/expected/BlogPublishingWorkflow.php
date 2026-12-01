<?php

namespace App\Workflow;

use App\Entity\BlogPost;
use Symfony\Component\Workflow\Attribute\AsWorkflow;
use Symfony\Component\Workflow\Attribute\Transition;
use Symfony\Component\Workflow\WorkflowTrait;

#[AsWorkflow(supports: BlogPost::class)]
final class BlogPublishingWorkflow
{
    use WorkflowTrait;

    #[Transition(from: 'draft', to: 'reviewed')]
    public const TO_REVIEW = 'to_review';

    #[Transition(from: 'reviewed', to: 'published')]
    public const PUBLISH = 'publish';
}
