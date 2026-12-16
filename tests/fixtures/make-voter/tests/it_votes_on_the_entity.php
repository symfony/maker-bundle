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
        self::assertContains('The user must be logged in to access this resource.', self::getReasons($accessDecision));

        $accessDecision = new AccessDecision();
        self::assertFalse($accessDecisionManager->decide(new NullToken(), [EntityFixtureVoter::EDIT], new \stdClass(), $accessDecision));
        self::assertNotContains('The user must be logged in to access this resource.', self::getReasons($accessDecision));
    }

    private static function getReasons(AccessDecision $accessDecision): array
    {
        $reasons = [];
        foreach ($accessDecision->votes as $vote) {
            $reasons = [...$reasons, ...$vote->reasons];
        }

        return $reasons;
    }
}
