<?php

namespace App\Tests\Module\AccountCentre\Controller;

use App\Entity\Account\Account;
use App\Entity\Account\Profile;
use App\Entity\Project\{Project, ProjectParticipant};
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
    private ProjectParticipant $participant;

    protected static function getKernelClass(): string
    {
        return Kernel::class;
    }

    private function browser(bool $authenticated = true, bool $debug = true): KernelBrowser
    {
        $this->account = (new Account())->setUsername('ac11-owner')->setEmail('ac11-owner@example.test')->setPasswordHash('test-hash');
        $this->otherAccount = (new Account())->setUsername('ac11-other')->setEmail('ac11-other@example.test')->setPasswordHash('other-test-hash');
        $accounts = $this->createStub(EntityRepository::class);
        $accounts->method('find')->willReturnCallback(function ($id): ?Account {
            foreach ([$this->account, $this->otherAccount] as $account) {
                if ($account->getId()->equals($id)) {
                    return $account;
                }
            }

            return null;
        });
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('getRepository')->willReturn($accounts);
        $project = (new Project())->setOwnerAccount($this->account)->setSlug('ac11-private-team')->setTitle('Private AC11 team')->setVisibility('private');
        $this->participant = (new ProjectParticipant())
            ->setProject($project)
            ->setProfile((new Profile())->setAccount($this->account));
        $this->participant->join();
        $project->getParticipants()->add($this->participant);
        $projects = $this->createStub(ProjectRepository::class);
        $projects->method('findOneVisibleBySlug')->willReturn($project);

        $client = self::createClient(['debug' => $debug]);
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

    public function testValidConfirmationReturnsToPublicHomepageWithSingleUseNotice(): void
    {
        $client = $this->browser();
        $page = $client->request('GET', '/account/signoff');
        $session = $client->getSession();
        $session->set('ac11_private_marker', 'must-not-survive-logout');
        $session->save();
        $oldId = $session->getId();

        $client->submit($page->selectButton('Uitloggen bevestigen')->form());

        self::assertResponseRedirects('http://localhost/');
        self::assertNotSame($oldId, $client->getRequest()->getSession()->getId());
        self::assertFalse($client->getRequest()->getSession()->has('ac11_private_marker'));
        $this->assertPrivateResponse($client);
        $client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertPageTitleContains('Home');
        self::assertSelectorTextContains('[role="status"]', 'Je bent uitgelogd.');
        self::assertSelectorExists('#hnnw-header a[href="/auth/login"]');
        self::assertSelectorNotExists('#hnnw-header a[href="/account"]');
        $this->assertPrivateResponse($client);
        if ($directory = getenv('AC11_SCREENSHOT_DIR')) {
            if (!is_dir($directory)) { mkdir($directory, 0777, true); }
            file_put_contents($directory.'/logout-home.html', $client->getResponse()->getContent());
        }

        $client->request('GET', '/');
        self::assertSelectorNotExists('[role="status"]');
        $client->request('GET', '/account');
        self::assertResponseRedirects('/auth/login');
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
        yield 'empty' => [['_csrf_token' => '']];
        yield 'null' => [['_csrf_token' => null]];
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
        self::assertResponseRedirects('http://localhost/');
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
        self::assertResponseRedirects('http://localhost/');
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

    public static function otherSessions(): iterable
    {
        yield 'other user' => [false];
        yield 'same user on another device' => [true];
    }

    #[DataProvider('otherSessions')]
    public function testLogoutPreservesAccountsParticipationAndOtherSessions(bool $sameUser): void
    {
        $client = $this->browser();
        $page = $client->request('GET', '/account/signoff');
        $joinedAt = $this->participant->getJoinedAt();
        $participantId = $this->participant->getId();
        $firstCookies = $client->getCookieJar()->all();
        $firstSessionId = $client->getRequest()->getSession()->getId();
        $client->getCookieJar()->clear();
        $survivingAccount = $sameUser ? $this->account : $this->otherAccount;
        $client->loginUser($survivingAccount);
        $client->request('GET', '/account/signoff');
        self::assertResponseIsSuccessful();
        self::assertNotSame($firstSessionId, $client->getRequest()->getSession()->getId());
        $secondCookies = $client->getCookieJar()->all();
        $client->getCookieJar()->clear();
        foreach ($firstCookies as $cookie) { $client->getCookieJar()->set($cookie); }
        $client->submit($page->selectButton('Uitloggen bevestigen')->form());
        self::assertResponseRedirects('http://localhost/');
        $client->getCookieJar()->clear();
        foreach ($secondCookies as $cookie) { $client->getCookieJar()->set($cookie); }
        $client->request('GET', '/account/signoff');
        self::assertResponseIsSuccessful();
        self::assertSame($survivingAccount->getUserIdentifier(), self::getContainer()->get('security.token_storage')->getToken()->getUserIdentifier());
        self::assertNull($this->account->getDeletedAt());
        self::assertNull($this->otherAccount->getDeletedAt());
        self::assertSame($participantId, $this->participant->getId());
        self::assertSame($joinedAt, $this->participant->getJoinedAt());
        self::assertNull($this->participant->getLeftAt());
        self::assertTrue($this->participant->getProject()->getParticipants()->contains($this->participant));
    }

    public function testCancelKeepsTheSessionAndProjectAccess(): void
    {
        $client = $this->browser();
        $client->request('GET', '/account/signoff');
        $id = $client->getRequest()->getSession()->getId();
        self::assertSelectorExists('a[href="/account"]');
        $client->request('GET', '/projects/ac11-private-team/chat');
        self::assertResponseIsSuccessful();
        self::assertSame($id, $client->getRequest()->getSession()->getId());
    }

    public function testCrossSiteConfirmationCannotEndTheSession(): void
    {
        $client = $this->browser();
        $page = $client->request('GET', '/account/signoff');
        $id = $client->getRequest()->getSession()->getId();
        $csrf = $page->filter('input[name="_csrf_token"]')->attr('value');
        $client->request('POST', '/auth/logout', ['_csrf_token' => $csrf], [], [
            'HTTP_ORIGIN' => 'https://other.example.test',
            'HTTP_REFERER' => 'https://other.example.test/',
            'HTTP_SEC_FETCH_SITE' => 'cross-site',
        ]);
        self::assertResponseRedirects('/account/signoff', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('[role="alert"]', 'Het formulier is verlopen');
        self::assertSame($id, $client->getRequest()->getSession()->getId());
        $client->request('GET', '/projects/ac11-private-team/chat');
        self::assertResponseIsSuccessful();
    }

    public function testExpiredSessionDoesNotShowSuccessOrPrivateData(): void
    {
        $client = $this->browser();
        $page = $client->request('GET', '/account/signoff');
        $client->getCookieJar()->clear();
        $client->submit($page->selectButton('Uitloggen bevestigen')->form());
        self::assertResponseRedirects('http://localhost/');
        $client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('[role="status"]');
        self::assertSelectorNotExists('#hnnw-header a[href="/account"]');
        $client->request('GET', '/account');
        self::assertResponseRedirects('/auth/login');
    }

    public function testPrivateTeamRemainsUnavailableToAnotherUser(): void
    {
        // Check the public error response, without the development exception inspector.
        $client = $this->browser(debug: false);
        $client->loginUser($this->otherAccount);
        $client->request('GET', '/projects/ac11-private-team/chat');
        self::assertResponseStatusCodeSame(403);
        self::assertStringNotContainsString('Private AC11 team', $client->getResponse()->getContent());
        $this->assertPrivateResponse($client);
    }

    public function testAnonymousPublicPageDoesNotGetSessionCachePolicy(): void
    {
        $client = $this->browser(false);
        $client->request('GET', '/');
        self::assertResponseIsSuccessful();
        self::assertFalse($client->getResponse()->headers->hasCacheControlDirective('no-store'));
        self::assertSelectorNotExists('[role="status"]');
    }
}
