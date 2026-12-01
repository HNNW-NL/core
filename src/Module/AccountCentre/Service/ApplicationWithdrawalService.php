<?php

declare(strict_types=1);

namespace App\Module\AccountCentre\Service;

use App\Entity\Account\Profile;
use App\Entity\Project\ProjectApplication;
use App\Module\Org\Handler\ProjectParticipantUpdateRoleHandler;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Ulid;

/**
 * AC02-C: aanvraag intrekken vanuit /account/applications.
 *
 * - Herhaald intrekken heeft geen extra effect: een al ingetrokken aanvraag
 *   wordt niet opnieuw gewijzigd (deletedAt blijft het eerste tijdstip).
 * - Intrekken en accepteren/afwijzen (OR06) vergrendelen in dezelfde volgorde:
 *   eerst het project, dan de aanvraag. Wie als tweede binnenkomt ziet dus de
 *   status die de eerste heeft vastgelegd. Een gelijktijdig geaccepteerde
 *   aanvraag wordt daardoor nooit alsnog stilzwijgend ingetrokken.
 */
final class ApplicationWithdrawalService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ProjectParticipantUpdateRoleHandler $reviewWorkflow,
    ) {}

    /**
     * Mag de aanvrager deze aanvraag (op dit moment) intrekken? Alleen voor weergave;
     * withdraw() controleert opnieuw binnen de vergrendelde transactie.
     */
    public function canWithdraw(ProjectApplication $application): bool
    {
        return $application->getDeletedAt() === null
            && $application->getParticipant() === null
            && $this->reviewWorkflow->isPending($application);
    }

    public function withdraw(string $applicationId, Profile $profile): WithdrawResult
    {
        if (!Ulid::isValid($applicationId)) {
            return WithdrawResult::NOT_FOUND;
        }

        return $this->em->wrapInTransaction(function () use ($applicationId, $profile): WithdrawResult {
            $application = $this->em->find(ProjectApplication::class, Ulid::fromString($applicationId));

            if (!$application instanceof ProjectApplication) {
                return WithdrawResult::NOT_FOUND;
            }

            // Eerst eigenaarschap: een ander profiel krijgt geen informatie over de staat van de aanvraag.
            if (!$this->isOwner($application, $profile)) {
                return WithdrawResult::FORBIDDEN;
            }

            $project = $application->getProject();
            if ($project !== null) {
                // Zelfde lockvolgorde als acceptApplication()/rejectApplication(): project, dan aanvraag.
                $this->em->lock($project, LockMode::PESSIMISTIC_WRITE);
            }
            // Verse, vergrendelde stand ophalen: een gelijktijdige acceptatie is hierna zichtbaar.
            $this->em->refresh($application, LockMode::PESSIMISTIC_WRITE);

            if ($application->getDeletedAt() !== null) {
                return WithdrawResult::ALREADY_WITHDRAWN;
            }

            if (!$this->canWithdraw($application)) {
                return WithdrawResult::ALREADY_PROCESSED;
            }

            $application->softDelete();

            // De flush gebeurt door wrapInTransaction.
            return WithdrawResult::WITHDRAWN;
        });
    }

    private function isOwner(ProjectApplication $application, Profile $profile): bool
    {
        $owner = $application->getProfile();

        return $owner !== null && $owner->getId()->equals($profile->getId());
    }
}
