<?php

namespace App\Module\AccountCentre\Service;

use App\Entity\Account\Account;
use App\Module\AccountCentre\DTO\ChangePasswordDTO;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Wachtwoord wijzigen vanuit /account/settings (AC10).
 */
final class AccountPasswordService
{
    private const MIN_LENGTH = 8;
    private const MAX_LENGTH = 4096;

    public function __construct(
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * Wijzigt het wachtwoord als alles klopt.
     *
     * @return array<string, string> foutmeldingen per veld; een lege array betekent: gelukt
     */
    public function changePassword(Account $account, ChangePasswordDTO $dto): array
    {
        $errors = $this->validate($account, $dto);

        if ($errors !== []) {
            return $errors;
        }

        $account->setPasswordHash($this->passwordHasher->hashPassword($account, $dto->newPassword));
        $this->entityManager->flush();

        return [];
    }

    /**
     * @return array<string, string>
     */
    private function validate(Account $account, ChangePasswordDTO $dto): array
    {
        $errors = [];

        if ($dto->currentPassword === '' || !$this->passwordHasher->isPasswordValid($account, $dto->currentPassword)) {
            $errors['current_password'] = 'Je huidige wachtwoord klopt niet.';
        }

        if (mb_strlen($dto->newPassword) < self::MIN_LENGTH) {
            $errors['new_password'] = 'Je nieuwe wachtwoord moet minimaal 8 tekens hebben.';
        } elseif (strlen($dto->newPassword) > self::MAX_LENGTH) {
            $errors['new_password'] = 'Je nieuwe wachtwoord is te lang.';
        } elseif ($dto->newPassword === $dto->currentPassword) {
            $errors['new_password'] = 'Kies een ander wachtwoord dan je huidige.';
        }

        if ($dto->confirmPassword !== $dto->newPassword) {
            $errors['confirm_password'] = 'De wachtwoorden komen niet overeen.';
        }

        return $errors;
    }
}