<?php

namespace App\Module\Main\Service;

use App\Entity\Account\Account;
use App\Entity\Account\Profile;
use App\Entity\Project\Project;
use App\Entity\Project\ProjectApplication;
use App\Repository\Common\StatusRepository;
use App\Repository\Project\ProjectParticipantRepository;
use App\Module\Main\DTO\ProjectApplicationSubmission;
use App\Module\Main\DTO\ProjectApplyResult;
use App\Module\Main\DTO\ProjectApplyStatus;
use App\Workflow\ProjectApplicationWorkflow as ApplicationWorkflow;
use App\Module\Main\Exception\ProjectApplicationBlocked;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

final readonly class ProjectApplicationService
{
    private const OWNERSHIP_DENIED = '__ownership_denied__';

    public function __construct(
        private EntityManagerInterface $em,
        private StatusRepository $statuses,
        private ProjectParticipantRepository $participants,
    ) {
    }

    public function submit(Project $project, Account $account, Profile $profile, string $motivation): ProjectApplication
    {
        return $this->submitWithResult($project, $account, $profile, $motivation)->application;
    }

    public function findForProfile(Project $project, Profile $profile, bool $refresh = false): ?ProjectApplication
    {
        $application = $this->em->getRepository(ProjectApplication::class)->findOneBy(['project' => $project, 'profile' => $profile]);
        if ($refresh && $application !== null) {
            $this->em->refresh($application);
        }
        return $application;
    }

    public function submitWithResult(Project $project, Account $account, Profile $profile, string $motivation): ProjectApplicationSubmission
    {
        $motivation = trim($motivation);
        if (mb_strlen($motivation) < 20 || mb_strlen($motivation) > 2000) {
            throw new \DomainException('De motivatie moet 20 tot en met 2.000 tekens bevatten.');
        }
        $result = $this->em->wrapInTransaction(function () use ($project, $account, $profile, $motivation): ProjectApplicationSubmission|ProjectApplyResult|AccessDeniedHttpException {
            $this->em->lock($project, LockMode::PESSIMISTIC_WRITE);
            $this->em->refresh($project);
            $this->em->refresh($account);
            $this->em->refresh($profile);
            if ($profile->getAccount()?->getId() != $account->getId()) {
                return new AccessDeniedHttpException('Gebruik je eigen actieve profiel.');
            }
            if ($project->getDeletedAt() !== null || $project->getPublishedAt() === null
                || strcasecmp((string) $project->getStatus()?->getScope(), 'project') !== 0
                || !in_array(mb_strtolower((string) $project->getStatus()?->getName()), ['published', 'active', 'open', 'actief'], true)
                || ($project->getEndDate() !== null && $project->getEndDate() < new \DateTimeImmutable())) {
                return 'Dit project staat niet open voor aanmeldingen.';
            }
            if ($this->em->getRepository(ProjectParticipant::class)->findOneBy(['project' => $project, 'profile' => $profile]) !== null) {
                return 'Er bestaat al een deelname voor dit project.';
            }
            $existing = $this->em->getRepository(ProjectApplication::class)->findOneBy(['project' => $project, 'profile' => $profile]);
            if ($existing !== null) {
                if ($existing->getDeletedAt() !== null) {
                    return 'Je eerdere aanvraag is ingetrokken. Deze wordt niet opnieuw ingediend.';
                }
                if (!$this->pending($existing)) {
                    return 'Je eerdere aanvraag is al behandeld ('.$this->label($existing).').';
                }
                return $blocked;
            }
            $status = $this->statuses->findFirstByScopeAndNames(ApplicationWorkflow::APPLICATION_SCOPE, ApplicationWorkflow::PENDING_NAMES);
            if ($status === null) {
                return new ProjectApplyResult(ProjectApplyStatus::StatusNotFound, 'De aanvraagstatus is nog niet geconfigureerd.');
            }
            $application = $this->findForProfile($project, $profile, true);
            if ($application !== null) {
                $application->restore();
                $application->clearReviewDate();
                $application->setReviewerProfile(null)->setReview(null);
            } else {
                $application = (new ProjectApplication())->setProject($project)->setProfile($profile);
                $this->em->persist($application);
            }
            $application->setStatus($status)->setMotivation($motivation);
            return new ProjectApplicationSubmission($application, true);
        });
        if ($result instanceof AccessDeniedHttpException) {
            throw $result;
        }
        if ($result instanceof ProjectApplyResult) {
            throw new ProjectApplicationBlocked($result);
        }
        return $result;
    }

    public function withdraw(ProjectApplication $application, Profile $profile): void
    {
        $this->em->wrapInTransaction(function () use ($application, $profile): void {
            $this->em->lock($application->getProject(), LockMode::PESSIMISTIC_WRITE);
            $this->em->lock($application, LockMode::PESSIMISTIC_WRITE);
            $this->em->refresh($application);
            if ($application->getProfile()?->getId() != $profile->getId()) {
                throw new AccessDeniedHttpException();
            }
            if ($application->getDeletedAt() !== null) {
                return;
            }
            if (!$this->pending($application) || $application->getParticipant() !== null) {
                throw new \DomainException('Alleen een ingediende aanvraag kan worden ingetrokken.');
            }
            $application->softDelete();
        });
    }

    public function pending(ProjectApplication $application): bool
    {
        return ApplicationWorkflow::matches($application->getStatus(), ApplicationWorkflow::PENDING_NAMES);
    }

    public function label(ProjectApplication $application): string
    {
        if ($application->getDeletedAt() !== null) {
            return 'Ingetrokken';
        }
        if ($this->pending($application)) {
            return 'Ingediend';
        }
        return match (true) {
            ApplicationWorkflow::matches($application->getStatus(), ApplicationWorkflow::ACCEPTED_NAMES) => 'Geaccepteerd',
            ApplicationWorkflow::matches($application->getStatus(), ApplicationWorkflow::REJECTED_NAMES) => 'Afgewezen',
            default => 'Onbekend',
        };
    }

    private function findForProfile(Project $project, Profile $profile): ?ProjectApplication
    {
        return $this->em->createQuery(
            'SELECT a FROM '.ProjectApplication::class.' a WHERE a.project = :project AND a.profile = :profile'
        )
            ->setParameter('project', $project)
            ->setParameter('profile', $profile)
            ->setMaxResults(1)
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->setHint(Query::HINT_REFRESH, true)
            ->getOneOrNullResult();
    }
}