<?php

namespace App\Tests\Smoke;

use App\Kernel;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class SmokeTest extends WebTestCase
{
    protected static function getKernelClass(): string
    {
        return Kernel::class;
    }

    public function testPublicAndMainRoutesAreAccessible(): void
    {
        $client = static::createClient();

        $client->request('GET', '/');
        $this->assertResponseIsSuccessful();

        $client->request('GET', '/projects');
        $this->assertResponseIsSuccessful();
    }

    public function testLoginRouteIsReachable(): void
    {
        $client = static::createClient();
        $client->request('GET', '/account');
        
        $response = $client->getResponse();
        $this->assertTrue(
            $response->isSuccessful() || $response->isRedirect()
        );
    }
}