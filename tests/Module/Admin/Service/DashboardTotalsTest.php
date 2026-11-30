<?php

namespace App\Tests\Module\Admin\Service;

use App\Entity\Account\Account;
use App\Entity\Common\Status;
use App\Entity\Org\Organisation;
use App\Entity\Project\Project;
use App\Module\Admin\Service\DashboardTotals;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

final class DashboardTotalsTest extends KernelTestCase
{
    public function testOnlyNonDeletedRecordsAreCounted(): void
    {
        self::bootKernel();

        $em = self::getContainer()->get(EntityManagerInterface::class);

        $authorizationChecker = $this->createMock(AuthorizationCheckerInterface::class);
        $authorizationChecker->method('isGranted')->willReturn(true);

        $dashboardTotals = new DashboardTotals($em, $authorizationChecker);

        // Bewaar de bestaande totalen als uitgangspunt.
        $before = $dashboardTotals->count();

        $suffix = bin2hex(random_bytes(6));

        $accountStatus = (new Status())
            ->setName('active-'.$suffix)
            ->setScope('account')
            ->setColourHex('#10B981');

        $organisationStatus = (new Status())
            ->setName('active-'.$suffix)
            ->setScope('organisation')
            ->setColourHex('#10B981');

        $projectStatus = (new Status())
            ->setName('active-'.$suffix)
            ->setScope('project')
            ->setColourHex('#10B981');

        $activeAccount = (new Account())
            ->setUsername('ad01-active-'.$suffix)
            ->setEmail('ad01-active-'.$suffix.'@example.test')
            ->setPasswordHash('test-hash')
            ->setStatus($accountStatus);

        $deletedAccount = (new Account())
            ->setUsername('ad01-deleted-'.$suffix)
            ->setEmail('ad01-deleted-'.$suffix.'@example.test')
            ->setPasswordHash('test-hash')
            ->setStatus($accountStatus);

        $deletedAccount->softDelete();

        $activeOrganisation = (new Organisation())
            ->setName('AD01 Active '.$suffix)
            ->setSlug('ad01-active-'.$suffix)
            ->setStatus($organisationStatus);

        $deletedOrganisation = (new Organisation())
            ->setName('AD01 Deleted '.$suffix)
            ->setSlug('ad01-deleted-'.$suffix)
            ->setStatus($organisationStatus);

        $deletedOrganisation->softDelete();

        $activeProject = (new Project())
            ->setOwnerAccount($activeAccount)
            ->setOwnerOrganisation($activeOrganisation)
            ->setStatus($projectStatus)
            ->setVisibility('public')
            ->setTitle('AD01 Active '.$suffix)
            ->setSlug('ad01-active-'.$suffix)
            ->setSummary('Test summary')
            ->setDescription('Test description')
            ->setStartDate(new \DateTimeImmutable())
            ->setCapacity(5);

        $deletedProject = (new Project())
            ->setOwnerAccount($deletedAccount)
            ->setOwnerOrganisation($deletedOrganisation)
            ->setStatus($projectStatus)
            ->setVisibility('public')
            ->setTitle('AD01 Deleted '.$suffix)
            ->setSlug('ad01-deleted-'.$suffix)
            ->setSummary('Test summary')
            ->setDescription('Test description')
            ->setStartDate(new \DateTimeImmutable())
            ->setCapacity(5);

        $deletedProject->softDelete();

        foreach ([
                     $accountStatus,
                     $organisationStatus,
                     $projectStatus,
                     $activeAccount,
                     $deletedAccount,
                     $activeOrganisation,
                     $deletedOrganisation,
                     $activeProject,
                     $deletedProject,
                 ] as $entity) {
            $em->persist($entity);
        }

        $em->flush();

        $after = $dashboardTotals->count();

        self::assertSame($before['accounts'] + 1, $after['accounts']);
        self::assertSame($before['organisations'] + 1, $after['organisations']);
        self::assertSame($before['projects'] + 1, $after['projects']);
    }
    public function testCountDeniesUserWithoutAdminRole(): void
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::never())->method('getRepository');

        $authorizationChecker = $this->createMock(AuthorizationCheckerInterface::class);
        $authorizationChecker->expects(self::once())
            ->method('isGranted')
            ->with('ROLE_ADMIN')
            ->willReturn(false);

        $dashboardTotals = new DashboardTotals($entityManager, $authorizationChecker);

        $this->expectException(AccessDeniedException::class);

        $dashboardTotals->count();
    }

    public function testCountDeniesAdminWithoutDashboardPermission(): void
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::never())->method('getRepository');

        $authorizationChecker = $this->createMock(AuthorizationCheckerInterface::class);
        $authorizationChecker->expects(self::exactly(2))
            ->method('isGranted')
            ->willReturnMap([
                ['ROLE_ADMIN', true],
                ['ADMIN_VIEW_DASHBOARD', false],
            ]);

        $dashboardTotals = new DashboardTotals($entityManager, $authorizationChecker);

        $this->expectException(AccessDeniedException::class);

        $dashboardTotals->count();
    }
}
