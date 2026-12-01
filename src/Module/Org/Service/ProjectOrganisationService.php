<?php

declare(strict_types=1);

namespace App\Module\Org\Service;

use App\Entity\Account\Account;
use App\Security\Permission;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

final readonly class ProjectOrganisationService
{
    public function __construct(
        private AuthorizationCheckerInterface $authorization,
    ) {}

    public function accessibleOrganisations(Account $account): array
    {
        $organisations = [];

        foreach ($account->getOrgMemberships() as $membership) {
            $organisation = $membership->getOrganisation();

            if (
                $organisation !== null
                && $organisation->getDeletedAt() === null
                && $this->authorization->isGranted(
                    Permission::ORG_MANAGE_PROJECTS->name,
                    $organisation
                )
            ) {
                $organisations[(string) $organisation->getId()] = $organisation;
            }
        }

        foreach ($account->getOwnedOrganisations() as $organisation) {
            if (
                $organisation->getDeletedAt() === null
                && $this->authorization->isGranted(
                    Permission::ORG_MANAGE_PROJECTS->name,
                    $organisation
                )
            ) {
                $organisations[(string) $organisation->getId()] = $organisation;
            }
        }

        return array_values($organisations);
    }
}
