<?php

namespace App\Tests\Module\Org\Controller;

use App\Entity\Project\PackageTask;
use App\Entity\Project\Project;
use App\Entity\Project\WorkPackage;
use App\Tests\Support\WorkProjectFixture;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Form;

final class Or11AcceptanceTest extends WebTestCase
{
    private KernelBrowser $browser;
    private WorkProjectFixture $data;

    protected function setUp(): void
    {
        $this->browser = static::createClient(['debug' => false]);
        $this->data = new WorkProjectFixture($this->entityManager());
    }

    public function testEmptyProjectHasZeroTotalsAndDoesNotShowOtherPackages(): void
    {
        $manager = $this->data->account('O1');
        $project = $this->data->project('or11-empty', $manager);
        $other = $this->data->project('or11-other', $manager);
        $this->data->grantOrganisationManagement($project, $manager);
        $this->data->grantOrganisationManagement($other, $manager);
        $this->data->task($this->data->package($other, 'foreign-package'), 'foreign-task');
        $this->entityManager()->flush();

        $this->browser->loginUser($manager);
        $this->browser->request('GET', $this->path($other));
        self::assertResponseIsSuccessful();
        $this->browser->request('GET', $this->path($project));
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#work-packages-admin-view', 'Nog geen werkpakketten');
        self::assertSelectorNotExists('.work-package-card');
        self::assertSame(['0', '0', '0%'], $this->totals());
    }

    /** OR11-A1/P5/T3: the real create forms persist package and task, and the participant sees them on MS12. */
    public function testCreatingAPackageAndAddingATaskUpdatesMs12AndTheTotal(): void
    {
        $project = $this->managedProject('or11-create');
        $this->openManagement($project);
        $this->submit($this->browser->getCrawler()->selectButton('Werkpakket opslaan')->form(), [
            'title' => 'Bronnenonderzoek', 'slug' => 'bronnenonderzoek',
            'description' => 'Controleer de ontvangen bronnen.', 'dueDate' => '2026-12-15',
        ]);
        self::assertResponseRedirects($this->path($project), 303);
        $this->browser->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.work-package-card', 'Bronnenonderzoek');
        self::assertSelectorTextContains('.work-package-card', 'Nog geen taken');
        self::assertSelectorExists('.work-package-card a[href="/org/projects/modify/' . $project->getId() . '/tasks"]');
        self::assertSame(['1', '0', '0%'], $this->totals());

        $package = $this->entityManager()->getRepository(WorkPackage::class)->findOneBy(['slug' => 'bronnenonderzoek']);
        self::assertInstanceOf(WorkPackage::class, $package);
        self::assertEquals($project->getId(), $package->getProject()?->getId());
        self::assertSame('Controleer de ontvangen bronnen.', $package->getDescription());
        self::assertSame('2026-12-15', $package->getDueDate()?->format('Y-m-d'));

        $this->browser->request('GET', '/projects/or11-create/work-packages');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.project-work-packages', 'Bronnenonderzoek');
        $page = $this->browser->request('GET', $this->path($project));
        self::assertResponseIsSuccessful();
        $this->submit($page->selectButton('Taak opslaan')->form(), [
            'taskTitle' => 'Controleer drie bronnen', 'taskSlug' => 'controleer-drie-bronnen',
            'taskDescription' => 'Alle drie bronnen zijn gecontroleerd en benoemd.',
        ]);
        self::assertResponseRedirects($this->path($project), 303);
        $this->browser->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSame(['1', '1', '0%'], $this->totals());
        $task = $this->entityManager()->getRepository(PackageTask::class)->findOneBy(['slug' => 'controleer-drie-bronnen']);
        self::assertInstanceOf(PackageTask::class, $task);
        self::assertEquals($package->getId(), $task->getWorkPackage()?->getId());
        $this->browser->request('GET', '/projects/or11-create/work-packages');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.project-work-packages', 'Controleer drie bronnen');
        self::assertSelectorTextContains('.project-work-packages', '0/1');
    }

    /** OR11-A2/P2/P6/T4: retaining archived tasks matters as much as retaining open tasks. */
    #[DataProvider('retainedTaskCases')]
    public function testDeletingPackageWithTasksPreservesPackageAndTaskRows(bool $archived): void
    {
        $project = $this->managedProject('or11-preserve');
        $package = $this->data->package($project, 'preserved-package');
        $task = $this->data->task($package, 'preserved-task', 'completed')
            ->setDescription('Deze taak blijft bij het werkpakket bewaard.');
        if ($archived) {
            $task->softDelete();
        }
        $this->openManagement($project);
        $before = $this->storedProjectRows($project);
        self::assertCount(1, $before['tasks']);
        $this->browser->submitForm('Verwijderen');
        self::assertResponseRedirects($this->path($project), 303);
        $this->browser->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[role="alert"]', 'Een werkpakket met taken kan niet worden verwijderd.');
        self::assertSame($before, $this->storedProjectRows($project));
    }

    public static function retainedTaskCases(): iterable
    {
        yield 'completed task' => [false];
        yield 'archived task' => [true];
    }

    /** OR11-A3/P7/T5: invalid dates are rejected rather than normalised or partially saved. */
    public function testInvalidDateCannotSaveAWorkPackage(): void
    {
        $project = $this->managedProject('or11-invalid-date');
        $this->openManagement($project);
        $before = $this->storedProjectRows($project);
        $this->submit($this->browser->getCrawler()->selectButton('Werkpakket opslaan')->form(), [
            'title' => 'Ongeldige deadline', 'slug' => 'invalid-date', 'dueDate' => '2026-02-30',
        ]);
        if ($this->browser->getResponse()->isRedirect()) {
            $this->browser->followRedirect();
        }
        self::assertContains($this->browser->getResponse()->getStatusCode(), [200, 422]);
        self::assertMatchesRegularExpression(
            '/(?:geldige deadline|datum.*ongeldig|not valid|niet geldig|ongeldige datum)/iu',
            $this->browser->getCrawler()->text(),
        );
        self::assertSame($before, $this->storedProjectRows($project));
    }

