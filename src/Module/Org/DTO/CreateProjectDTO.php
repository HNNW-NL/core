<?php

namespace App\Module\Org\DTO;

use App\Entity\Account\Account;
use App\Entity\Org\Organisation;
use App\Entity\Common\Status;
use Symfony\Component\Validator\Constraints as Assert;

class CreateProjectDTO
{
    #[Assert\NotBlank(message: 'Vul een projectnaam in.')]
    #[Assert\Length(max: 255, maxMessage: 'De projectnaam mag maximaal 255 tekens bevatten.')]
    public ?string $name = null;

    #[Assert\NotBlank(message: 'Vul een samenvatting in.')]
    #[Assert\Length(max: 500, maxMessage: 'De samenvatting mag maximaal 500 tekens bevatten.')]
    public ?string $summary = null;

    #[Assert\NotBlank(message: 'Vul een beschrijving in.')]
    public ?string $description = null;

    #[Assert\NotBlank(message: 'Selecteer een projectleider.')]
    #[Assert\Ulid(message: 'Selecteer een geldige projectleider.')]
    public ?string $projectLeaderId = null;

    public ?int $capacity = null;
    public ?string $visibility = null;
    public ?string $slug = null;

    #[Assert\NotNull(message: 'Vul een startdatum in.')]
    public ?\DateTimeImmutable $startDate = null;

    #[Assert\GreaterThanOrEqual(propertyPath: 'startDate', message: 'De einddatum mag niet vóór de startdatum liggen.')]
    public ?\DateTimeImmutable $endDate = null;

    public ?bool $remotePossible = null;
    public ?\DateTimeImmutable $publishedAt = null;
    public ?\DateTimeImmutable $deletedAt = null;
    public ?Account $ownerAccount = null;
    public ?Organisation $ownerOrganisation = null;
    public ?Status $status = null;
}
