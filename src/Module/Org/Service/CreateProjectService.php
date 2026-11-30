<?php

namespace App\Module\Org\Service;

use App\Entity\Account\Account;
use App\Entity\Org\Organisation;
use App\Entity\Project\Project;
use App\Module\Org\DTO\CreateProjectDTO;
use App\Repository\Common\StatusRepository;
use Doctrine\ORM\EntityManagerInterface;

class CreateProjectService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private StatusRepository $statusRepository
    ) {}

    public function create(
        CreateProjectDTO $dto,
        Account $account,
        Organisation $organisation
    ): Project {
        $project = new Project();

        $project->setTitle($dto->name);
        $project->setSummary($dto->summary);
        $project->setDescription($dto->description);
        $project->setCapacity($dto->capacity);
        $project->setVisibility($dto->visibility);

        $slug = strtolower(trim(preg_replace('/[^A-Za-z0-9-]+/', '-', $dto->name)));
        $project->setSlug($slug);

        $project->setStartDate(new \DateTimeImmutable());

        if ($dto->endDate !== null) {
            $project->setEndDate($dto->endDate);
        }

        $status = $this->statusRepository
            ->findOneByScopeAndName('project', 'draft');

        if ($status === null) {
            throw new \RuntimeException('Project draft status not found.');
        }

        $project->setOwnerAccount($account);
        $project->setOwnerOrganisation($organisation);
        $project->setStatus($status);

        $this->entityManager->persist($project);
        $this->entityManager->flush();

        return $project;
    }
}
