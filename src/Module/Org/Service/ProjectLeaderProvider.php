<?php

namespace App\Module\Org\Service;

use App\Entity\Account\Account;
use App\Entity\Org\Organisation;
use App\Security\Permission;

final class ProjectLeaderProvider
{
    /**
     * @return list<Account>
     */
    public function findEligibleLeaders(Organisation $organisation): array
    {
        $leaders = [];

        foreach ($organisation->getOrgMembers() as $member) {
            $account = $member->getAccount();
            $role = $member->getOrgRole();

            if ($account === null || $role === null) {
                continue;
            }

            if ($account->getDeletedAt() !== null) {
                continue;
            }

            $status = $account->getStatus();

            if (
                $status === null ||
                $status->getScope() !== 'account' ||
                $status->getName() !== 'active'
            ) {
                continue;
            }

            if ($role->getOrganisation() !== $organisation) {
                continue;
            }

            if (!Permission::ORG_MANAGE_PROJECTS->in(
                $role->getPermissionsMask()
            )) {
                continue;
            }

            $leaders[$account->getId()->toBase32()] = $account;
        }

        return array_values($leaders);
    }

    public function findEligibleLeader(
        Organisation $organisation,
        string $accountId,
    ): ?Account {
        foreach ($this->findEligibleLeaders($organisation) as $account) {
            if ($account->getId()->toBase32() === $accountId) {
                return $account;
            }
        }

        return null;
    }
}
