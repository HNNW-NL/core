<?php

declare(strict_types=1);

namespace App\Module\Admin\Service;

use App\Repository\Account\ProfileRepository;
use App\Repository\Org\AccountRepository;

final class AdminDashboardRecentActivity
{
    public function __construct(
        private readonly AccountRepository $accounts,
        private readonly ProfileRepository $profiles,
    ) {
    }

    public function accounts(): array
    {
        return $this->accounts->findBy(
            ['deletedAt' => null],
            ['id' => 'DESC'],
            10
        );
    }

    public function profiles(): array
    {
        return $this->profiles->findBy(
            ['deletedAt' => null],
            ['id' => 'DESC'],
            10
        );
    }
}