    /** OR11-P4/T2: even an editor of both projects cannot use one project's form to edit the other. */
    public function testWorkPackageFromAnotherProjectCannotBeMovedOrEdited(): void
    {
        $project = $this->managedProject('or11-own');
        $owner = $project->getOwnerAccount();
        $other = $this->data->project('or11-foreign', $owner);
        $this->data->grantOrganisationManagement($other, $owner);
        $this->data->package($project, 'local-package');
        $foreign = $this->data->package($other, 'foreign-package');
        $this->openManagement($project);
        $ownBefore = $this->storedProjectRows($project);
        $foreignBefore = $this->storedProjectRows($other);
        $this->browser->submitForm('Werkpakket bijwerken', [
            'workPackageId' => (string) $foreign->getId(), 'title' => 'Niet opslaan', 'slug' => 'verplaatst',
        ]);
        self::assertResponseRedirects($this->path($project), 303);
        $this->browser->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[role="alert"]', 'Werkpakket niet gevonden in dit project.');
        self::assertSame($ownBefore, $this->storedProjectRows($project));
        self::assertSame($foreignBefore, $this->storedProjectRows($other));
    }

    /** OR11-P1/P3: a permitted update is visible after reloading and does not change the project. */
    public function testEditedTitleDescriptionAndDeadlineArePersisted(): void
    {
        $project = $this->managedProject('or11-edit');
        $package = $this->data->package($project, 'editable-package');
        $this->openManagement($project);
        $this->browser->submitForm('Werkpakket bijwerken', [
            'title' => 'Aangepast werkpakket', 'description' => 'Nieuwe beschrijving.', 'dueDate' => '2026-12-17',
        ]);
        self::assertResponseRedirects($this->path($project), 303);
        $this->browser->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.work-package-card h3', 'Aangepast werkpakket');
        $stored = $this->entityManager()->find(WorkPackage::class, $package->getId());
        self::assertEquals($project->getId(), $stored->getProject()?->getId());
        self::assertSame('Aangepast werkpakket', $stored->getTitle());
        self::assertSame('Nieuwe beschrijving.', $stored->getDescription());
        self::assertSame('2026-12-17', $stored->getDueDate()?->format('Y-m-d'));
    }

    /** OR11-A3: a participant who can see the project does not have organisation management rights. */
    public function testParticipantCannotOpenOrSaveAndUnknownIdReturnsNotFound(): void
    {
        $em = $this->entityManager();
        $project = $this->data->project('or11-denied', $this->data->account('O1'));
        $participant = $this->data->account('D1');
        $this->data->participant($project, $participant);
        $this->data->package($project, 'private-package');
        $em->flush();
        $before = $this->storedProjectRows($project);

        $this->browser->loginUser($participant);
        $this->browser->request('GET', '/org/projects/modify/not-an-id/work-packages');
        self::assertResponseStatusCodeSame(404);
        $this->browser->request('GET', $this->path($project));
        self::assertResponseStatusCodeSame(403);
        self::assertStringNotContainsString('private-package', (string) $this->browser->getResponse()->getContent());
        $this->browser->request('POST', $this->path($project), [
            '_action' => 'create_work_package', 'title' => 'Niet opslaan', 'slug' => 'denied-package',
        ]);
        self::assertResponseStatusCodeSame(403);
        self::assertSame($before, $this->storedProjectRows($project));
    }

    private function managedProject(string $slug): Project
    {
        $manager = $this->data->account('O1');
        $project = $this->data->project($slug, $manager);
        $this->data->grantOrganisationManagement($project, $manager);
        $this->data->participant($project, $manager);

        return $project;
    }

    private function openManagement(Project $project): void
    {
        $this->entityManager()->flush();
        $this->browser->loginUser($project->getOwnerAccount());
        $this->browser->request('GET', $this->path($project));
        self::assertResponseIsSuccessful();
    }

    /** Use the real field names rendered by either a plain or a Symfony form. */
    private function submit(Form $form, array $values): void
    {
        $fields = $form->getValues();
        $submitted = [];
        foreach ($values as $name => $value) {
            $matches = array_filter(array_keys($fields), static fn (string $field): bool =>
                $field === $name || str_ends_with($field, '[' . $name . ']'));
            self::assertCount(1, $matches, 'Expected exactly one form field named ' . $name);
            $submitted[reset($matches)] = $value;
        }
        $this->browser->submit($form, $submitted);
    }

    private function path(Project $project): string
    {
        return '/org/projects/modify/' . $project->getId() . '/work-packages';
    }

    /** @return list<string> */
    private function totals(): array
    {
        return $this->browser->getCrawler()->filter('.work-packages-stat-card strong')
            ->each(static fn ($total): string => $total->text());
    }

    private function storedProjectRows(Project $project): array
    {
        $connection = $this->entityManager()->getConnection();

        return [
            'packages' => $connection->fetchAllAssociative(
                'SELECT * FROM work_packages WHERE project_id = ? ORDER BY id', [$project->getId()], ['ulid'],
            ),
            'tasks' => $connection->fetchAllAssociative(
                'SELECT t.* FROM package_tasks t JOIN work_packages p ON p.id = t.work_package_id WHERE p.project_id = ? ORDER BY t.id',
                [$project->getId()], ['ulid'],
            ),
        ];
    }

    private function entityManager(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }
}
