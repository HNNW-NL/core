<?php

namespace App\Tests\Module\Org;

use App\Entity\Common\Status;
use App\Entity\Project\PackageTask;
use App\Entity\Project\Project;
use App\Entity\Project\WorkPackage;
use App\Form\Org\PackageTaskType;
use App\Module\Org\DTO\PackageTaskFormDTO;
use App\Module\Org\Service\WorkPackageCrudService;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\Forms;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Validator\Validation;

final class WorkPackageTaskManagementTest extends TestCase
{
    public function testCreateFormRejectsEmptyRequiredFields(): void
    {
        $form = $this->createFormFactory()->create(PackageTaskType::class, new PackageTaskFormDTO());
        $form->submit([
            'workPackageId' => '',
            'taskTitle' => '',
            'taskSlug' => '',
            'taskDescription' => '',
            'taskDueDate' => '',
            'taskPriority' => '',
        ]);

        self::assertFalse($form->isValid());
    }

    public function testCreateFormRejectsUnsupportedPriority(): void
    {
        $form = $this->createFormFactory()->create(PackageTaskType::class, new PackageTaskFormDTO());
        $form->submit([
            'workPackageId' => '01J00000000000000000000000',
            'taskTitle' => 'Review proposal',
            'taskSlug' => 'review-proposal',
            'taskDescription' => '',
            'taskDueDate' => '',
            'taskPriority' => 'urgent',
        ]);

        self::assertFalse($form->isValid());
    }

    public function testTaskCreationIsDeniedWithoutProjectEditPermission(): void
    {
        $project = new Project();
        $package = (new WorkPackage())->setProject($project);
        $authorizationChecker = $this->createMock(AuthorizationCheckerInterface::class);
        $authorizationChecker->expects(self::once())
            ->method('isGranted')
            ->willReturn(false);
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::never())->method('persist');

        $service = new WorkPackageCrudService($entityManager, $authorizationChecker);

        $this->expectException(AccessDeniedException::class);
        $service->createTask($project, $package, new PackageTaskFormDTO((string) $package->getId()));
    }

    public function testTaskCreationRejectsEmptyTitleAndInvalidSlug(): void
    {
        $project = new Project();
        $package = (new WorkPackage())->setProject($project);
        $authorizationChecker = $this->createMock(AuthorizationCheckerInterface::class);
        $authorizationChecker->expects(self::exactly(6))->method('isGranted')->willReturn(true);
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::never())->method('getRepository');

        $service = new WorkPackageCrudService($entityManager, $authorizationChecker);

        try {
            $service->createTask($project, $package, new PackageTaskFormDTO((string) $package->getId()));
            self::fail('An empty title must be rejected.');
        } catch (\InvalidArgumentException $exception) {
            self::assertSame('Ongeldige taakgegevens.', $exception->getMessage());
        }

        $dto = new PackageTaskFormDTO((string) $package->getId());
        $dto->taskTitle = 'Review proposal';
        $dto->taskSlug = 'Invalid Slug';
        $dto->taskPriority = 'medium';

        try {
            $service->createTask($project, $package, $dto);
            self::fail('A malformed slug must be rejected.');
        } catch (\InvalidArgumentException $exception) {
            self::assertSame('Ongeldige taakgegevens.', $exception->getMessage());
        }
    }

    public function testValidTaskCanBeCreatedForItsProjectPackage(): void
    {
        $project = new Project();
        $package = (new WorkPackage())->setProject($project);
        $status = (new Status())->setName('Open')->setScope('PackageTask');
        $statusRepository = $this->createMock(EntityRepository::class);
        $statusRepository->expects(self::once())
            ->method('findOneBy')
            ->with(['scope' => 'PackageTask', 'name' => 'Open'])
            ->willReturn($status);
        $taskRepository = $this->createMock(EntityRepository::class);
        $taskRepository->expects(self::once())
            ->method('findOneBy')
            ->with(['workPackage' => $package, 'slug' => 'review-proposal'])
            ->willReturn(null);
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::exactly(2))
            ->method('getRepository')
            ->willReturnMap([
                [Status::class, $statusRepository],
                [PackageTask::class, $taskRepository],
            ]);
        $entityManager->expects(self::once())
            ->method('persist')
            ->with(self::isInstanceOf(PackageTask::class));
        $entityManager->expects(self::once())->method('flush');
        $authorizationChecker = $this->createMock(AuthorizationCheckerInterface::class);
        $authorizationChecker->expects(self::exactly(3))->method('isGranted')->willReturn(true);

        $dto = new PackageTaskFormDTO((string) $package->getId());
        $dto->taskTitle = ' Review proposal ';
        $dto->taskSlug = 'review-proposal';
        $dto->taskDescription = 'Review the draft.';
        $dto->taskPriority = 'medium';

        $task = (new WorkPackageCrudService($entityManager, $authorizationChecker))
            ->createTask($project, $package, $dto);

        self::assertSame('Review proposal', $task->getTitle());
        self::assertSame('review-proposal', $task->getSlug());
        self::assertSame('Review the draft.', $task->getDescription());
        self::assertSame('medium', $task->getPriority());
        self::assertSame($package, $task->getWorkPackage());
        self::assertSame($status, $task->getStatus());
    }

    private function createFormFactory(): \Symfony\Component\Form\FormFactoryInterface
    {
        return Forms::createFormFactoryBuilder()
            ->addExtension(new ValidatorExtension(Validation::createValidator()))
            ->getFormFactory();
    }
}