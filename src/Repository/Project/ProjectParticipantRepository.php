<?php

namespace App\Repository\Project;

use App\Entity\Account\Profile;
use App\Entity\Project\Project;
use App\Entity\Project\ProjectParticipant;
use App\Entity\Project\ProjectApplication;
use Doctrine\DBAL\LockMode;
use Symfony\Component\Uid\Ulid;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ProjectParticipant>
 */
class ProjectParticipantRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ProjectParticipant::class);
    }

    public function findActiveParticipant(
        Project $project,
        Profile $profile
    ): ?ProjectParticipant
    {
        return $this->createQueryBuilder('participant')
            ->andWhere('participant.project = :project')
            ->andWhere('participant.profile = :profile')
            ->innerJoin('participant.status', 'participantStatus')
            ->andWhere('participant.joinedAt <= :now')
            ->andWhere('LOWER(participantStatus.name) IN (:activeStatuses)')
            ->setParameter('now', new \DateTimeImmutable())
            ->setParameter('activeStatuses', ['active', 'actief'])
            ->andWhere('participant.leftAt IS NULL')
            ->setParameter('project', $project->getId(), 'ulid')
            ->setParameter('profile', $profile->getId(), 'ulid')
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function findActiveParticipantsByProjectAndProfile(Project $project, Profile $profile): array
    {
        return $this->createQueryBuilder('pp')
            ->andWhere('pp.project = :project')
            ->andWhere('pp.profile = :profile')
            ->andWhere('pp.leftAt IS NULL')
            ->andWhere('pp.joinedAt IS NOT NULL')
            ->setParameter('project', $project->getId(), 'ulid')
            ->setParameter('profile', $profile->getId(), 'ulid')
            ->orderBy('pp.joinedAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function findLatestActiveParticipantByProjectAndProfile(Project $project, Profile $profile): ?ProjectParticipant
    {
        return $this->createQueryBuilder('pp')
            ->andWhere('pp.project = :project')
            ->andWhere('pp.profile = :profile')
            ->andWhere('pp.leftAt IS NULL')
            ->andWhere('pp.joinedAt IS NOT NULL')
            ->setParameter('project', $project->getId(), 'ulid')
            ->setParameter('profile', $profile->getId(), 'ulid')
            ->orderBy('pp.joinedAt', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function isActiveParticipant(Project $project, Profile $profile): bool
    {
        return $this->findActiveParticipantsByProjectAndProfile($project, $profile) !== [];
    }

    /**
     * OR06-A: alle (niet verwijderde) aanvragen van een project, nieuwste eerst.
     *
     * @return list<ProjectApplication>
     */
    public function findApplicationsForProject(Project $project): array
    {
        return $this->getEntityManager()->createQueryBuilder()
            ->select('application', 'profile', 'status')
            ->from(ProjectApplication::class, 'application')
            ->innerJoin('application.profile', 'profile')
            ->innerJoin('application.status', 'status')
            ->andWhere('application.project = :project')
            ->andWhere('application.deletedAt IS NULL')
            ->setParameter('project', $project->getId(), 'ulid')
            ->orderBy('application.lastModified', 'DESC')
            ->addOrderBy('application.id', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * OR06-A: één aanvraag binnen een specifiek project, zodat een organisatie
     * nooit een aanvraag van een ander project kan behandelen.
     */
    public function findApplicationForProject(string $applicationId, Project $project, bool $lockForUpdate = false): ?ProjectApplication
    {
        if (!Ulid::isValid($applicationId)) {
            return null;
        }

        $query = $this->getEntityManager()->createQueryBuilder()
            ->select('application')
            ->from(ProjectApplication::class, 'application')
            ->andWhere('application.id = :id')
            ->andWhere('application.project = :project')
            ->andWhere('application.deletedAt IS NULL')
            ->setParameter('id', Ulid::fromString($applicationId), 'ulid')
            ->setParameter('project', $project->getId(), 'ulid')
            ->getQuery();

        // OR06-B: binnen een transactie blokkeert dit een gelijktijdige tweede behandeling van dezelfde aanvraag.
        if ($lockForUpdate) {
            $query->setLockMode(LockMode::PESSIMISTIC_WRITE);
        }

        return $query->getOneOrNullResult();
    }
}
