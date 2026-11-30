<?php

namespace App\Twig\Components\Org;

use App\Repository\Project\ProjectRepository;
use App\Repository\Project\PackageTaskRepository;
use App\Repository\Project\WorkPackageRepository;
use App\Repository\Account\ProfileRepository;
use App\Repository\Common\StatusRepository;
use App\Entity\Project\Project;
use App\Form\Org\PackageTaskType;
use App\Module\Org\DTO\PackageTaskFormDTO;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use App\Module\Org\Handler\ModifyTasksHandler;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveArg;
use Symfony\UX\LiveComponent\DefaultActionTrait;
use Symfony\UX\TwigComponent\Attribute\PostMount;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

#[AsLiveComponent]
class ModifyTasksComponent
{
    use DefaultActionTrait;

    #[LiveProp]
    public string $projectId = '';

    public string $errorMessage = '';

    #[LiveProp(writable: true)]
    public array $taskMap = [];

    public function __construct(readonly private AuthorizationCheckerInterface $authorizationChecker,
                                readonly private ProjectRepository             $projectRepository,
                                readonly private PackageTaskRepository         $packageTaskRepository,
                                readonly private WorkPackageRepository         $workPackageRepository,
                                readonly private ModifyTasksHandler            $modifyTasksHandler,
                                readonly private StatusRepository $statusRepository,
                                readonly private ProfileRepository $profileRepository,
                                readonly private FormFactoryInterface $formFactory,
    )
    {
    }

    public function getProject(): Project
    {
        $project = $this->projectRepository->find($this->projectId)
            ?? throw new NotFoundHttpException();

        if (
            !$this->authorizationChecker->isGranted('PROJECT_EDIT', $project)
            || !$this->authorizationChecker->isGranted(
                \App\Security\Permission::ORG_MANAGE_PROJECTS->name,
                $project->getOwnerOrganisation()
            )
        ) {
            throw new AccessDeniedException();
        }

        return $project;
    }

    public function getTasks(): iterable
    {
        return $this->packageTaskRepository->findByProject($this->getProject());
    }

    public function getWorkPackages(): iterable
    {
        return $this->workPackageRepository->findActiveByProject($this->getProject());
    }

    public function getStatuses(): iterable
    {
        return $this->statusRepository->findBy(['scope' => 'PackageTask']);
    }

    public function getProfiles(): iterable
    {
        return $this->profileRepository->findByProject($this->getProject());
    }

    #[PostMount]
    public function postMount(): void
    {
        foreach ($this->getTasks() as $task) {
            $this->taskMap[(string) $task->getId()] = [
                'title' => $task->getTitle(),
                'assignedProfile' => (string) $task->getAssignedProfile()?->getId() ?? '',
                'description' => $task->getDescription(),
                'workPackage' => (string) $task->getWorkPackage()->getId(),
                'status' => (string) $task->getStatus()->getId(),
                'priority' => $task->getPriority(),
                'slug' => $task->getSlug(),
                'dueDate' => $task->getDueDate()?->format('Y-m-d\TH:i') ?? ''
            ];
        }
    }

    #[LiveAction]
    public function updateTask(#[LiveArg] string $id): void
    {
        if (!$this->authorizationChecker->isGranted('PROJECT_EDIT', $this->getProject())) {
            $this->errorMessage = 'You are not allowed to edit tasks for this project';
            return;
        }
        if (!isset($this->taskMap[$id])) {
            return;
        }

        $taskData = $this->taskMap[$id];
        $taskData['id'] = $id;

        $form = $this->formFactory->create(
            PackageTaskType::class,
            new PackageTaskFormDTO(),
            ['csrf_protection' => false]
        );

        $form->submit([
            'workPackageId' => $taskData['workPackage'] ?? null,
            'taskTitle' => $taskData['title'] ?? null,
            'taskSlug' => $taskData['slug'] ?? null,
            'taskDescription' => $taskData['description'] ?? null,
            'taskDueDate' => $taskData['dueDate'] ?? null,
            'taskPriority' => $taskData['priority'] ?? null,
        ]);

        if (!$form->isValid()) {
            $errors = [];

            foreach ($form->getErrors(true) as $error) {
                $errors[] = $error->getMessage();
            }

            $this->errorMessage = implode(' ', $errors);
            return;
        }

        $dto = $form->getData();

        $taskData['workPackage'] = $dto->workPackageId;
        $taskData['title'] = $dto->taskTitle;
        $taskData['slug'] = $dto->taskSlug;
        $taskData['description'] = $dto->taskDescription;
        $taskData['priority'] = $dto->taskPriority;
        $taskData['dueDate'] = $dto->taskDueDate?->format('Y-m-d\TH:i') ?? '';

        $this->errorMessage = '';

        try {
            $this->modifyTasksHandler->handleModifyTask($taskData, $this->getProject());
        } catch (\InvalidArgumentException $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    #[LiveAction]
    public function deleteTask(#[LiveArg] string $id): void
    {
        if (!$this->authorizationChecker->isGranted('PROJECT_EDIT', $this->getProject())) {
            $this->errorMessage = 'You are not allowed to edit tasks for this project';
            return;
        }

        try {
            $this->modifyTasksHandler->deleteTaskById($id, $this->getProject());
        } catch (\InvalidArgumentException $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    #[LiveAction]
    public function restoreTask(#[LiveArg] string $id): void
    {
        if (!$this->authorizationChecker->isGranted('PROJECT_EDIT', $this->getProject())) {
            $this->errorMessage = 'You are not allowed to edit tasks for this project';
            return;
        }

        try {
            $this->modifyTasksHandler->restoreTaskById($id, $this->getProject());
        } catch (\InvalidArgumentException $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

}
