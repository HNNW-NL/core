<?php

namespace App\Tests\Module\Main\Service;

use App\Entity\Account\Profile;
use App\Entity\Common\Status;
use App\Entity\Project\PackageTask;
use App\Entity\Project\Project;
use App\Module\Main\DTO\WorkPackageTaskEnrollmentStatus;
use App\Module\Main\Service\WorkPackageTaskEnrollmentService;
use App\Repository\Common\StatusRepository;
use App\Repository\Project\PackageTaskRepository;
use App\Repository\Project\ProjectParticipantRepository;
use PHPUnit\Framework\TestCase;
use Doctrine\ORM\EntityManagerInterface;

final class WorkPackageTaskEnrollmentServiceTest extends TestCase
{
    public function testRejectsProfileThatIsNotAnActiveParticipant(): void
    {
        $project = new Project();
        $profile = new Profile();
        $participantRepository = $this->createMock(ProjectParticipantRepository::class);
        $participantRepository->expects(self::once())
            ->method('isActiveParticipant')
            ->with($project, $profile)
            ->willReturn(false);
        $taskRepository = $this->createMock(PackageTaskRepository::class);
        $taskRepository->expects(self::never())->method('findOneForProject');
        $taskRepository->expects(self::never())->method('save');

        $result = $this->createService($taskRepository, $participantRepository)->enroll(
            $project,
            (new PackageTask())->getId(),
            $profile,
        );

        self::assertSame(WorkPackageTaskEnrollmentStatus::NotParticipant, $result->status);
        self::assertFalse($result->isSuccessful());
    }

    public function testReturnsTaskNotFoundWhenTaskDoesNotBelongToProject(): void
    {
        $project = new Project();
        $profile = new Profile();
        $taskId = (new PackageTask())->getId();
        $participantRepository = $this->activeParticipantRepository($project, $profile);
        $taskRepository = $this->createMock(PackageTaskRepository::class);
        $taskRepository->expects(self::once())
            ->method('findOneForProject')
            ->with($taskId, $project, null, true)
            ->willReturn(null);
        $taskRepository->expects(self::never())->method('save');

        $result = $this->createService($taskRepository, $participantRepository)->enroll(
            $project,
            $taskId,
            $profile,
        );

        self::assertSame(WorkPackageTaskEnrollmentStatus::TaskNotFound, $result->status);
        self::assertFalse($result->isSuccessful());
    }

    public function testReportsTaskAlreadyAssignedToCurrentProfile(): void
    {
        $project = new Project();
        $profile = new Profile();
        $task = (new PackageTask())->setStatus(
            (new Status())->setName('open')->setScope('package_task')
        );
        $participantRepository = $this->activeParticipantRepository($project, $profile);
        $taskRepository = $this->createMock(PackageTaskRepository::class);
        $taskRepository->method('findOneForProject')->willReturn($task);
        $taskRepository->expects(self::once())
            ->method('isAssignedToProfile')
            ->with($task, $profile)
            ->willReturn(true);
        $taskRepository->expects(self::never())->method('save');

        $result = $this->createService($taskRepository, $participantRepository)->enroll(
            $project,
            $task->getId(),
            $profile,
        );

        self::assertSame(WorkPackageTaskEnrollmentStatus::AlreadyAssignedToCurrentProfile, $result->status);
        self::assertTrue($result->isSuccessful());
        self::assertSame($task, $result->packageTask);
    }

    public function testReportsTaskAlreadyAssignedToAnotherProfile(): void
    {
        $project = new Project();
        $profile = new Profile();
        $task = (new PackageTask())->setAssignedProfile(new Profile());
        $participantRepository = $this->activeParticipantRepository($project, $profile);
        $taskRepository = $this->createMock(PackageTaskRepository::class);
        $taskRepository->method('findOneForProject')->willReturn($task);
        $taskRepository->expects(self::once())
            ->method('isAssignedToProfile')
            ->with($task, $profile)
            ->willReturn(false);
        $taskRepository->expects(self::never())->method('save');

        $result = $this->createService($taskRepository, $participantRepository)->enroll(
            $project,
            $task->getId(),
            $profile,
        );

        self::assertSame(WorkPackageTaskEnrollmentStatus::AlreadyAssignedToOtherProfile, $result->status);
        self::assertFalse($result->isSuccessful());
        self::assertSame($task, $result->packageTask);
    }

