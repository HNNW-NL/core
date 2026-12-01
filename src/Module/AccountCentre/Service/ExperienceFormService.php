<?php

declare(strict_types=1);

namespace App\Module\AccountCentre\Service;

use App\Entity\Account\Profile;
use App\Entity\Account\ProfileExperience;
use App\Module\AccountCentre\DTO\ExperienceDTO;
use Doctrine\ORM\EntityManagerInterface;

final readonly class ExperienceFormService
{
    public function __construct(
        private EntityManagerInterface $em,
    ) {}

    public function data(ProfileExperience $experience): ExperienceDTO
    {
        $dto = new ExperienceDTO();
        $dto->jobTitle = $experience->getJobTitle();
        $dto->organisationName = $experience->getDisplayOrganisationName();
        $dto->description = $experience->getDescription();
        $dto->startDate = $experience->getStartDate();
        $dto->endDate = $experience->getEndDate();
        $dto->isCurrent = $experience->isCurrent();

        return $dto;
    }

    public function save(
        Profile $profile,
        ExperienceDTO $dto,
        ?ProfileExperience $experience = null,
    ): ?string {
        if (
            trim($dto->jobTitle ?? '') === ''
            || (
                $experience?->getOrganisation() === null
                && trim($dto->organisationName ?? '') === ''
            )
            || $dto->startDate === null
        ) {
            return 'Controleer de verplichte velden.';
        }

        $endDate = $dto->isCurrent ? null : $dto->endDate;

        if ($endDate !== null && $endDate < $dto->startDate) {
            return 'De einddatum mag niet voor de startdatum liggen.';
        }

        if ($experience === null) {
            $experience = (new ProfileExperience())
                ->setProfile($profile);

            $this->em->persist($experience);
        }

        $experience
            ->setJobTitle(trim($dto->jobTitle))
            ->setStartDate($dto->startDate)
            ->setEndDate($endDate)
            ->setIsCurrent($dto->isCurrent)
            ->setDescription(trim($dto->description ?? '') ?: null);

        // Preserve existing internal organisation relationships.
        if ($experience->getOrganisation() === null) {
            $experience->setExternalOrganisationName(
                trim($dto->organisationName)
            );
        }

        $this->em->flush();

        return null;
    }
}
