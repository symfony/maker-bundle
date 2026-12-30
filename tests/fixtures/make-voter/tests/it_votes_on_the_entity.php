<?php

namespace App\Tests;

use App\Entity\EntityFixture;
use App\Security\Voter\EntityFixtureVoter;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authorization\AccessDecision;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;

class GeneratedVoterTest extends KernelTestCase
{
    public function testRulesVoteOnTheEntityOnly()
    {
        $accessDecisionManager = self::getContainer()->get(AccessDecisionManagerInterface::class);

        $accessDecision = new AccessDecision();
        self::assertFalse($accessDecisionManager->decide(new NullToken(), [EntityFixtureVoter::EDIT], new EntityFixture(), $accessDecision));
        self::assertContains(EntityFixtureVoter::class.'::canEdit', array_column($accessDecision->votes, 'voter'));

        $accessDecision = new AccessDecision();
        self::assertFalse($accessDecisionManager->decide(new NullToken(), [EntityFixtureVoter::EDIT], new \stdClass(), $accessDecision));
        self::assertNotContains(EntityFixtureVoter::class.'::canEdit', array_column($accessDecision->votes, 'voter'));
    }
}
