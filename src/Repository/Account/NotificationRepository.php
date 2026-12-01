<?php

declare(strict_types=1);

namespace App\Repository\Account;

use App\Entity\Account\Notification;
use App\Entity\Account\Account;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class NotificationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Notification::class);
    }

    public function findLatestChanged(int $limit = 100): array
    {
        return $this->findByTitleAndReceiver(limit: $limit);
    }

    public function findByTitleAndReceiver(
        ?string $title = null,
        ?string $receiver = null,
        int $limit = 10,
        ?Account $account = null,
    ): array {
        $query = $this->createQueryBuilder('n')
            ->andWhere('n.deletedAt IS NULL')
            ->orderBy('n.id', 'DESC')
            ->setMaxResults(max(1, min(100, $limit)));

        $title = trim($title ?? '');
        $receiver = trim($receiver ?? '');

        if ($title !== '') {
            $query
                ->andWhere("LOWER(n.title) LIKE :title ESCAPE '!'")
                ->setParameter(
                    'title',
                    '%' . strtr(mb_strtolower($title), [
                        '!' => '!!', '%' => '!%', '_' => '!_',
                    ]) . '%'
                );
        }

        if ($account !== null) {
            $query
                ->andWhere('n.account = :account')
                ->setParameter('account', $account);
        }

        if ($receiver !== '') {
            $query
                ->innerJoin('n.account', 'account')
                ->andWhere(
                    "(LOWER(account.username) LIKE :receiver ESCAPE '!'"
                    . " OR LOWER(account.email) LIKE :receiver ESCAPE '!')"
                )
                ->setParameter(
                    'receiver',
                    '%' . strtr(mb_strtolower($receiver), [
                        '!' => '!!', '%' => '!%', '_' => '!_',
                    ]) . '%'
                );
        }

        return $query->getQuery()->getResult();
    }
}
