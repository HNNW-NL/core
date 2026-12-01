<?php

namespace App\Module\Org\Service;

use App\Entity\Account\Account;
use App\Entity\Common\Status;
use App\Entity\Org\Organisation;
use App\Entity\Project\Project;
use App\Module\Org\DTO\CreateProjectDTO;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\String\Slugger\SluggerInterface;
use App\Security\Permission;

class CreateProjectService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private AuthorizationCheckerInterface $authorization,
        private SluggerInterface $slugger
    ) {}

    public function create(CreateProjectDTO $dto, Account $account): Project
    {
        $project = new Project();

        $project->setTitle($dto->name);
        $project->setSummary($dto->summary);        
        $project->setDescription($dto->description);
        $project->setCapacity($dto->capacity);
        $project->setVisibility($dto->visibility);

        $baseSlug = strtolower(
            $this->slugger->slug($dto->name)->toString()
        );

        $baseSlug = $baseSlug !== '' ? $baseSlug : 'project';
        $slug = $baseSlug;

        $repository = $this->entityManager->getRepository(Project::class);

        while ($repository->findOneBy(['slug' => $slug]) !== null) {
            $slug = $baseSlug . '-' . bin2hex(random_bytes(4));
        }

        $project->setSlug($slug);

        $project->setStartDate(new \DateTimeImmutable());

        if ($dto->endDate !== null) {
            $project->setEndDate($dto->endDate);
        }

        $organisation = $dto->ownerOrganisation;

        if (
            $organisation === null
            || $organisation->getDeletedAt() !== null
            || !$this->authorization->isGranted(
                Permission::ORG_MANAGE_PROJECTS->name,
                $organisation
            )
        ) {
            throw new AccessDeniedException();
        }

        $status = $this->entityManager
            ->getRepository(Status::class)
            ->findOneBy([
                'scope' => 'project',
                'name' => 'draft',
            ]);

        if ($status === null) {
            throw new \DomainException(
                'De projectstatus draft ontbreekt.'
            );
        }

        $project->setOwnerAccount($account);
        $project->setOwnerOrganisation($organisation);
        $project->setStatus($status);

        $this->entityManager->persist($project);
        $this->entityManager->flush();

        return $project;
    }
}