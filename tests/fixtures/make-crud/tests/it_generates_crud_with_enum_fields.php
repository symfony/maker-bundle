<?php

namespace App\Tests;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class GeneratedCrudControllerTest extends WebTestCase
{
    public function testEnumFields()
    {
        $client = self::createClient();
        $client->request('GET', '/sweet/food/new');
        $this->assertResponseIsSuccessful();

        $client->submitForm('Save', [
            'sweet_food[title]' => 'Candy',
            'sweet_food[role]' => 'admin',
        ]);
        $this->assertResponseRedirects('/sweet/food');

        // index
        $client->followRedirect();
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('table', 'ADMIN');

        // show
        $client->clickLink('show');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('table', 'ADMIN');
    }
}
