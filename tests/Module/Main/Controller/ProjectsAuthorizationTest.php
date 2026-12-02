<?php

declare(strict_types=1);

namespace App\Tests\Module\Main\Controller;

use App\Entity\Account\Account;
use App\Entity\Common\Status;
use App\Entity\Project\Project;
use App\Entity\Project\ProjectApplication;
use App\Entity\Project\ProjectParticipant;
use App\Entity\Project\ProjectRole;
use App\Security\ProjectPermission;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class ProjectsAuthorizationTest extends WebTestCase
{
    private const string PROJECT = 'ms04-openbaar-project-01';
    private const string OTHER_PROJECT = 'ms04-openbaar-project-02';
    private const string DRAFT = 'ms04-conceptproject';

    private EntityManagerInterface $entityManager;
    private KernelBrowser $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = self::createClient();

        $this->entityManager = self::getContainer()->get(
            EntityManagerInterface::class
        );
    }

    private function project(string $slug = self::PROJECT): Project
    {
        $project = $this->entityManager
            ->getRepository(Project::class)
            ->findOneBy(['slug' => $slug]);

        self::assertNotNull($project, 'Required project fixture is missing.');

        return $project;
    }

    private function account(string $username = 'AdminUser'): Account
    {
        $account = $this->entityManager
            ->getRepository(Account::class)
            ->findOneBy(['username' => $username]);

        self::assertNotNull($account);
        self::assertNotNull($account->getProfile());

        return $account;
    }

    private function regularAccount(): Account
    {
        $account = $this->account();

        if ($account->getAdmin() !== null) {
            $this->entityManager->remove($account->getAdmin());
            $account->setAdmin(null);
            $this->entityManager->flush();
        }

        self::assertNotContains('ROLE_ADMIN', $account->getRoles());

        return $account;
    }

    private function participant(
        Project $project,
        Account $account,
        int $permissions,
        bool $former = false,
    ): ProjectParticipant {
        $status = $this->entityManager
            ->getRepository(Status::class)
            ->findOneBy([
                'scope' => 'ProjectParticipant',
                'name' => 'active',
            ]);

        self::assertNotNull($status);

        $role = (new ProjectRole())
            ->setProject($project)
            ->setName('MS05 integration test role')
            ->setPermissionsMask($permissions);

        $participant = (new ProjectParticipant())
            ->setProject($project)
            ->setProfile($account->getProfile())
            ->setStatus($status)
            ->setRole($role);

        $participant->join();

        if ($former) {
            $participant->leave();
        }

        $this->entityManager->persist($role);
        $this->entityManager->persist($participant);
        $this->entityManager->flush();

        return $participant;
    }

    public static function teamRoutes(): iterable
    {
        foreach ([
            'chat',
            'participants',
            'reviews',
            'tasks',
            'updates',
            'work-packages',
        ] as $route) {
            yield $route => [$route];
        }
    }

    public function testAuthorizedParticipantGetsTeamNavigation(): void
    {
        $account = $this->regularAccount();
        $project = $this->project();

        self::assertNotEquals(
            $account->getId(),
            $project->getOwnerAccount()?->getId()
        );

        $this->participant(
            $project,
            $account,
            ProjectPermission::VIEW->value
        );

        $this->client->loginUser($account);
        $this->client->request('GET', '/projects/' . self::PROJECT);

        self::assertResponseIsSuccessful();
        self::assertSelectorExists(
            'nav[aria-label="Projectnavigatie"]'
        );

        self::assertSelectorExists(
            'nav[aria-label="Projectnavigatie"] a[href="/projects/'
            . self::PROJECT . '/work-packages"]'
        );
    }

    public function testAuthorizedParticipantCanAccessParticipantsPage(): void
    {
        $account = $this->regularAccount();

        $this->participant(
            $this->project(),
            $account,
            ProjectPermission::VIEW->value
        );

        $this->client->loginUser($account);
        $this->client->request(
            'GET',
            '/projects/' . self::PROJECT . '/participants'
        );

        self::assertResponseIsSuccessful();
    }

    #[DataProvider('teamRoutes')]
    public function testUnrelatedAuthenticatedUserCannotAccessTeamRoute(
        string $route
    ): void {
        $account = $this->regularAccount();

        $this->client->loginUser($account);
        $this->client->request(
            'GET',
            '/projects/' . self::PROJECT . '/' . $route
        );

        self::assertResponseStatusCodeSame(403);
    }

    #[DataProvider('teamRoutes')]
    public function testParticipantOfAnotherProjectCannotAccessTeamRoute(
        string $route
    ): void {
        $account = $this->regularAccount();

        $this->participant(
            $this->project(self::OTHER_PROJECT),
            $account,
            ProjectPermission::VIEW->value
        );

        $this->client->loginUser($account);
        $this->client->request(
            'GET',
            '/projects/' . self::PROJECT . '/' . $route
        );

        self::assertResponseStatusCodeSame(403);
    }

    #[DataProvider('teamRoutes')]
    public function testFormerParticipantCannotAccessTeamRoute(
        string $route
    ): void {
        $account = $this->regularAccount();

        $this->participant(
            $this->project(),
            $account,
            ProjectPermission::VIEW->value,
            true
        );

        $this->client->loginUser($account);
        $this->client->request(
            'GET',
            '/projects/' . self::PROJECT . '/' . $route
        );

        self::assertResponseStatusCodeSame(403);
    }

    #[DataProvider('teamRoutes')]
    public function testParticipantWithoutViewPermissionCannotAccessTeamRoute(
        string $route
    ): void {
        $account = $this->regularAccount();

        $this->participant(
            $this->project(),
            $account,
            0
        );

        $this->client->loginUser($account);
        $this->client->request(
            'GET',
            '/projects/' . self::PROJECT . '/' . $route
        );

        self::assertResponseStatusCodeSame(403);
    }

    public function testAuthorizedAdminCanPreviewDraft(): void
    {
        $account = $this->account('AdminUser');

        self::assertContains('ROLE_ADMIN', $account->getRoles());
        self::assertNull($this->project(self::DRAFT)->getPublishedAt());

        $this->client->loginUser($account);
        $this->client->request(
            'GET',
            '/projects/' . self::DRAFT . '?preview=1'
        );

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains(
            '.project-detail__preview-notice',
            'Beheerderpreview'
        );

        self::assertSelectorNotExists(
            'nav[aria-label="Projectnavigatie"]'
        );

        self::assertSelectorNotExists(
            'a[href="/projects/' . self::DRAFT . '/apply"]'
        );

        self::assertStringContainsString(
            'no-store',
            (string) $this->client->getResponse()
                ->headers->get('Cache-Control')
        );
    }

    public function testAuthenticatedNonAdminCannotPreviewDraft(): void
    {
        $account = $this->regularAccount();

        $this->client->loginUser($account);
        $this->client->request(
            'GET',
            '/projects/' . self::DRAFT . '?preview=1'
        );

        self::assertResponseStatusCodeSame(403);
    }

    public function testAuthenticatedUserCannotApplyAfterProjectCloses(): void
    {
        $account = $this->regularAccount();
        $project = $this->project();

        $this->client->loginUser($account);

        $crawler = $this->client->request(
            'GET',
            '/projects/' . self::PROJECT . '/apply'
        );

        self::assertResponseIsSuccessful();

        $form = $crawler
            ->selectButton('Aanmelding versturen')
            ->form([
                'project_apply[motivation]' =>
                    'MS05 closed project acceptance test',
            ]);

        // Close the project after the visitor has obtained a valid form.
        $project->setEndDate(new \DateTimeImmutable('yesterday'));
        $this->entityManager->flush();

        $this->client->submit($form);

        self::assertResponseRedirects(
            '/projects/' . self::PROJECT . '/apply',
            303
        );

        $this->client->followRedirect();

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('form[name="project_apply"]');

        self::assertSelectorTextContains(
            '.project-apply',
            'Dit project neemt geen aanmeldingen aan.'
        );

        $entityManager = self::getContainer()->get(
            EntityManagerInterface::class
        );

        self::assertNull(
            $entityManager->getRepository(ProjectApplication::class)
                ->findOneBy([
                    'project' => $project->getId(),
                    'profile' => $account->getProfile()->getId(),
                ])
        );
    }

    public function testOwnApplicationStatusAppearsOnProjectDetail(): void
    {
        $account = $this->regularAccount();

        $this->client->loginUser($account);

        $this->client->request(
            'GET',
            '/projects/' . self::PROJECT . '/apply'
        );

        self::assertResponseIsSuccessful();

        $this->client->submitForm('Aanmelding versturen', [
            'project_apply[motivation]' =>
                'MS05 application status acceptance test',
        ]);

        self::assertResponseRedirects(
            '/projects/' . self::PROJECT . '/apply',
            303
        );

        $this->client->request(
            'GET',
            '/projects/' . self::PROJECT
        );

        self::assertResponseIsSuccessful();

        self::assertSelectorTextContains(
            '.project-detail__application-status',
            'Je aanvraagstatus: send'
        );

        self::assertSelectorNotExists(
            'a[href="/projects/' . self::PROJECT . '/apply"]'
        );

        $this->client->restart();

        $this->client->request(
            'GET',
            '/projects/' . self::PROJECT
        );

        self::assertResponseIsSuccessful();

        self::assertSelectorNotExists(
            '.project-detail__application-status'
        );
    }
}
