<?php

declare(strict_types=1);

namespace App\Module\Admin\Service;

use App\Entity\Account\Account;
use App\Entity\Account\Notification;
use App\Module\Admin\DTO\CreateNotificationDTO;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

final class AdminNotificationService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly AuthorizationCheckerInterface $authorization,
    ) {
    }

    public function create(
        CreateNotificationDTO $data,
        Account $sender
    ): Notification {
        foreach ([
            'ROLE_ADMIN',
            'ADMIN_VIEW_DASHBOARD',
            'ADMIN_MANAGE_ACCOUNTS',
        ] as $permission) {
            if (!$this->authorization->isGranted($permission)) {
                throw new AccessDeniedException();
            }
        }

        if (
            $data->account === null
            || $data->account->getDeletedAt() !== null
        ) {
            throw new \InvalidArgumentException(
                'De geselecteerde ontvanger is niet beschikbaar.'
            );
        }

        $title = trim($data->title);
        $type = trim($data->type);
        $message = trim($data->message);

        if (
            $title === ''
            || mb_strlen($title) > 255
            || $type === ''
            || mb_strlen($type) > 50
            || $message === ''
        ) {
            throw new \InvalidArgumentException(
                'Controleer de titel, het type en het bericht.'
            );
        }

        $notification = (new Notification())
            ->setAccount($data->account)
            ->setSenderAccount($sender)
            ->setTitle($title)
            ->setType($type)
            ->setMessage($message);

        $this->entityManager->persist($notification);
        $this->entityManager->flush();

        return $notification;
    }
}
