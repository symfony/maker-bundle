<?php

namespace App\Tests;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class GeneratedCrudControllerTest extends WebTestCase
{
    public function testDatePointFields()
    {
        $client = self::createClient();
        $crawler = $client->request('GET', '/sweet/food/new');
        $this->assertResponseIsSuccessful();

        // each column gets the field that matches what it stores
        $this->assertCount(1, $crawler->filter('input[type="datetime-local"][name="sweet_food[bakedAt]"]'));
        $this->assertCount(1, $crawler->filter('input[type="date"][name="sweet_food[bestBefore]"]'));
        $this->assertCount(1, $crawler->filter('input[type="time"][name="sweet_food[servedAt]"]'));

        $client->submitForm('Save', [
            'sweet_food[title]' => 'Candy',
            'sweet_food[bakedAt]' => '2026-11-29T10:30',
            'sweet_food[bestBefore]' => '2026-12-24',
            'sweet_food[servedAt]' => '16:00',
        ]);
        $this->assertResponseRedirects('/sweet/food');

        // index
        $client->followRedirect();
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('table', '2026-11-29 10:30:00');
        $this->assertSelectorTextContains('table', '2026-12-24');
        $this->assertSelectorTextContains('table', '16:00:00');

        // show
        $client->clickLink('show');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('table', '2026-11-29 10:30:00');
        $this->assertSelectorTextContains('table', '2026-12-24');
        $this->assertSelectorTextContains('table', '16:00:00');

        // edit
        $crawler = $client->clickLink('edit');
        $this->assertResponseIsSuccessful();
        $this->assertSame('2026-11-29T10:30', $crawler->filter('input[name="sweet_food[bakedAt]"]')->attr('value'));
        $this->assertSame('2026-12-24', $crawler->filter('input[name="sweet_food[bestBefore]"]')->attr('value'));
        $this->assertSame('16:00', $crawler->filter('input[name="sweet_food[servedAt]"]')->attr('value'));
    }
}
