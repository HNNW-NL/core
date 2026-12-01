<?php

namespace App\Module\Admin\DTO;

use App\Entity\Account\Account;
use Symfony\Component\Validator\Constraints as Assert;

class CreateNotificationDTO
{
    public const MAX_MESSAGE_LENGTH = 5000;

    public const ALLOWED_TYPES = [
        'info',
        'warning',
        'success',
    ];

   #[Assert\NotNull]
   public ?Account $account  = null;


   #[Assert\NotBlank]
   #[Assert\Length(
        max: 255,
        maxMessage: 'De titel mag maximaal {{ limit }} tekens lang zijn',
    )]
   public string $title  = '';

    #[Assert\NotBlank]
    #[Assert\Length(
        max: 50,
        maxMessage: 'Het type mag maximaal {{ limit }} tekens lang zijn',
    )]
    #[Assert\Choice(choices: self::ALLOWED_TYPES)]
    public string $type = '';

   #[Assert\NotBlank]
    #[Assert\Length(max: self::MAX_MESSAGE_LENGTH)]
    public string $message = '';


}