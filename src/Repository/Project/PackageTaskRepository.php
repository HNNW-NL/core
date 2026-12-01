<?php

namespace App\Repository\Project;

use App\Entity\Account\Profile;
use App\Entity\Project\PackageTask;
use App\Entity\Project\Project;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\Query;
use Symfony\Component\Uid\Ulid;

/**
 * @extends ServiceEntityRepository<PackageTask>
 */
class PackageTaskRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, PackageTask::class);
    }

    public function findOneAvailableForProject(Ulid|string $taskId, Project $project): ?PackageTask
    {
        return $this->createQueryBuilder('packageTask')
            ->innerJoin('packageTask.workPackage', 'workPackage')
            ->andWhere('packageTask.id = :taskId')
            ->andWhere('workPackage.project = :project')
            ->andWhere('packageTask.deletedAt IS NULL')
            ->andWhere('packageTask.assignedProfile IS NULL')
            ->setParameter('taskId', $taskId)
            ->setParameter('project', $project)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function findOneForProject(
        Ulid|string $taskId,
        Project $project,
        Ulid|string|null $workPackageId = null,
        bool $lockForUpdate = false,
    ): ?PackageTask {
        try {
            $taskId = $taskId instanceof Ulid
                ? $taskId
                : Ulid::fromString($taskId);

            if (is_string($workPackageId)) {
                $workPackageId = Ulid::fromString($workPackageId);
            }
        } catch (\InvalidArgumentException) {
            return null;
        }

        $qb = $this->createQueryBuilder('packageTask')
            ->innerJoin('packageTask.workPackage', 'workPackage')
            ->andWhere('packageTask.id = :taskId')
            ->andWhere('workPackage.project = :project')
            ->andWhere('workPackage.deletedAt IS NULL')
            ->andWhere('packageTask.deletedAt IS NULL')
            ->setParameter('taskId', $taskId, 'ulid')
            ->setParameter('project', $project);

        if ($workPackageId !== null) {
            $qb->andWhere('workPackage.id = :workPackageId')
                ->setParameter('workPackageId', $workPackageId, 'ulid');
        }

        $query = $qb->getQuery();

        if ($lockForUpdate) {
            $query->setLockMode(LockMode::PESSIMISTIC_WRITE);
            $query->setHint(Query::HINT_REFRESH, true);
        }

        return $query->getOneOrNullResult();
    }

    /**
     * @return list<PackageTask>
     */
    public function findVisibleForProjectSlug(string $projectSlug): array
    {
        return $this->createQueryBuilder('packageTask')
            ->innerJoin('packageTask.workPackage', 'workPackage')
            ->innerJoin('workPackage.project', 'project')
            ->addSelect('workPackage')
            ->addSelect('project')
            ->andWhere('project.slug = :projectSlug')
            ->andWhere('project.deletedAt IS NULL')
            ->andWhere('workPackage.deletedAt IS NULL')
            ->andWhere('packageTask.deletedAt IS NULL')
            ->setParameter('projectSlug', $projectSlug)
            ->orderBy('workPackage.id', 'ASC')
            ->addOrderBy('packageTask.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function save(PackageTask $packageTask, bool $flush = true): void
    {
        $entityManager = $this->getEntityManager();
        $entityManager->persist($packageTask);

        if ($flush) {
            $entityManager->flush();
        }
    }

    public function isAssignedToProfile(PackageTask $packageTask, Profile $profile): bool
    {
        return $packageTask->getAssignedProfile()?->getId()->equals($profile->getId()) ?? false;
    }

    public function findByProject(Project $project): array
    {
        return $this->createQueryBuilder('pt')
            ->join('pt.workPackage', 'wp')
            ->andWhere('wp.project = :project')
            ->setParameter('project', $project)
            ->getQuery()
            ->getResult();
    }
}
