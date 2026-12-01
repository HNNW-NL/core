<?php

namespace App\Module\AccountCentre\Handler;

use App\Entity\Account\Account;
use App\Module\AccountCentre\DTO\ChangePasswordDTO;
use App\Module\AccountCentre\Service\AccountPasswordService;

final class ChangePasswordHandler
{
    public function __construct(
        private readonly AccountPasswordService $passwordService,
    ) {
    }

    /**
     * @return array<string, string> foutmeldingen per veld; leeg = gelukt
     */
    public function handle(Account $account, ChangePasswordDTO $dto): array
    {
        return $this->passwordService->changePassword($account, $dto);
    }
}