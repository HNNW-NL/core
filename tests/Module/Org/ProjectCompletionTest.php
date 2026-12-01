<?php

namespace App\Tests\Module\Org;

use App\Entity\Common\Status;
use App\Entity\Project\Project;
use App\Entity\Project\ProjectApplication;
use App\Kernel;
use App\Module\Org\Service\ProjectLifecycle;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class ProjectCompletionTest extends KernelTestCase
{
    protected static function getKernelClass(): string
    {
        return Kernel::class;
    }

    #[TestWith(['withdrawn', 'ProjectApplication', true])]
    #[TestWith(['accepted', 'ProjectApplication', true])]
    #[TestWith(['rejected', 'ProjectApplication', true])]
    #[TestWith(['send', 'ProjectApplication', false])]
    #[TestWith(['withdrawn', 'ProjectParticipant', false])]
    public function testCompletionChecksApplicationStatus(string $name, string $scope, bool $canComplete): void
    {
        self::bootKernel();
        $container = self::getContainer();
        $entityManager = $container->get(EntityManagerInterface::class);
        $fixture = $entityManager->getRepository(Project::class)->findOneBy(['slug' => 'Test-Project']);
        self::assertInstanceOf(Project::class, $fixture);
        $lead = $fixture->getOwnerAccount();
        self::assertNotNull($lead->getProfile());

        $statuses = $entityManager->getRepository(Status::class);
        $closed = $statuses->findOneBy(['scope' => 'project', 'name' => 'applications_closed'])
            ?? (new Status())->setScope('project')->setName('applications_closed')->setColourHex('#10B981');
        $completed = $statuses->findOneBy(['scope' => 'project', 'name' => 'completed'])
            ?? (new Status())->setScope('project')->setName('completed')->setColourHex('#10B981');
        $status = $statuses->findOneBy(['scope' => $scope, 'name' => $name])
            ?? (new Status())->setScope($scope)->setName($name)->setColourHex('#10B981');

        $project = (new Project())
            ->setOwnerAccount($lead)
            ->setOwnerOrganisation($fixture->getOwnerOrganisation())
            ->setStatus($closed)
            ->setTitle('Project completion regression')
            ->setSlug('project-completion-regression')
            ->setSummary('Project completion regression')
            ->setDescription('Project completion regression')
            ->setStartDate(new \DateTimeImmutable())
            ->setCapacity(10)
            ->setVisibility('public');
        $application = (new ProjectApplication())->setProfile($lead->getProfile())->setProject($project)->setStatus($status);
        foreach ([$closed, $completed, $status, $project, $application] as $entity) {
            $entityManager->persist($entity);
        }
        $entityManager->flush();

        $lifecycle = $container->get(ProjectLifecycle::class);
        if (!$canComplete) {
            $this->expectException(\InvalidArgumentException::class);
            $this->expectExceptionMessage('Review all submitted applications before completing the project.');
        }

        $lifecycle->transition($project, 'completed');
        self::assertSame($completed, $project->getStatus());
    }
}
