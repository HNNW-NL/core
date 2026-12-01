<?php

namespace App\Tests\Smoke;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class SmokeTest extends WebTestCase
{
    public function testPublicRoutesAreSuccessful(): void
    {
        $client = static::createClient();

        $client->request('GET', '/');
        $this->assertResponseIsSuccessful();

        $client->request('GET', '/auth/login');
        $this->assertResponseIsSuccessful();
    }

    public function testAccountRouteRedirectsOrProtects(): void
    {
        $client = static::createClient();
        
        $client->request('GET', '/account');
        $this->assertResponseStatusCodeSame(302);
    }
}