<?php

namespace App\Tests\Module\Main\Controller;

use App\Entity\Common\Status;
use App\Entity\Project\PackageTask;
use App\Entity\Project\ProjectParticipant;
use App\Tests\Support\WorkProjectFixture;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

final class Ms10AcceptanceTest extends WebTestCase
{
    #[DataProvider('emptyProjectCases')]
    public function testEmptyTaskListExplainsThatThereAreNoTasks(bool $withEmptyWorkPackage): void
    {
        $client = static::createClient(['debug' => false]);
        $em = $this->entityManager();
        $data = new WorkProjectFixture($em);
        $member = $data->account('D1');
        $project = $data->project('ms10-empty', $data->account('L1'));
        $data->participant($project, $member);
        if ($withEmptyWorkPackage) {
            $data->package($project, 'empty-package');
        }
        $em->flush();

        $client->loginUser($member);
        $page = $client->request('GET', '/projects/ms10-empty/tasks');

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('.project-tasks article');
        self::assertMatchesRegularExpression('/(?:geen taken|nog geen taken)/iu', $page->filter('.project-tasks')->text());
    }

    public static function emptyProjectCases(): iterable
    {
        yield 'no work packages' => [false];
        yield 'work package without tasks' => [true];
    }

    /** MS10-P1: every filter is exercised independently, then together. */
    public function testTaskDetailsAndFiltersUseTheCurrentProject(): void
    {
        $client = static::createClient(['debug' => false]);
        $em = $this->entityManager();
        $data = new WorkProjectFixture($em);
        $member = $data->account('D1');
        $otherMember = $data->account('D2');
        $leader = $data->account('L1');
        $project = $data->project('ms10-filters', $leader);
        $otherProject = $data->project('ms10-other', $leader);
        $data->participant($project, $member);
        $data->participant($project, $otherMember);
        $data->participant($otherProject, $member);
        $research = $data->package($project, 'research');
        $writing = $data->package($project, 'writing');
        $mine = $data->task($research, 'mine-research', 'completed')->setAssignedProfile($member->getProfile())
            ->setDescription('Controleer alle bronverwijzingen.')
            ->setDueDate(new \DateTimeImmutable('2026-12-15'));
        $data->task($research, 'theirs-research', 'completed')->setAssignedProfile($otherMember->getProfile());
        $data->task($writing, 'mine-writing')->setAssignedProfile($member->getProfile());
        $data->task($data->package($otherProject, 'other-package'), 'foreign-task');
        $data->task($research, 'archived-task')->softDelete();
        $em->flush();

        $client->loginUser($member);
        $path = '/projects/ms10-filters/tasks';
        $page = $client->request('GET', $path);
        self::assertResponseIsSuccessful();
        self::assertSame(['mine-research', 'mine-writing', 'theirs-research'], $this->taskTitles($page));
        $card = $page->filter('.project-tasks article')->reduce(
            static fn (Crawler $entry): bool => $entry->filter('h4')->text() === 'mine-research',
        );
        foreach (['research', 'Controleer alle bronverwijzingen.', 'completed', 'D1 Test', '15-12-2026'] as $detail) {
            self::assertStringContainsString($detail, $card->text());
        }

        $filters = $page->filter('form[method="get"][action="' . $path . '"]');
        self::assertCount(1, $filters, 'Expected one task filter form.');
        $byPackage = ['workPackage' => $research->getId()->toRfc4122()];
        $byStatus = ['status' => $mine->getStatus()->getId()->toRfc4122()];
        $byAssignee = ['mine' => '1'];
        foreach ([
            [$byPackage, ['mine-research', 'theirs-research']],
            [$byStatus, ['mine-research', 'theirs-research']],
            [$byAssignee, ['mine-research', 'mine-writing']],
            [$byPackage + $byStatus + $byAssignee, ['mine-research']],
            [['workPackage' => $writing->getId()->toRfc4122()] + $byStatus, []],
        ] as [$values, $titles]) {
            $filtered = $client->submit($filters->form(), $values);
            self::assertResponseIsSuccessful();
            self::assertSame($titles, $this->taskTitles($filtered));
            if ($titles === []) {
                self::assertSelectorTextContains('.project-tasks', 'Geen taken gevonden');
            }
        }
    }

    /** MS10-P3, T1: switching to another private project, or leaving a project, denies task access. */
    public function testUnknownProjectAndLostMembershipDoNotExposeTasks(): void
    {
        $client = static::createClient(['debug' => false]);
        $em = $this->entityManager();
        $data = new WorkProjectFixture($em);
        $member = $data->account('D1');
        $leader = $data->account('L1');
        $project = $data->project('ms10-member', $leader);
        $foreign = $data->project('ms10-foreign', $leader);
        $membership = $data->participant($project, $member);
        $task = $data->task($data->package($project, 'mine'), 'task-member-only');
        $data->task($data->package($foreign, 'foreign'), 'task-foreign-secret');
        $em->flush();

        $client->loginUser($member);
        $page = $client->request('GET', '/projects/ms10-member/tasks');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.project-tasks', 'task-member-only');
        $form = $page->filter('form[action$="/' . $task->getId()->toRfc4122() . '/enroll"]')->form();
        $client->request('GET', '/projects/ms10-unknown/tasks');
        self::assertResponseStatusCodeSame(404);
        $client->request('GET', '/projects/ms10-foreign/tasks');
        self::assertResponseStatusCodeSame(403);
        self::assertStringNotContainsString('task-foreign-secret', (string) $client->getResponse()->getContent());

        $em = $this->entityManager();
        $em->find(ProjectParticipant::class, $membership->getId())->leave();
        $em->flush();
        $client->request('GET', '/projects/ms10-member/tasks');
        self::assertResponseStatusCodeSame(403);
        self::assertStringNotContainsString('task-member-only', (string) $client->getResponse()->getContent());
        $before = $this->taskRow($task);
        $client->submit($form);
        self::assertResponseStatusCodeSame(403);
        self::assertSame($before, $this->taskRow($task));
    }

