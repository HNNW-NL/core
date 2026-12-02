<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\Account\Account;
use App\Entity\Account\Profile;
use App\Enum\ProfileVisibilityPermission;
use App\Enum\VisibilityLevel;

final class ProfileVisibility
{
    public static function isOwner(Profile $profile, ?Account $viewer): bool
    {
        $account = $profile->getAccount();

        return $account !== null
            && $viewer !== null
            && $viewer->getDeletedAt() === null
            && $viewer->getId()->equals($account->getId());
    }

    public static function canView(Profile $profile, ?Account $viewer): bool
    {
        $account = $profile->getAccount();

        if (
            $profile->getDeletedAt() !== null
            || $account === null
            || $account->getDeletedAt() !== null
        ) {
            return false;
        }

        return self::isOwner($profile, $viewer)
            || $account->getSetting()?->getProfileVisibility() === 'public';
    }

    public static function canViewSection(
        Profile $profile,
        ?Account $viewer,
        ?ProfileVisibilityPermission $section,
    ): bool {
        if (!self::canView($profile, $viewer)) {
            return false;
        }

        if (self::isOwner($profile, $viewer)) {
            return true;
        }

        $settings = $profile->getAccount()?->getSetting();

        if ($section === null) {
            return $settings?->getProfileVisibility() === 'public';
        }

        return $settings?->getSectionVisibility($section)
            === VisibilityLevel::PUBLIC;
    }
}
