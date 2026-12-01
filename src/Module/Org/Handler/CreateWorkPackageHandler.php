<?php

namespace App\Module\Org\Handler;

use App\Entity\Project\WorkPackage;
use App\Module\Org\DTO\WorkPackageFormDTO;
use App\Entity\Project\Project;
use App\Module\Org\Service\WorkPackageCrudService;

class CreateWorkPackageHandler
{
    public function __construct(
        private readonly WorkPackageCrudService $workPackageCrudService,
    ) {
    }

    public function handle(Project $project, WorkPackageFormDTO $dto): WorkPackage
    {
        return $this->workPackageCrudService->create($project, $dto);
    }
}