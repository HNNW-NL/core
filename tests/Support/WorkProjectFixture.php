<?php

namespace App\Tests\Support;

use App\Entity\Account\Account;
use App\Entity\Account\Profile;
use App\Entity\Common\Status;
use App\Entity\Org\Organisation;
use App\Entity\Org\OrgMember;
use App\Entity\Org\OrgRole;
use App\Entity\Project\PackageTask;
use App\Entity\Project\Project;
use App\Entity\Project\ProjectParticipant;
use App\Entity\Project\ProjectRole;
use App\Entity\Project\WorkPackage;
use App\Security\Permission;
use App\Security\ProjectPermission;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Ulid;

/** Builds isolated scenarios inside the database transaction for each test. */
final readonly class WorkProjectFixture
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function account(string $label): Account
    {
        $username = strtolower($label) . '-' . (new Ulid())->toBase32();
        $account = (new Account())->setUsername($username)->setEmail($username . '@example.test')
            ->setPasswordHash('unused-test-password')->setStatus($this->status('account', 'active'));
        $account->verifyEmail();
        $profile = (new Profile())->setAccount($account)->setFirstName($label)->setLastName('Test')
            ->setDisplayName($label . ' Test')->setAvatarUrl('/test-avatar.png');
        $account->setProfile($profile);
        $this->em->persist($account);
        $this->em->persist($profile);

        return $account;
    }

    public function project(string $slug, Account $owner): Project
    {
        $organisation = (new Organisation())->setName($slug . ' organisation')->setSlug($slug . '-org')
            ->setStatus($this->status('organisation', 'active'));
        $project = (new Project())->setSlug($slug)->setTitle($slug)->setVisibility('private')
            ->setOwnerAccount($owner)->setOwnerOrganisation($organisation)->setStatus($this->status('project', 'active'))
            ->setStartDate(new \DateTimeImmutable('2026-11-30'))->setCapacity(10)
            ->setSummary('Acceptance test project')->setDescription('Acceptance test project');
        $this->em->persist($organisation);
        $this->em->persist($project);

        return $project;
    }

    public function grantOrganisationManagement(Project $project, Account $account): void
    {
        $organisation = $project->getOwnerOrganisation();
        $role = (new OrgRole())->setOrganisation($organisation)->setName('Project manager')
            ->setPermissionsMask(Permission::ORG_MANAGE_PROJECTS->value);
        $membership = (new OrgMember())->setOrganisation($organisation)->setAccount($account)->setOrgRole($role);
        $this->em->persist($role);
        $this->em->persist($membership);
    }

    public function participant(Project $project, Account $account): ProjectParticipant
    {
        $role = (new ProjectRole())->setProject($project)->setName('Participant')
            ->setPermissionsMask(ProjectPermission::VIEW->value);
        $participant = (new ProjectParticipant())->setProject($project)->setProfile($account->getProfile())
            ->setRole($role)->setStatus($this->status('project_participant', 'active'));
        $participant->join();
        $this->em->persist($role);
        $this->em->persist($participant);

        return $participant;
    }

    public function package(Project $project, string $slug): WorkPackage
    {
        $package = (new WorkPackage())->setProject($project)->setStatus($this->status('work_package', 'Open'))
            ->setSlug($slug)->setTitle($slug);
        $this->em->persist($package);

        return $package;
    }

    public function task(WorkPackage $package, string $slug, string $status = 'active'): PackageTask
    {
        $task = (new PackageTask())->setWorkPackage($package)->setStatus($this->status('PackageTask', $status))
            ->setSlug($slug)->setTitle($slug);
        $this->em->persist($task);

        return $task;
    }

    public function status(string $scope, string $name): Status
    {
        foreach ($this->em->getUnitOfWork()->getScheduledEntityInsertions() as $entity) {
            if ($entity instanceof Status && $entity->getScope() === $scope && $entity->getName() === $name) {
                return $entity;
            }
        }

        $status = $this->em->getRepository(Status::class)->findOneBy(compact('scope', 'name'));
        if ($status === null) {
            $status = (new Status())->setScope($scope)->setName($name)->setColourHex('#10B981');
            $this->em->persist($status);
        }

        return $status;
    }
}
