<?php

namespace App\Repository\Project;

use App\Entity\Account\Account;
use App\Entity\Account\Profile;
use App\Entity\Project\ProjectApplication;
use App\Entity\Project\ProjectParticipant;
use App\Security\ProjectPermission;
use App\Entity\Project\Project;
use App\Service\Project\ProjectPublicationPolicy;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Ulid;

/**
 * @extends ServiceEntityRepository<Project>
 */
class ProjectRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Project::class);
    }

    public function findOneVisibleBySlug(string $slug): ?Project
    {
        return $this->createQueryBuilder('project')
            ->andWhere('project.slug = :slug')
            ->andWhere('project.deletedAt IS NULL')
            ->setParameter('slug', $slug)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function findOnePublicBySlug(string $slug): ?Project
    {
        return $this->createPublicVisibilityQueryBuilder()
            ->andWhere('project.slug = :slug')
            ->setParameter('slug', $slug)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function findOneUnpublishedBySlug(string $slug): ?Project
    {
        return $this->createQueryBuilder('project')
            ->andWhere('project.slug = :slug')
            ->andWhere('project.deletedAt IS NULL')
            ->innerJoin('project.status', 'status')
            ->andWhere(
                '(project.publishedAt IS NULL OR LOWER(TRIM(status.name)) = :draftStatus)'
            )
            ->andWhere('LOWER(TRIM(status.name)) <> :archivedStatus')
            ->setParameter('draftStatus', 'draft')
            ->setParameter('archivedStatus', 'archived')
            ->setParameter('slug', $slug)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function findOneActiveById(Ulid $id): ?Project
    {
        return $this->createQueryBuilder('project')
            ->andWhere('project.id = :id')
            ->andWhere('project.deletedAt IS NULL')
            ->setParameter('id', $id, 'ulid')
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function countByProfileOnQuery(string $query, Profile $profile): int
    {
        return (int) $this->createProfileQueryBuilder($query, $profile)
            ->select('COUNT(DISTINCT project.id)')
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function findPaginatedByProfileOnQuery(string $query, Profile $profile, int $maxResultsPerPage, int $page): array
    {
        return $this->createProfileQueryBuilder($query, $profile)
            ->orderBy('project.title', 'ASC')
            ->setMaxResults($maxResultsPerPage)
            ->setFirstResult(($page - 1) * $maxResultsPerPage)
            ->getQuery()
            ->getResult();
    }

    private function createProfileQueryBuilder(string $query, Profile $profile): QueryBuilder
    {
        $qb = $this->createQueryBuilder('project')
            ->distinct()
            ->innerJoin('project.participants', 'participant')
            ->andWhere('participant.profile = :profile')
            ->andWhere('project.deletedAt IS NULL')
            ->setParameter('profile', $profile->getId(), 'ulid');

        $query = trim($query);

        if ($query !== '') {
            $qb
                ->andWhere('LOWER(project.title) LIKE :query')
                ->setParameter('query', '%' . mb_strtolower($query) . '%');
        }

        return $qb;
    }

    public function organisationOverviewQuery(string $title, array $organisations, ?Account $account): QueryBuilder
    {
        $query = $this->createQueryBuilder('project')
            ->leftJoin('project.status', 'status')
            ->andWhere('project.deletedAt IS NULL');

        if ($account === null) {
            return $query->andWhere('1 = 0');
        }

        $query->innerJoin('project.ownerOrganisation', 'organisation')
            ->andWhere('organisation.deletedAt IS NULL');

        if ($title !== '') {
            $query->andWhere("LOWER(project.title) LIKE :title ESCAPE '!'")
                ->setParameter('title', '%' . strtr(mb_strtolower(trim($title)), ['!' => '!!', '%' => '!%', '_' => '!_']) . '%');
        }

        $access = $query->expr()->orX();
        if ($account->getAdmin()?->isSuperAdmin() || $organisations !== []) {
            $owner = $query->expr()->andX('project.ownerAccount = :account');
            $query->setParameter('account', $account->getId(), 'ulid');
            if (!$account->getAdmin()?->isSuperAdmin()) {
                $owner->add('organisation.id IN (:organisationIds)');
                $query->setParameter('organisationIds', array_map(
                    static fn ($organisation): string => $organisation->getId()->toRfc4122(),
                    array_values($organisations),
                ));
            }
            $access->add($owner);
        }

        if ($account->getProfile() === null) {
            return $query->andWhere($access->count() === 0 ? '1 = 0' : $access);
        }

        // Active project roles grant access only to the project they belong to.
        $editableParticipation = $this->getEntityManager()->createQueryBuilder()
            ->select('participant.id')
            ->from(ProjectParticipant::class, 'participant')
            ->innerJoin('participant.role', 'projectRole')
            ->where('participant.project = project.id AND participant.profile = :profile')
            ->andWhere('projectRole.project = project.id')
            // The EDIT bit is set in the upper half of each mask period, including signed masks.
            ->andWhere('(MOD(projectRole.permissionsMask, :editPeriod) >= :editPermission
                OR MOD(projectRole.permissionsMask, :editPeriod) BETWEEN :negativeEditRemainder AND -1)');
        ProjectParticipantRepository::restrictToActive($editableParticipation, 'participant');

        $access->add('EXISTS (' . $editableParticipation->getDQL() . ')');

        return $query
            ->andWhere($access)
            ->setParameter('profile', $account->getProfile()->getId(), 'ulid')
            ->setParameter('editPeriod', ProjectPermission::EDIT->value * 2)
            ->setParameter('editPermission', ProjectPermission::EDIT->value)
            ->setParameter('negativeEditRemainder', -ProjectPermission::EDIT->value);
    }

    public function findOrganisationOverviewPage(QueryBuilder $query, int $offset, int $limit): array
    {
        $participantCount = $this->getEntityManager()->createQueryBuilder()
            ->select('COUNT(DISTINCT activeParticipantProfile.id)')
            ->from(ProjectParticipant::class, 'activeParticipant')
            ->where('activeParticipant.project = project.id');
        ProjectParticipantRepository::restrictToActive($participantCount, 'activeParticipant');

        $applicationCount = $this->getEntityManager()->createQueryBuilder()
            ->select('COUNT(application.id)')
            ->from(ProjectApplication::class, 'application')
            ->innerJoin('application.status', 'applicationStatus')
            ->where('application.project = project.id AND application.deletedAt IS NULL')
            ->andWhere('LOWER(applicationStatus.name) IN (:submittedStatuses)');

        return $query
            ->addSelect('status', 'lead', 'leadProfile')
            ->leftJoin('project.ownerAccount', 'lead')
            ->leftJoin('lead.profile', 'leadProfile')
            ->addSelect('(' . $participantCount->getDQL() . ') AS participantCount')
            ->addSelect('(' . $applicationCount->getDQL() . ') AS applicationCount')
            ->setParameter('submittedStatuses', ['send', 'submitted'])
            ->orderBy('project.title', 'ASC')
            ->addOrderBy('project.id', 'ASC')
            ->setFirstResult($offset)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }


    /**
     * @return list<array{
     *     slug: string,
     *     title: string,
     *     summary: string,
     *     organisationName: string,
     *     location: string|null,
     *     projectStatus: string,
     *     remotePossible: bool,
     *     canApply: bool|int|string,
     *     skills: list<string>
     * }>
     */
    public function findPublicProjects(?int $limit = null): array
    {
        $queryBuilder = $this->createPublicProjectsQueryBuilder('', true);
        $queryBuilder
            ->orderBy('canApply', 'DESC')
            ->addOrderBy('project.publishedAt', 'DESC')
            ->addOrderBy('project.id', 'ASC');

        if ($limit !== null) {
            $queryBuilder->setMaxResults($limit);
        }

        return $this->includePublicProjectSkills($queryBuilder->getQuery()->getScalarResult());
    }

    /**
     * @return list<array{
     *     slug: string,
     *     title: string,
     *     summary: string,
     *     organisationName: string,
     *     location: string|null,
     *     projectStatus: string,
     *     remotePossible: bool,
     *     canApply: bool|int|string,
     *     skills: list<string>
     * }>
     */
    public function findPaginatedPublicProjects(
        string $search,
        bool $onlyAcceptingApplications,
        int $page,
        int $perPage,
        ?bool $remotePossible = null,
    ): array {
        $projects = $this->createPublicProjectsQueryBuilder(
            $search,
            $onlyAcceptingApplications,
            true,
            $remotePossible,
        )
            ->orderBy('canApply', 'DESC')
            ->addOrderBy('project.publishedAt', 'DESC')
            ->addOrderBy('project.id', 'ASC')
            ->setFirstResult((max(1, $page) - 1) * $perPage)
            ->setMaxResults($perPage)
            ->getQuery()
            ->getScalarResult();

        return $this->includePublicProjectSkills($projects);
    }

    public function countPublicProjects(
        string $search,
        bool $onlyAcceptingApplications,
        ?bool $remotePossible = null,
    ): int {
        return (int) $this->createPublicProjectsQueryBuilder(
            $search,
            $onlyAcceptingApplications,
            false,
            $remotePossible,
        )
            ->select('COUNT(DISTINCT project.id)')
            ->getQuery()
            ->getSingleScalarResult();
    }

    private function createPublicVisibilityQueryBuilder(): QueryBuilder
    {
        return $this->createQueryBuilder('project')
            ->innerJoin('project.status', 'status')
            ->innerJoin('project.ownerOrganisation', 'ownerOrganisation')
            ->andWhere('LOWER(TRIM(status.name)) NOT IN (:nonPublicStatuses)')
            ->andWhere("TRIM(status.name) <> ''")
            ->andWhere('project.publishedAt IS NOT NULL')
            ->andWhere('project.deletedAt IS NULL')
            ->andWhere('ownerOrganisation.deletedAt IS NULL')
            ->andWhere('project.visibility = :visibility')
            ->setParameter(
                'nonPublicStatuses',
                ProjectPublicationPolicy::NON_PUBLIC_STATUSES,
            )
            ->setParameter('visibility', 'public');
    }

    private function createPublicProjectsQueryBuilder(
        string $search = '',
        bool $onlyAcceptingApplications = false,
        bool $includeAvailability = true,
        ?bool $remotePossible = null,
    ): QueryBuilder {
        $activeParticipantCount = static fn (string $participantAlias): string =>
            '(SELECT COUNT(' . $participantAlias . '.id)
                FROM App\Entity\Project\ProjectParticipant ' . $participantAlias . '
                WHERE ' . $participantAlias . '.project = project
                    AND ' . $participantAlias . '.joinedAt IS NOT NULL
                    AND ' . $participantAlias . '.leftAt IS NULL
            )';

        $queryBuilder = $this->createPublicVisibilityQueryBuilder()
            ->select(
                'project.slug AS slug',
                'project.title AS title',
                'project.summary AS summary',
                'ownerOrganisation.name AS organisationName',
                'ownerOrganisation.location AS location',
                'status.name AS projectStatus',
                'project.remotePossible AS remotePossible'
            );

        if ($includeAvailability || $onlyAcceptingApplications) {
            $queryBuilder->setParameter(
                'applicationDate',
                new \DateTimeImmutable('today')
            );
            $queryBuilder->setParameter(
                'applicationStatuses',
                ProjectPublicationPolicy::APPLICATION_STATUSES,
            );
        }

        $availabilityConditions =
            "(LOWER(TRIM(status.name)) IN (:applicationStatuses)"
            . " AND (project.endDate IS NULL OR project.endDate >= :applicationDate))";

        if ($includeAvailability) {
            $availabilityParticipantCount = $activeParticipantCount(
                'availabilityParticipant',
            );
            $queryBuilder->addSelect(
                'CASE WHEN ' . $availabilityConditions . ' AND '
                    . '(project.capacity IS NULL OR '
                    . $availabilityParticipantCount
                    . ' < project.capacity) THEN 1 ELSE 0 END AS canApply'
            );
        }

        $search = trim($search);
        if ($search !== '') {
            $escapedSearch = str_replace(
                ['!', '%', '_'],
                ['!!', '!%', '!_'],
                mb_strtolower($search),
            );
            $queryBuilder
                ->andWhere("(LOWER(project.title) LIKE :search ESCAPE '!' OR LOWER(project.summary) LIKE :search ESCAPE '!')")
                ->setParameter('search', '%' . $escapedSearch . '%');
        }

        if ($remotePossible !== null) {
            $queryBuilder
                ->andWhere('project.remotePossible = :remotePossible')
                ->setParameter('remotePossible', $remotePossible);
        }

        if ($onlyAcceptingApplications) {
            $queryBuilder->andWhere($availabilityConditions);
            $filterParticipantCount = $activeParticipantCount('filterParticipant');
            $queryBuilder->andWhere(
                '(project.capacity IS NULL OR '
                    . $filterParticipantCount
                    . ' < project.capacity)'
            );
        }

        return $queryBuilder;
    }

    /**
     * @param list<array<string, mixed>> $projects
     * @return list<array<string, mixed>>
     */
    private function includePublicProjectSkills(array $projects): array
    {
        if ($projects === []) {
            return [];
        }

        $slugs = array_column($projects, 'slug');
        $skillRows = $this->createPublicVisibilityQueryBuilder()
            ->select('project.slug AS slug', 'skill.name AS skillName')
            ->innerJoin('project.skills', 'projectSkill')
            ->innerJoin('projectSkill.skill', 'skill')
            ->andWhere('project.slug IN (:slugs)')
            ->setParameter('slugs', $slugs)
            ->orderBy('skill.name', 'ASC')
            ->getQuery()
            ->getScalarResult();

        $skillsBySlug = [];
        foreach ($skillRows as $row) {
            $skillsBySlug[$row['slug']][] = $row['skillName'];
        }

        foreach ($projects as &$project) {
            $project['skills'] = $skillsBySlug[$project['slug']] ?? [];
        }
        unset($project);

        return $projects;
    }

    public function countActive(): int
    {
        return (int) $this->createQueryBuilder('p')
            ->select('COUNT(p.id)')
            ->Where('p.deletedAt IS NULL')
            ->getQuery()
            ->getSingleScalarResult();
    }
}
