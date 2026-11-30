<?php

namespace App\Tests\Module\AccountCentre\Controller;

use App\Entity\Account\Account;
use App\Entity\Project\Project;
use App\Kernel;
use App\Repository\Project\ProjectRepository;
use App\Security\AccountUserProvider;
use Doctrine\ORM\{EntityManagerInterface, EntityRepository};
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\{KernelBrowser, Test\WebTestCase};

final class SignoffSecurityTest extends WebTestCase
{
    private Account $account;
    private Account $otherAccount;

    protected static function getKernelClass(): string
    {
        return Kernel::class;
    }

    private function browser(bool $authenticated = true): KernelBrowser
    {
        $this->account = (new Account())->setUsername('ac11-owner')->setEmail('ac11-owner@example.test')->setPasswordHash('test-hash');
        $this->otherAccount = (new Account())->setUsername('ac11-other')->setEmail('ac11-other@example.test')->setPasswordHash('other-test-hash');
        $accounts = $this->createStub(EntityRepository::class);
        $accounts->method('find')->willReturnCallback(fn ($id) => $this->account->getId()->equals($id) ? $this->account : $this->otherAccount);
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('getRepository')->willReturn($accounts);
        $project = (new Project())->setOwnerAccount($this->account)->setSlug('ac11-private-team')->setTitle('Private AC11 team')->setVisibility('private');
        $projects = $this->createStub(ProjectRepository::class);
        $projects->method('findOneVisibleBySlug')->willReturn($project);

        $client = self::createClient();
        $client->disableReboot();
        $container = self::getContainer();
        $container->set(AccountUserProvider::class, new AccountUserProvider($entityManager));
        $container->set(ProjectRepository::class, $projects);
        if ($authenticated) {
            $client->loginUser($this->account);
        }

        return $client;
    }

    private function assertPrivateResponse(KernelBrowser $client): void
    {
        $headers = $client->getResponse()->headers;
        self::assertTrue($headers->hasCacheControlDirective('private'));
        self::assertTrue($headers->hasCacheControlDirective('no-store'));
        self::assertTrue($headers->hasCacheControlDirective('must-revalidate'));
        self::assertSame('0', (string) $headers->getCacheControlDirective('max-age'));
        self::assertSame('no-cache', $headers->get('Pragma'));
        self::assertSame('Thu, 01 Jan 1970 00:00:00 GMT', $headers->get('Expires'));
    }

    public function testAnonymousVisitorCannotOpenSignoff(): void
    {
        $client = $this->browser(false);
        $client->request('GET', '/account/signoff');
        self::assertResponseRedirects('/auth/login');
        self::assertSelectorNotExists('form[action="/auth/logout"]');
        $this->assertPrivateResponse($client);
    }

    public function testAuthenticatedAccountAndProjectPagesCannotBeCached(): void
    {
        $client = $this->browser();
        foreach (['/account/signoff', '/projects/ac11-private-team/chat', '/'] as $path) {
            $client->request('GET', $path);
            self::assertResponseIsSuccessful();
            $this->assertPrivateResponse($client);
        }
        if ($directory = getenv('AC11_SCREENSHOT_DIR')) {
            $client->request('GET', '/account/signoff');
            if (!is_dir($directory)) { mkdir($directory, 0777, true); }
            file_put_contents($directory.'/signoff.html', $client->getResponse()->getContent());
        }
    }

    public function testVisitingSignoffOrUsingGetCannotLogout(): void
    {
        $client = $this->browser();
        $page = $client->request('GET', '/account/signoff');
        self::assertResponseIsSuccessful();
        $sessionId = $client->getRequest()->getSession()->getId();
        $csrf = $page->filter('form[action="/auth/logout"] input[name="_csrf_token"]')->attr('value');
        $client->request('GET', '/auth/logout', ['_csrf_token' => $csrf]);
        self::assertResponseStatusCodeSame(405);
        $this->assertPrivateResponse($client);
        $client->request('GET', '/account/signoff');
        self::assertResponseIsSuccessful();
        self::assertSame($sessionId, $client->getRequest()->getSession()->getId());
        $client->request('GET', '/projects/ac11-private-team/chat');
        self::assertResponseIsSuccessful();
    }

    public static function invalidTokens(): iterable
    {
        yield 'missing' => [[]];
        yield 'invalid' => [['_csrf_token' => 'invalid']];
        yield 'array' => [['_csrf_token' => ['invalid']]];
    }

