<?php

declare(strict_types=1);

namespace App\Tests\Module\AccountCentre\Service;

use App\Entity\Account\Profile;
use App\Entity\Common\Status;
use App\Entity\Project\Project;
use App\Entity\Project\ProjectApplication;
use App\Entity\Project\ProjectParticipant;
use App\Module\AccountCentre\Service\ApplicationWithdrawalService;
use App\Module\AccountCentre\Service\WithdrawResult;
use App\Module\Org\Handler\ProjectParticipantUpdateRoleHandler;
use App\Repository\Common\StatusRepository;
use App\Repository\Project\ProjectParticipantRepository;
use App\Repository\Project\ProjectRoleRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Ulid;

/**
 * AC02-C / AC02-D: intrekken van een aanvraag via /account/applications.
 */
final class ApplicationWithdrawalServiceTest extends TestCase
{
    private Project $project;
    private Profile $owner;
    private ProjectApplication $application;

    protected function setUp(): void
    {
        $this->project = new Project();
        $this->owner = new Profile();
        $this->application = (new ProjectApplication())
            ->setProject($this->project)
            ->setProfile($this->owner)
            ->setStatus($this->status('send'));
    }

    // ------------------------------------------------------------------
    // Leeg / ongeldig
    // ------------------------------------------------------------------