    public function testAssignsTaskToActiveParticipantAndSavesIt(): void
    {
        $project = new Project();
        $profile = new Profile();
        $task = (new PackageTask())->setStatus(
            (new Status())->setName('open')->setScope('package_task')
        );
        $assignedStatus = (new Status())->setName('assigned')->setScope('package_task');
        $participantRepository = $this->activeParticipantRepository($project, $profile);
        $taskRepository = $this->createMock(PackageTaskRepository::class);
        $taskRepository->method('findOneForProject')->willReturn($task);
        $taskRepository->method('isAssignedToProfile')->willReturn(false);
        $taskRepository->expects(self::once())->method('save')->with($task, false);
        $statusRepository = $this->createMock(StatusRepository::class);
        $statusRepository->expects(self::once())
            ->method('findFirstByScopeAndNames')
            ->with('package_task', ['assigned', 'toegewezen', 'in progress', 'in-progress', 'in_progress', 'in behandeling', 'bezig'])
            ->willReturn($assignedStatus);

        $result = $this->createService($taskRepository, $participantRepository, $statusRepository)->enroll(
            $project,
            $task->getId(),
            $profile,
        );

        self::assertSame(WorkPackageTaskEnrollmentStatus::Success, $result->status);
        self::assertTrue($result->isSuccessful());
        self::assertSame($task, $result->packageTask);
        self::assertSame($profile, $task->getAssignedProfile());
        self::assertSame($assignedStatus, $task->getStatus());
    }

    public function testRejectsEnrollmentWhenNoAssignedStatusIsConfigured(): void
    {
        $project = new Project();
        $profile = new Profile();
        $task = (new PackageTask())->setStatus(
            (new Status())->setName('open')->setScope('package_task')
        );
        $participantRepository = $this->activeParticipantRepository($project, $profile);
        $taskRepository = $this->createMock(PackageTaskRepository::class);
        $taskRepository->method('findOneForProject')->willReturn($task);
        $taskRepository->method('isAssignedToProfile')->willReturn(false);
        $taskRepository->expects(self::never())->method('save');
        $statusRepository = $this->createStub(StatusRepository::class);
        $statusRepository->method('findFirstByScopeAndNames')->willReturn(null);

        $result = $this->createService($taskRepository, $participantRepository, $statusRepository)->enroll(
            $project,
            $task->getId(),
            $profile,
        );

        self::assertSame(WorkPackageTaskEnrollmentStatus::StatusUnavailable, $result->status);
        self::assertNull($task->getAssignedProfile());
        self::assertSame('open', $task->getStatus()?->getName());
    }

    private function createService(
        PackageTaskRepository $taskRepository,
        ProjectParticipantRepository $participantRepository,
        ?StatusRepository $statusRepository = null,
    ): WorkPackageTaskEnrollmentService {
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('wrapInTransaction')
            ->willReturnCallback(
                static fn (callable $callback) => $callback($entityManager)
            );

        return new WorkPackageTaskEnrollmentService(
            $taskRepository,
            $participantRepository,
            $statusRepository ?? $this->createStub(StatusRepository::class),
            $entityManager,
        );
    }

    private function activeParticipantRepository(Project $project, Profile $profile): ProjectParticipantRepository
    {
        $repository = $this->createMock(ProjectParticipantRepository::class);
        $repository->expects(self::once())
            ->method('isActiveParticipant')
            ->with($project, $profile)
            ->willReturn(true);

        return $repository;
    }
}
