<?php

namespace App\Module\Org\Service;

use App\Entity\Common\Status;
use App\Entity\Project\Project;
use App\Entity\Project\WorkPackage;
use App\Module\Org\DTO\WorkPackageFormDTO;
use App\Module\Main\Service\WorkPackageWorkflowService;
use App\Security\Permission;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

final class WorkPackageCrudService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly AuthorizationCheckerInterface $authorizationChecker,
    ) {}

    public function create(Project $project, WorkPackageFormDTO $dto): WorkPackage
    {
        if (
            $project->getDeletedAt() !== null
            || !$this->authorizationChecker->isGranted('PROJECT_EDIT', $project)
            || !$this->authorizationChecker->isGranted(
                Permission::ORG_MANAGE_PROJECTS->name,
                $project->getOwnerOrganisation()
            )
        ) {
            throw new AccessDeniedException();
        }

        $title = trim($dto->title ?? '');
        $slug = trim($dto->slug ?? '');

        if (
            $title === ''
            || mb_strlen($title) > 255
            || mb_strlen($slug) > 255
            || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $slug)
        ) {
            throw new \InvalidArgumentException('Ongeldige titel of slug.');
        }

        if ($this->em->getRepository(WorkPackage::class)->findOneBy([
            'project' => $project,
            'slug' => $slug,
        ]) !== null) {
            throw new \InvalidArgumentException('Deze slug is al in gebruik.');
        }

        $status = $this->em->getRepository(Status::class)->findOneBy([
            'scope' => WorkPackageWorkflowService::STATUS_SCOPE,
            'name' => 'Draft',
        ]);

        if ($status === null) {
            throw new \InvalidArgumentException('De initiële werkpakketstatus ontbreekt.');
        }

        $package = new WorkPackage();
        $package->setProject($project)
            ->setStatus($status)
            ->setTitle($title)
            ->setSlug($slug)
            ->setDescription($dto->description)
            ->setDueDate($dto->dueDate);

        $this->em->persist($package);
        $this->em->flush();

        return $package;
    }
}