    #[TestWith([''])]
    #[TestWith(['abc'])]
    #[TestWith(['123'])]
    #[TestWith(["01HXXXXXXXXXXXXXXXXXXXXXXX' OR 1=1 --"])]
    public function testEmptyOrInvalidIdIsNotFoundWithoutTouchingTheDatabase(string $id): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::never())->method('wrapInTransaction');
        $em->expects(self::never())->method('find');

        self::assertSame(WithdrawResult::NOT_FOUND, $this->service($em)->withdraw($id, $this->owner));
    }

    public function testUnknownIdIsNotFound(): void
    {
        $em = $this->transactionalEm();
        $em->method('find')->willReturn(null);
        $em->expects(self::never())->method('lock');

        self::assertSame(
            WithdrawResult::NOT_FOUND,
            $this->service($em)->withdraw((string) new Ulid(), $this->owner),
        );
    }

    // ------------------------------------------------------------------
    // Onbevoegd
    // ------------------------------------------------------------------

    public function testOtherProfileCannotWithdrawAndLearnsNothing(): void
    {
        $em = $this->transactionalEm();
        $em->method('find')->willReturn($this->application);
        $em->expects(self::never())->method('lock');
        $em->expects(self::never())->method('refresh');

        $result = $this->service($em)->withdraw((string) $this->application->getId(), new Profile());

        self::assertSame(WithdrawResult::FORBIDDEN, $result);
        self::assertNull($this->application->getDeletedAt());
    }

    public function testOtherProfileGetsForbiddenEvenForAlreadyWithdrawnApplication(): void
    {
        $this->application->softDelete();
        $em = $this->transactionalEm();
        $em->method('find')->willReturn($this->application);

        self::assertSame(
            WithdrawResult::FORBIDDEN,
            $this->service($em)->withdraw((string) $this->application->getId(), new Profile()),
        );
    }

    // ------------------------------------------------------------------
    // Happy path + lockvolgorde
    // ------------------------------------------------------------------

    public function testOwnerWithdrawsPendingApplicationAfterLockingProjectThenApplication(): void
    {
        $calls = [];
        $em = $this->transactionalEm();
        $em->method('find')->willReturn($this->application);
        $em->expects(self::once())->method('lock')
            ->with($this->project, LockMode::PESSIMISTIC_WRITE)
            ->willReturnCallback(function () use (&$calls): void { $calls[] = 'lock project'; });
        $em->expects(self::once())->method('refresh')
            ->with($this->application, LockMode::PESSIMISTIC_WRITE)
            ->willReturnCallback(function () use (&$calls): void { $calls[] = 'refresh application'; });

        $result = $this->service($em)->withdraw((string) $this->application->getId(), $this->owner);

        self::assertSame(WithdrawResult::WITHDRAWN, $result);
        self::assertNotNull($this->application->getDeletedAt());
        self::assertSame(['lock project', 'refresh application'], $calls, 'Zelfde lockvolgorde als OR06 accepteren/afwijzen.');
    }

    // ------------------------------------------------------------------
    // Herhaald intrekken heeft geen extra effect
    // ------------------------------------------------------------------

    public function testRepeatedWithdrawalHasNoExtraEffect(): void
    {
        $em = $this->transactionalEm();
        $em->method('find')->willReturn($this->application);
        $service = $this->service($em);
        $id = (string) $this->application->getId();

        self::assertSame(WithdrawResult::WITHDRAWN, $service->withdraw($id, $this->owner));
        $firstDeletedAt = $this->application->getDeletedAt();

        self::assertSame(WithdrawResult::ALREADY_WITHDRAWN, $service->withdraw($id, $this->owner));
        self::assertSame(WithdrawResult::ALREADY_WITHDRAWN, $service->withdraw($id, $this->owner));

        self::assertSame($firstDeletedAt, $this->application->getDeletedAt(), 'deletedAt mag niet opnieuw worden gezet.');
        self::assertSame('send', $this->application->getStatus()?->getName(), 'Status blijft ongewijzigd.');
    }

    // ------------------------------------------------------------------
    // Gelijktijdig geaccepteerd / al behandeld
    // ------------------------------------------------------------------

    public function testApplicationAcceptedWhileWaitingForLockIsNotSilentlyWithdrawn(): void
    {
        $accepted = $this->status('accepted');
        $participant = new ProjectParticipant();
        $em = $this->transactionalEm();
        $em->method('find')->willReturn($this->application);
        // Simuleert de gelijktijdige OR06-acceptatie: die commit terwijl wij op de lock wachten,
        // dus de verse (vergrendelde) stand is 'accepted' met een participant.
        $em->method('refresh')->willReturnCallback(function (ProjectApplication $application) use ($accepted, $participant): void {
            $application->setStatus($accepted);
            $this->setParticipant($application, $participant);
        });

        $result = $this->service($em)->withdraw((string) $this->application->getId(), $this->owner);

        self::assertSame(WithdrawResult::ALREADY_PROCESSED, $result);
        self::assertNull($this->application->getDeletedAt(), 'Geaccepteerde aanvraag mag niet alsnog worden ingetrokken.');
        self::assertSame($accepted, $this->application->getStatus());
    }

    #[TestWith(['accepted'])]
    #[TestWith(['geaccepteerd'])]
    #[TestWith(['rejected'])]
    #[TestWith(['afgewezen'])]
    public function testProcessedApplicationCannotBeWithdrawn(string $statusName): void
    {
        $this->application->setStatus($this->status($statusName));
        $em = $this->transactionalEm();
        $em->method('find')->willReturn($this->application);

        self::assertSame(
            WithdrawResult::ALREADY_PROCESSED,
            $this->service($em)->withdraw((string) $this->application->getId(), $this->owner),
        );
        self::assertNull($this->application->getDeletedAt());
    }

    public function testApplicationWithParticipantCannotBeWithdrawnEvenIfStatusLooksPending(): void
    {
        $this->setParticipant($this->application, new ProjectParticipant());
        $em = $this->transactionalEm();
        $em->method('find')->willReturn($this->application);

        self::assertSame(
            WithdrawResult::ALREADY_PROCESSED,
            $this->service($em)->withdraw((string) $this->application->getId(), $this->owner),
        );
        self::assertNull($this->application->getDeletedAt());
    }

    public function testApplicationWithoutStatusCannotBeWithdrawn(): void
    {
        $this->application->setStatus(null);
        $em = $this->transactionalEm();
        $em->method('find')->willReturn($this->application);

        self::assertSame(
            WithdrawResult::ALREADY_PROCESSED,
            $this->service($em)->withdraw((string) $this->application->getId(), $this->owner),
        );
    }

    // ------------------------------------------------------------------
    // canWithdraw (bepaalt of de knop zichtbaar is)
    // ------------------------------------------------------------------

    public function testCanWithdrawUsesSamePendingDefinitionAsReviewWorkflow(): void
    {
        $service = $this->service($this->createStub(EntityManagerInterface::class));

        foreach (['send', 'sent', 'pending', 'submitted', 'ingediend'] as $name) {
            $this->application->setStatus($this->status($name));
            self::assertTrue($service->canWithdraw($this->application), $name);
        }

        $this->application->setStatus($this->status('accepted'));
        self::assertFalse($service->canWithdraw($this->application));

        $this->application->setStatus((new Status())->setScope('ProjectParticipant')->setName('send'));
        self::assertFalse($service->canWithdraw($this->application), 'Verkeerde scope telt niet als openstaand.');

        $this->application->setStatus($this->status('send'));
        $this->application->softDelete();
        self::assertFalse($service->canWithdraw($this->application));
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    private function service(EntityManagerInterface $em): ApplicationWithdrawalService
    {
        $workflow = new ProjectParticipantUpdateRoleHandler(
            $this->createStub(ProjectParticipantRepository::class),
            $this->createStub(ProjectRoleRepository::class),
            $this->createStub(EntityManagerInterface::class),
            $this->createStub(StatusRepository::class),
        );

        return new ApplicationWithdrawalService($em, $workflow);
    }

    private function transactionalEm(): EntityManagerInterface&MockObject
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('wrapInTransaction')->willReturnCallback(static fn (callable $operation): mixed => $operation());

        return $em;
    }

    private function status(string $name): Status
    {
        return (new Status())->setScope('ProjectApplication')->setName($name);
    }

    private function setParticipant(ProjectApplication $application, ProjectParticipant $participant): void
    {
        (new \ReflectionProperty(ProjectApplication::class, 'participant'))->setValue($application, $participant);
    }
}
