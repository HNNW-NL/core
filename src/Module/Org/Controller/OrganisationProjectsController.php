<?php

namespace App\Module\Org\Controller;

use App\Entity\Account\Skill;
use App\Entity\Project\Project;
use App\Entity\Project\ProjectSkill;
use App\Entity\Account\Account;
use App\Form\Org\CreateProjectType;
use App\Module\Org\DTO\CreateProjectDTO;
use App\Module\Org\Service\CreateProjectService;
use App\Module\Org\Service\ProjectOrganisationService;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RedirectResponse;
use App\Module\Org\Handler\ProjectParticipantUpdateRoleHandler;
use App\Module\Main\Service\CurrentProfileProvider;
use App\Module\Main\Handler\ChangeWorkPackageStatusHandler;
use App\Module\Main\DTO\ChangeWorkPackageStatusDTO;
use App\Repository\Project\ProjectRepository;
use App\Repository\Project\ProjectParticipantRepository;
use App\Security\Voter\ProjectVoter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Ulid;
use App\Security\Permission;


use App\Form\Org\ModifyProjectType;


use App\Module\Org\Service\ModifyProjectService;

use App\Form\Org\WorkPackageType;

use App\Module\Org\DTO\WorkPackageFormDTO;

use App\Module\Org\Service\WorkPackageCrudService;

use App\Module\Org\Handler\GetOrgProjectWorkPackagesHandler;

#[Route('/org', name: 'org.')]
final class OrganisationProjectsController extends AbstractController
{
    #[Route('/projects', name: 'projects', methods: ['GET'])]
    public function projects(): Response
    {
        if ($this->getUser() === null) {
            throw $this->createAccessDeniedException('Log eerst in.');
        }
        return $this->render('pages/org/projects.html.twig');
    }

    #[Route('/projects/create', name: 'createProject', methods: ['GET', 'POST'])]
    public function createProject(
        Request $request,
        CreateProjectService $service,
        ProjectOrganisationService $organisationService,
    ): Response {
        $account = $this->getUser();

        if (!$account instanceof Account) {
            throw $this->createAccessDeniedException();
        }

        $organisations = $organisationService->accessibleOrganisations($account);

        if ($organisations === []) {
            throw $this->createAccessDeniedException();
        }

        $dto = new CreateProjectDTO();

        if (count($organisations) === 1) {
            $dto->ownerOrganisation = $organisations[0];
        }

        $form = $this->createForm(CreateProjectType::class, $dto, [
            'organisations' => $organisations,
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $project = $service->create($dto, $account);

                $this->addFlash('success', 'Project aangemaakt.');

                return $this->redirectToRoute(
                    'org.modifyProject',
                    ['id' => (string) $project->getId()],
                    Response::HTTP_SEE_OTHER
                );
            } catch (\DomainException $exception) {
                $form->addError(new FormError($exception->getMessage()));
            }
        }

        return $this->render('pages/org/projects/create.html.twig', [
            'form' => $form->createView(),
        ]);
    }

