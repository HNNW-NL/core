<?php

declare(strict_types=1);

namespace App\Module\AccountCentre\Service;

use App\Entity\Account\Account;
use App\Entity\Account\AccountSetting;
use App\Entity\Account\Profile;
use App\Module\AccountCentre\DTO\ModifyAccountDTO;
use App\Module\AccountCentre\DTO\NotificationSettingsDTO;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;

final class AccountFormService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
    ) {}

    public function profileData(
        Account $account,
        Profile $profile,
    ): ModifyAccountDTO {
        $dto = new ModifyAccountDTO();
        $dto->username = $account->getUsername();
        $dto->firstName = $profile->getFirstName();
        $dto->lastName = $profile->getLastName();
        $dto->displayName = $profile->getDisplayName();
        $dto->avatarUrl = $profile->getAvatarUrl();
        $dto->location = $profile->getLocation();
        $dto->description = $profile->getDescription();

        return $dto;
    }

    public function updateProfile(
        Account $account,
        Profile $profile,
        ModifyAccountDTO $dto,
    ): bool {
        $username = trim($dto->username ?? '');

        $existing = $this->em
            ->getRepository(Account::class)
            ->findOneBy(['username' => $username]);

        if (
            $existing !== null
            && (string) $existing->getId() !== (string) $account->getId()
        ) {
            return false;
        }

        $account->setUsername($username);

        $profile
            ->setFirstName(trim($dto->firstName ?? ''))
            ->setLastName(trim($dto->lastName ?? ''))
            ->setDisplayName(trim($dto->displayName ?? '') ?: null)
            ->setAvatarUrl(trim($dto->avatarUrl ?? ''))
            ->setLocation(trim($dto->location ?? '') ?: null)
            ->setDescription(trim($dto->description ?? '') ?: null);

        try {
            $this->em->flush();
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }

    public function notificationData(
        AccountSetting $settings,
    ): NotificationSettingsDTO {
        $dto = new NotificationSettingsDTO();
        $dto->emailNotificationsEnabled =
            $settings->isEmailNotificationsEnabled() ?? true;

        return $dto;
    }

    public function updateNotifications(
        AccountSetting $settings,
        NotificationSettingsDTO $dto,
    ): void {
        $settings->setEmailNotificationsEnabled(
            $dto->emailNotificationsEnabled
        );

        $this->em->flush();
    }
}
