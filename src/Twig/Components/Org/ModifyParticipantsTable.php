<?php


namespace App\Twig\Components\Org;

use App\Entity\Project\Project;
use App\Repository\Project\ProjectRepository;
use App\Repository\Project\ProjectParticipantRepository;
use App\Repository\Project\ProjectRoleRepository;
use App\Module\Org\Handler\ProjectParticipantUpdateRoleHandler;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\DefaultActionTrait;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

use App\Form\Org\ParticipantRolesType;
use App\Module\Org\DTO\ParticipantRolesDTO;
use App\Security\Permission;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

#[AsLiveComponent]
class ModifyParticipantsTable
{
    use DefaultActionTrait;

    #[LiveProp(writable: true)]
    public array $rolesByParticipant = [];

    #[LiveProp]
    public string $projectId = '';

    #[LiveProp]
    public string $errorMessage = '';

    public bool $submitted = false;

    public function __construct(readonly private ProjectParticipantRepository $projectParticipantRepository,
                                readonly private ProjectRoleRepository $projectRoleRepository,
                                readonly private ProjectParticipantUpdateRoleHandler $projectParticipantUpdateRoleHandler,
                                readonly private ProjectRepository $projectRepository,
                                readonly private AuthorizationCheckerInterface $authorizationChecker,
                                readonly private FormFactoryInterface $formFactory,)
    {
    }

    public function getParticipants(): array
    {
        return array_values(array_filter(
            $this->projectParticipantRepository->findBy(['project' => $this->getProject()]),
            static fn ($participant) =>
                $participant->getJoinedAt() !== null
                && $participant->getLeftAt() === null
                && in_array(strtolower($participant->getStatus()?->getName() ?? ''), ['active', 'actief'], true)
        ));
    }

    public function getRoles(): array
    {
        return $this->projectRoleRepository->findBy(['project' => $this->getProject()]);
    }

    public function getProject(): ?Project
    {
        $project = $this->projectRepository->find($this->projectId);
        if (!$project) {
            $this->errorMessage = 'No project found';
            return null;
        }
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

        return $project;
    }

    #[LiveAction]
    public function updateParticipants(): void
    {
        $project = $this->getProject();
        if ($project === null){
            return;
        }
        if (!$this->authorizationChecker->isGranted('PROJECT_EDIT', $project)) {
            $this->errorMessage = 'You are not allowed to modify participants for this project';
            return;
        }
        $this->errorMessage = '';

        $choices = [];
        foreach ($this->getRoles() as $role) {
            $choices[$role->getName()] = (string) $role->getId();
        }

        $dto = new ParticipantRolesDTO();
        foreach ($this->getParticipants() as $participant) {
            $dto->role[(string) $participant->getId()] =
                $participant->getRole() ? (string) $participant->getRole()->getId() : null;
        }

        $form = $this->formFactory->create(ParticipantRolesType::class, $dto, [
            'role_choices' => $choices,
            'csrf_protection' => false,
        ]);

        $form->submit(['role' => $this->rolesByParticipant], false);

        if (!$form->isValid()) {
            $this->errorMessage = (string) $form->getErrors(true);
            return;
        }

        $this->projectParticipantUpdateRoleHandler->handle(
            array_filter($dto->role, static fn ($role) => $role !== null),
            $project
        );
        $this->submitted = true;
    }
}