    /** Parts of MS10-A1/A2: two separately authenticated sessions open the same available task. */
    public function testSecondParticipantWithAnOlderFormCannotOverwriteTheClaim(): void
    {
        $first = static::createClient(['debug' => false]);
        $second = new KernelBrowser($first->getKernel());
        $em = $this->entityManager();
        $data = new WorkProjectFixture($em);
        $d1 = $data->account('D1');
        $d2 = $data->account('D2');
        $project = $data->project('ms10-claim', $data->account('L1'));
        $data->participant($project, $d1);
        $data->participant($project, $d2);
        $task = $data->task($data->package($project, 'claim-package'), 'claim-task');
        $em->flush();

        $first->loginUser($d1);
        $second->loginUser($d2);
        $path = '/projects/ms10-claim/tasks';
        $claimPath = $path . '/' . $task->getId()->toRfc4122() . '/enroll';
        $selector = 'form[action="' . $claimPath . '"]';
        $firstPage = $first->request('GET', $path);
        self::assertSame(200, $first->getResponse()->getStatusCode());
        $firstForm = $firstPage->filter($selector)->form();
        $secondPage = $second->request('GET', $path);
        self::assertSame(200, $second->getResponse()->getStatusCode());
        $secondForm = $secondPage->filter($selector)->form();

        $first->submit($firstForm);
        self::assertSame(303, $first->getResponse()->getStatusCode());
        $first->followRedirect();
        self::assertSame(200, $first->getResponse()->getStatusCode());
        self::assertNotEmpty($first->getCrawler()->filter('.alert-success')->text());
        $second->submit($secondForm);
        self::assertSame(303, $second->getResponse()->getStatusCode());
        $second->followRedirect();
        self::assertSame(200, $second->getResponse()->getStatusCode());
        self::assertMatchesRegularExpression('/toegewezen|geclaimd/iu', $second->getCrawler()->filter('.alert-warning')->text());

        $em = $this->entityManager();
        $em->clear();
        $stored = $em->find(PackageTask::class, $task->getId());
        self::assertEquals($d1->getProfile()->getId(), $stored->getAssignedProfile()?->getId());
    }

    /** MS10-P3/T1 and G05: a real form token cannot relocate a task, and bad tokens cannot mutate it. */
    public function testClaimRejectsWrongProjectAndInvalidCsrfWithoutAWrite(): void
    {
        $client = static::createClient(['debug' => false]);
        $em = $this->entityManager();
        $data = new WorkProjectFixture($em);
        $member = $data->account('D1');
        $leader = $data->account('L1');
        $project = $data->project('ms10-source', $leader);
        $otherProject = $data->project('ms10-target', $leader);
        $data->participant($project, $member);
        $data->participant($otherProject, $member);
        $task = $data->task($data->package($project, 'source'), 'secured-task');
        $em->flush();
        $before = $this->taskRow($task);

        $client->loginUser($member);
        $claimPath = '/projects/ms10-source/tasks/' . $task->getId()->toRfc4122() . '/enroll';
        $page = $client->request('GET', '/projects/ms10-source/tasks');
        self::assertResponseIsSuccessful();
        $form = $page->filter('form[action="' . $claimPath . '"]')->form();
        $client->request('POST', str_replace('ms10-source', 'ms10-target', $claimPath), $form->getPhpValues());
        self::assertResponseStatusCodeSame(404);
        self::assertSame($before, $this->taskRow($task));

        $client->submit($form, ['_token' => 'invalid-test-token']);
        self::assertSame(303, $client->getResponse()->getStatusCode());
        $client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.alert-danger', 'Ongeldige aanvraag');
        self::assertSame($before, $this->taskRow($task));
    }

    /** MS10-P2/P3: a rendered claim form does not make a completed task available. */
    public function testServerRejectsClaimAfterTheTaskIsCompleted(): void
    {
        $client = static::createClient(['debug' => false]);
        $em = $this->entityManager();
        $data = new WorkProjectFixture($em);
        $member = $data->account('D1');
        $project = $data->project('ms10-closed-task', $data->account('L1'));
        $data->participant($project, $member);
        $task = $data->task($data->package($project, 'claim-package'), 'completed-after-opening');
        $completed = $data->status('PackageTask', 'completed');
        $em->flush();

        $client->loginUser($member);
        $page = $client->request('GET', '/projects/ms10-closed-task/tasks');
        self::assertResponseIsSuccessful();
        $form = $page->filter('form[action$="/' . $task->getId()->toRfc4122() . '/enroll"]')->form();
        $em = $this->entityManager();
        $em->find(PackageTask::class, $task->getId())->setStatus($em->find(Status::class, $completed->getId()));
        $em->flush();
        $before = $this->taskRow($task);

        $client->submit($form);
        self::assertSame(303, $client->getResponse()->getStatusCode());
        $client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.alert-warning', 'niet meer beschikbaar');
        self::assertSame($before, $this->taskRow($task));
    }

    /** @return list<string> */
    private function taskTitles(Crawler $page): array
    {
        $titles = $page->filter('.project-tasks article h4')->each(static fn (Crawler $heading): string => $heading->text());
        sort($titles);

        return $titles;
    }

    private function taskRow(PackageTask $task): array
    {
        $row = $this->entityManager()->getConnection()->fetchAssociative(
            'SELECT * FROM package_tasks WHERE id = ?', [$task->getId()], ['ulid'],
        );
        self::assertIsArray($row);

        return $row;
    }

    private function entityManager(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }
}
