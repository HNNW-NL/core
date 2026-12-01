<?php

namespace App\Module\Main\Service;

use App\Entity\Account\Profile;
use App\Entity\Project\Project;
use App\Module\Main\DTO\WorkPackageTaskEnrollmentResult;
use App\Module\Main\DTO\WorkPackageTaskEnrollmentStatus;
use App\Repository\Common\StatusRepository;
use App\Repository\Project\PackageTaskRepository;
use App\Repository\Project\ProjectParticipantRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Ulid;

final readonly class WorkPackageTaskEnrollmentService
{
    private const STATUS_SCOPES = ['PackageTask', 'package_task'];

    private const AVAILABLE_STATUS_NAMES = [
        'open',
        'active',
        'actief',
        'available',
        'beschikbaar',
    ];

    private const ASSIGNED_STATUS_NAMES = [
        'assigned',
        'toegewezen',
        'in progress',
        'in-progress',
        'in_progress',
        'in behandeling',
        'bezig',
    ];

    public function __construct(
        private PackageTaskRepository $packageTaskRepository,
        private ProjectParticipantRepository $projectParticipantRepository,
        private StatusRepository $statusRepository,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function enroll(
        Project $project,
        Ulid|string $taskId,
        Profile $profile,
    ): WorkPackageTaskEnrollmentResult {
        return $this->entityManager->wrapInTransaction(
            function () use ($project, $taskId, $profile): WorkPackageTaskEnrollmentResult {
                if (
                    $project->getDeletedAt() !== null
                    || $profile->getDeletedAt() !== null
                    || !$this->projectParticipantRepository->isActiveParticipant($project, $profile)
                ) {
                    return new WorkPackageTaskEnrollmentResult(
                        WorkPackageTaskEnrollmentStatus::NotParticipant,
                        'Alleen actieve projectdeelnemers kunnen zich inschrijven op taken.',
                    );
                }

                $packageTask = $this->packageTaskRepository->findOneForProject(
                    $taskId,
                    $project,
                    null,
                    true,
                );

                if ($packageTask === null) {
                    return new WorkPackageTaskEnrollmentResult(
                        WorkPackageTaskEnrollmentStatus::TaskNotFound,
                        'De taak is niet gevonden binnen dit project.',
                    );
                }

                if ($this->packageTaskRepository->isAssignedToProfile($packageTask, $profile)) {
                    return new WorkPackageTaskEnrollmentResult(
                        WorkPackageTaskEnrollmentStatus::AlreadyAssignedToCurrentProfile,
                        'Je bent al ingeschreven op deze taak.',
                        $packageTask,
                    );
                }

                if ($packageTask->getAssignedProfile() !== null) {
                    return new WorkPackageTaskEnrollmentResult(
                        WorkPackageTaskEnrollmentStatus::AlreadyAssignedToOtherProfile,
                        'Deze taak is al toegewezen aan een andere deelnemer.',
                        $packageTask,
                    );
                }

                $status = $packageTask->getStatus();

                if (
                    $status === null
                    || !in_array($status->getScope(), self::STATUS_SCOPES, true)
                    || !in_array(
                        strtolower(trim($status->getName())),
                        self::AVAILABLE_STATUS_NAMES,
                        true,
                    )
                ) {
                    return new WorkPackageTaskEnrollmentResult(
                        WorkPackageTaskEnrollmentStatus::TaskUnavailable,
                        'Deze taak is niet beschikbaar voor inschrijving.',
                        $packageTask,
                    );
                }

                $assignedStatus = $this->statusRepository->findFirstByScopeAndNames(
                    $status->getScope(),
                    self::ASSIGNED_STATUS_NAMES,
                );

                if ($assignedStatus === null) {
                    return new WorkPackageTaskEnrollmentResult(
                        WorkPackageTaskEnrollmentStatus::StatusUnavailable,
                        'Inschrijven is momenteel niet mogelijk.',
                        $packageTask,
                    );
                }

                $packageTask->setAssignedProfile($profile);
                $packageTask->setStatus($assignedStatus);

                $this->packageTaskRepository->save($packageTask, false);

                return new WorkPackageTaskEnrollmentResult(
                    WorkPackageTaskEnrollmentStatus::Success,
                    'Je bent succesvol ingeschreven op deze taak.',
                    $packageTask,
                );
            }
        );
    }
}
