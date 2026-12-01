<?php

declare(strict_types=1);

namespace App\Tests\Module\AccountCentre\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Uid\Ulid;

/**
 * AC02-D: de intrek-route is niet bruikbaar zonder login en alleen via POST.
 */
final class ApplicationWithdrawRouteTest extends WebTestCase
{
    public function testAnonymousUserIsRedirectedToLoginAndCannotWithdraw(): void
    {
        $client = static::createClient();
        $client->request('POST', sprintf('/account/applications/%s/cancel', new Ulid()), ['_token' => 'x']);

        self::assertResponseRedirects('/auth/login');
    }

    public function testWithdrawRouteDoesNotAcceptGet(): void
    {
        $client = static::createClient();
        $client->request('GET', sprintf('/account/applications/%s/cancel', new Ulid()));

        self::assertResponseStatusCodeSame(405);
    }
}
