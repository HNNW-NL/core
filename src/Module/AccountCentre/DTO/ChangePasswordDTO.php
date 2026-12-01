<?php

namespace App\Module\AccountCentre\DTO;

/**
 * Gegevens uit het formulier "Wachtwoord wijzigen" op /account/settings (AC10).
 */
final readonly class ChangePasswordDTO
{
    public function __construct(
        #[\SensitiveParameter]
        public string $currentPassword,
        #[\SensitiveParameter]
        public string $newPassword,
        #[\SensitiveParameter]
        public string $confirmPassword,
    ) {
    }
}