    #[DataProvider('invalidTokens')]
    public function testInvalidCsrfKeepsTheSessionAndAllowsRetry(array $input): void
    {
        $client = $this->browser();
        $client->request('GET', '/account/signoff');
        $sessionId = $client->getRequest()->getSession()->getId();
        $client->request('POST', '/auth/logout', $input);
        self::assertResponseRedirects('/account/signoff', 303);
        $this->assertPrivateResponse($client);
        $page = $client->followRedirect();
        self::assertSelectorTextContains('[role="alert"]', 'Het formulier is verlopen');
        self::assertSame($sessionId, $client->getRequest()->getSession()->getId());
        if ($directory = getenv('AC11_SCREENSHOT_DIR')) {
            if (!is_dir($directory)) { mkdir($directory, 0777, true); }
            file_put_contents($directory.'/signoff-error.html', $client->getResponse()->getContent());
        }
        $client->submit($page->selectButton('Uitloggen bevestigen')->form());
        self::assertResponseRedirects('/auth/login');
        $client->request('GET', '/account');
        self::assertResponseRedirects('/auth/login');
    }

    public function testOldSessionCookieCannotReadAccountOrProjectTeamDataAfterLogout(): void
    {
        $client = $this->browser();
        $page = $client->request('GET', '/account/signoff');
        $oldCookies = $client->getCookieJar()->all();
        $oldId = $client->getRequest()->getSession()->getId();
        self::assertSelectorExists('form[action="/auth/logout"] input[name="_csrf_token"]');
        $client->request('GET', '/projects/ac11-private-team/chat');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('ac11-private-team', $client->getResponse()->getContent());
        $client->submit($page->selectButton('Uitloggen bevestigen')->form());
        self::assertResponseRedirects('/auth/login');
        $this->assertPrivateResponse($client);
        self::assertNotSame($oldId, $client->getRequest()->getSession()->getId());

        foreach (['/account', '/account/modify', '/projects/ac11-private-team/chat'] as $path) {
            $client->getCookieJar()->clear();
            foreach ($oldCookies as $cookie) { $client->getCookieJar()->set($cookie); }
            $client->request('GET', $path, [], [], ['HTTP_IF_NONE_MATCH' => '*', 'HTTP_IF_MODIFIED_SINCE' => 'Wed, 31 Dec 2036 23:59:59 GMT']);
            self::assertResponseRedirects('/auth/login');
            self::assertStringNotContainsString('ac11-owner', $client->getResponse()->getContent());
            self::assertStringNotContainsString('ac11-private-team', $client->getResponse()->getContent());
            $this->assertPrivateResponse($client);
        }
    }

    public function testLogoutDoesNotDeleteAccountsOrEndAnotherUsersSession(): void
    {
        $client = $this->browser();
        $page = $client->request('GET', '/account/signoff');
        $firstCookies = $client->getCookieJar()->all();
        $firstSessionId = $client->getRequest()->getSession()->getId();
        $client->getCookieJar()->clear();
        $client->loginUser($this->otherAccount);
        $client->request('GET', '/account/signoff');
        self::assertResponseIsSuccessful();
        self::assertNotSame($firstSessionId, $client->getRequest()->getSession()->getId());
        $secondCookies = $client->getCookieJar()->all();
        $client->getCookieJar()->clear();
        foreach ($firstCookies as $cookie) { $client->getCookieJar()->set($cookie); }
        $client->submit($page->selectButton('Uitloggen bevestigen')->form());
        self::assertResponseRedirects('/auth/login');
        $client->getCookieJar()->clear();
        foreach ($secondCookies as $cookie) { $client->getCookieJar()->set($cookie); }
        $client->request('GET', '/account/signoff');
        self::assertResponseIsSuccessful();
        self::assertSame($this->otherAccount->getUserIdentifier(), self::getContainer()->get('security.token_storage')->getToken()->getUserIdentifier());
        self::assertNull($this->account->getDeletedAt());
        self::assertNull($this->otherAccount->getDeletedAt());
    }

    public function testAnonymousPublicPageDoesNotGetSessionCachePolicy(): void
    {
        $client = $this->browser(false);
        $client->request('GET', '/');
        self::assertResponseIsSuccessful();
        self::assertFalse($client->getResponse()->headers->hasCacheControlDirective('no-store'));
    }
}