    #[Route('/projects/modify/{id}', name: 'modifyProject', methods: ['GET', 'POST'])]
    public function modifyProject(
        string $id,
        Request $request,
        ProjectRepository $projectRepository,
        ModifyProjectService $service,
        EntityManagerInterface $entityManager,
    ): Response {
        $project = $this->getProjectAndCheckEditAccess($id, $projectRepository);

        $form = $this->createForm(
            ModifyProjectType::class,
            $service->formData($project),
            [
                'status_choices' => $service->formStatusChoices($project),
                'csrf_token_id' => 'org_modify_project_' . $id,
            ]
        );

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $service->saveForm($project, $form->getData());

                return $this->redirectToRoute('org.modifyProject', [
                    'id' => $id,
                    'status' => 'success',
                    'message' => 'Project updated successfully.',
                ]);
            } catch (\InvalidArgumentException | \RuntimeException $exception) {
                $form->addError(new FormError($exception->getMessage()));
            }
        }

        return $this->render('pages/org/projects/modify.html.twig', [
            'id' => $id,
            'project' => $project,
            'form' => $form->createView(),
            'availableSkills' => $entityManager->getRepository(Skill::class)->findBy([], ['name' => 'ASC']),
        ]);
    }

    #[Route('/projects/modify/{id}/skills', name: 'modifyProject.skills', methods: ['POST'])]
    public function updateProjectSkills(
        string $id,
        Request $request,
        ProjectRepository $projectRepository,
        EntityManagerInterface $entityManager,
    ): RedirectResponse {
        $project = $this->getProjectAndCheckEditAccess($id, $projectRepository);

        if (!$this->isCsrfTokenValid(
            'org_modify_project_skills_' . $project->getId(),
            (string) $request->request->get('_token', ''),
        )) {
            throw $this->createAccessDeniedException('Invalid form token.');
        }

        $submittedIds = $request->request->all()['skills'] ?? [];
        if (!is_array($submittedIds)) {
            throw new BadRequestHttpException('Invalid skills selection.');
        }

        $skillIds = [];
        foreach ($submittedIds as $submittedId) {
            if (!is_string($submittedId) || !Ulid::isValid($submittedId)) {
                throw new BadRequestHttpException('Invalid skill selected.');
            }

            $skillIds[strtoupper($submittedId)] = Ulid::fromString($submittedId);
        }
        $skillIds = array_values($skillIds);

        $skills = $skillIds === []
            ? []
            : $entityManager->getRepository(Skill::class)->findBy(['id' => $skillIds]);

        if (count($skills) !== count($skillIds)) {
            throw new BadRequestHttpException('One or more selected skills do not exist.');
        }

        $selectedSkills = [];

        foreach ($skills as $skill) {
            $selectedSkills[(string) $skill->getId()] = $skill;
        }

        foreach ($project->getSkills()->toArray() as $projectSkill) {
            $skillId = (string) $projectSkill->getSkill()->getId();

            if (!isset($selectedSkills[$skillId])) {
                $project->getSkills()->removeElement($projectSkill);
                $entityManager->remove($projectSkill);
                continue;
            }

            unset($selectedSkills[$skillId]);
        }

        foreach ($selectedSkills as $skill) {
            $projectSkill = new ProjectSkill();
            $projectSkill->setProject($project);
            $projectSkill->setSkill($skill);

            $project->getSkills()->add($projectSkill);
            $entityManager->persist($projectSkill);
        }

        $entityManager->flush();
        $this->addFlash('success', 'Project skills updated.');

        return $this->redirectToRoute('org.modifyProject', ['id' => $id], Response::HTTP_SEE_OTHER);
    }

    #[Route('/projects/modify/{id}/matching', name: 'modifyProject.matching', methods: ['GET'])]
    public function modifyProjectMatching(
        string $id,
        ProjectRepository $projectRepository,
    ): Response {
        $project = $this->getProjectAndCheckEditAccess($id, $projectRepository);

        return $this->render('pages/org/projects/modify-matching.html.twig', [
            'id' => $id,
            'project' => $project,
        ]);
    }

    #[Route('/projects/modify/{id}/participants', name: 'modifyProject.participants', methods: ['GET'])]
    public function modifyProjectParticipants(
        string $id,
        ProjectRepository $projectRepository,
        ProjectParticipantRepository $participantRepository,
        ProjectParticipantUpdateRoleHandler $applicationHandler,
    ): Response {
        $project = $this->getProjectAndCheckEditAccess(
            $id,
            $projectRepository
        );

        $applications = $participantRepository
            ->findApplicationsForProject($project);

        $pendingApplicationIds = [];

        foreach ($applications as $application) {
            if ($applicationHandler->isPending($application)) {
                $pendingApplicationIds[] = $application->getId()->toBase32();
            }
        }

        return $this->render(
            'pages/org/projects/modify-participants.html.twig',
            [
                'id' => $id,
                'project' => $project,
                'applications' => $applications,
                'pending_application_ids' => $pendingApplicationIds,
                'reject_reason_max_length' =>
                    ProjectParticipantUpdateRoleHandler::REJECT_REASON_MAX_LENGTH,
            ]
        );
    }

    #[Route('/projects/modify/{id}/participants/invite', name: 'modifyProject.inviteParticipants', methods: ['GET'])]
    public function inviteProjectParticipants(
        string $id,
        ProjectRepository $projectRepository,
    ): Response {
        $project = $this->getProjectAndCheckEditAccess($id, $projectRepository);

        return $this->render('pages/org/projects/invite-participants.html.twig', [
            'id' => $id,
            'project' => $project,
        ]);
    }

    #[Route('/projects/modify/{id}/reviews', name: 'modifyProject.reviews', methods: ['GET'])]
    public function modifyProjectReviews(
        string $id,
        ProjectRepository $projectRepository,
    ): Response {
        $project = $this->getProjectAndCheckEditAccess($id, $projectRepository);

        return $this->render('pages/org/projects/modify-reviews.html.twig', [
            'id' => $id,
            'project' => $project,
        ]);
    }

    #[Route('/projects/modify/{id}/tasks', name: 'modifyProject.tasks', methods: ['GET'])]
    public function modifyProjectTasks(
        string $id,
        ProjectRepository $projectRepository,
    ): Response {
        $project = $this->getProjectAndCheckEditAccess($id, $projectRepository);

        return $this->render('pages/org/projects/modify-tasks.html.twig', [
            'id' => $id,
            'project' => $project,
        ]);
    }

    #[Route('/projects/modify/{id}/updates', name: 'modifyProject.updates', methods: ['GET'])]
    public function modifyProjectUpdates(
        string $id,
        ProjectRepository $projectRepository,
    ): Response {
        $project = $this->getProjectAndCheckEditAccess($id, $projectRepository);

        return $this->render('pages/org/projects/modify-updates.html.twig', [
            'id' => $id,
            'project' => $project,
        ]);
    }

    #[Route('/projects/modify/{id}/work-packages', name: 'modifyProject.workPackages', methods: ['GET', 'POST'])]
    public function modifyProjectWorkPackages(
        string $id,
        Request $request,
        ProjectRepository $projectRepository,
        WorkPackageCrudService $service,
        GetOrgProjectWorkPackagesHandler $overviewHandler,
        \App\Repository\Project\WorkPackageRepository $workPackageRepository,
        \Symfony\Component\Form\FormFactoryInterface $formFactory,
    ): Response {
        $project = $this->getProjectAndCheckEditAccess($id, $projectRepository);

        $dto = new WorkPackageFormDTO();
        $form = $this->createForm(WorkPackageType::class, $dto, [
            'csrf_token_id' => 'create_work_package_' . $id,
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $service->create($project, $dto);
                $this->addFlash('success', 'Werkpakket aangemaakt.');

                return $this->redirectToRoute(
                    'org.modifyProject.workPackages',
                    ['id' => $id],
                    Response::HTTP_SEE_OTHER
                );
            } catch (\InvalidArgumentException $exception) {
                $form->addError(new FormError($exception->getMessage()));
            }
        }

        $taskForms = [];

        foreach ($workPackageRepository->findActiveByProject($project) as $package) {
            $packageId = (string) $package->getId();

            $taskDto = new \App\Module\Org\DTO\PackageTaskFormDTO($packageId);

            $taskForm = $formFactory->createNamed(
                'package_task_' . $packageId,
                \App\Form\Org\PackageTaskType::class,
                $taskDto,
                [
                    'csrf_token_id' => 'create_package_task_' . $packageId,
                ]
            );

            $taskForm->handleRequest($request);

            if ($taskForm->isSubmitted() && $taskForm->isValid()) {
                try {
                    $service->createTask($project, $package, $taskDto);
                    $this->addFlash('success', 'Taak aangemaakt.');

                    return $this->redirectToRoute(
                        'org.modifyProject.workPackages',
                        ['id' => $id],
                        Response::HTTP_SEE_OTHER
                    );
                } catch (\InvalidArgumentException $exception) {
                    $taskForm->addError(new FormError($exception->getMessage()));
                }
            }

            $taskForms[$packageId] = $taskForm->createView();
        }

        return $this->render('pages/org/projects/modify-work-packages.html.twig', [
            ...$overviewHandler->handle($id),
            'id' => $id,
            'project' => $project,
            'projectTitle' => $project->getTitle(),
            'form' => $form->createView(),
            'taskForms' => $taskForms,
        ]);
    }


    #[Route(
        '/projects/modify/{id}/participants/applications/{applicationId}/accept',
        name: 'modifyProject.participants.acceptApplication',
        methods: ['POST'],
    )]
    public function acceptApplication(
        string $id,
        string $applicationId,
        Request $request,
        ProjectRepository $projectRepository,
        ProjectParticipantUpdateRoleHandler $applicationHandler,
        CurrentProfileProvider $currentProfileProvider,
    ): RedirectResponse {
        $project = $this->getProjectAndCheckEditAccess($id, $projectRepository);

        if (!$this->isCsrfTokenValid(self::reviewTokenId($applicationId), $request->request->getString('_token'))) {
            $this->addFlash('error', 'Ongeldig veiligheidstoken. Probeer het opnieuw.');

            return $this->redirectToRoute('org.modifyProject.participants', ['id' => $id]);
        }

        $reviewer = $currentProfileProvider->getProfile();

        if ($reviewer === null) {
            throw $this->createAccessDeniedException('Geen profiel gevonden voor de ingelogde gebruiker.');
        }

        $result = $applicationHandler->acceptApplication($project, $applicationId, $reviewer);
        $this->addFlash($result['success'] ? 'success' : 'error', $result['message']);

        return $this->redirectToRoute('org.modifyProject.participants', ['id' => $id]);
    }

    #[Route(
        '/projects/modify/{id}/participants/applications/{applicationId}/reject',
        name: 'modifyProject.participants.rejectApplication',
        methods: ['POST'],
    )]
    public function rejectApplication(
        string $id,
        string $applicationId,
        Request $request,
        ProjectRepository $projectRepository,
        ProjectParticipantUpdateRoleHandler $applicationHandler,
        CurrentProfileProvider $currentProfileProvider,
    ): RedirectResponse {
        $project = $this->getProjectAndCheckEditAccess($id, $projectRepository);

        if (!$this->isCsrfTokenValid(self::reviewTokenId($applicationId), $request->request->getString('_token'))) {
            $this->addFlash('error', 'Ongeldig veiligheidstoken. Probeer het opnieuw.');

            return $this->redirectToRoute('org.modifyProject.participants', ['id' => $id]);
        }

        $reviewer = $currentProfileProvider->getProfile();

        if ($reviewer === null) {
            throw $this->createAccessDeniedException('Geen profiel gevonden voor de ingelogde gebruiker.');
        }

        $result = $applicationHandler->rejectApplication(
            $project,
            $applicationId,
            $request->request->getString('reason'),
            $reviewer,
        );
        $this->addFlash($result['success'] ? 'success' : 'error', $result['message']);

        return $this->redirectToRoute('org.modifyProject.participants', ['id' => $id]);
    }

    #[Route('/projects/modify/{id}/work-packages/{workPackageId}/status', name: 'modifyProject.workPackages.status', methods: ['POST'])]
    public function changeWorkPackageStatus(
        string $id,
        string $workPackageId,
        Request $request,
        ProjectRepository $projectRepository,
        ChangeWorkPackageStatusHandler $handler,
    ): Response {
        $project = $this->getProjectAndCheckEditAccess($id, $projectRepository);

        if (!$this->isCsrfTokenValid('work_package_status_' . $workPackageId, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Ongeldig veiligheidstoken.');
        }

        try {
            $handler->handle(new ChangeWorkPackageStatusDTO($workPackageId, $request->request->getString('status')), $project);
            $this->addFlash('success', 'De werkpakketstatus is gewijzigd.');
        } catch (\InvalidArgumentException) {
            $this->addFlash('error', 'De statuswijziging is niet mogelijk. Controleer de huidige status en probeer opnieuw.');
        }

        return $this->redirectToRoute('org.modifyProject.workPackages', ['id' => $id], Response::HTTP_SEE_OTHER);
    }

    /** CSRF-token id per aanvraag; de template gebruikt exact dezelfde string. */
    private static function reviewTokenId(string $applicationId): string
    {
        return 'org_review_application_' . $applicationId;
    }

    private function getProjectAndCheckEditAccess(
        string $id,
        ProjectRepository $projectRepository,
    ): Project {
        if (!Ulid::isValid($id)) {
            throw $this->createNotFoundException('Project niet gevonden.');
        }

        $project = $projectRepository->findOneActiveById(Ulid::fromString($id));

        if ($project === null) {
            throw $this->createNotFoundException('Project niet gevonden.');
        }

        $this->denyAccessUnlessGranted(ProjectVoter::EDIT, $project);

        $this->denyAccessUnlessGranted(Permission::ORG_MANAGE_PROJECTS->name, $project->getOwnerOrganisation());

        return $project;
    }
}
