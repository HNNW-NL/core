<?php

namespace App\Tests\Security;

use App\Entity\Account\Account;
use App\Security\AccountUserProvider;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;

final class AccountUserProviderTest extends TestCase
{
    public function testLoadsAccountByUsername(): void
    {
        $account = (new Account())
            ->setUsername('MichaelHNNWTest')
            ->setEmail('michael@hnnw.nl');
        $repository = $this->createMock(EntityRepository::class);
        $repository->expects(self::once())
            ->method('findOneBy')
            ->with(['username' => 'MichaelHNNWTest'])
            ->willReturn($account);

        $provider = new AccountUserProvider($this->entityManagerWithRepository($repository));

        self::assertSame($account, $provider->loadUserByIdentifier('MichaelHNNWTest'));
    }

    public function testLoadsAccountByEmail(): void
    {
        $account = (new Account())
            ->setUsername('MichaelHNNWTest')
            ->setEmail('michael@hnnw.nl');
        $repository = $this->createMock(EntityRepository::class);
        $repository->expects(self::exactly(2))
            ->method('findOneBy')
            ->willReturnCallback(
                static fn (array $criteria) =>
                    $criteria === ['email' => 'michael@hnnw.nl']
                        ? $account
                        : null
            );

        $provider = new AccountUserProvider($this->entityManagerWithRepository($repository));

        self::assertSame($account, $provider->loadUserByIdentifier('michael@hnnw.nl'));
    }

    private function entityManagerWithRepository(EntityRepository $repository): EntityManagerInterface
    {
        $registry = $this->createMock(EntityManagerInterface::class);
        $registry->expects(self::once())
            ->method('getRepository')
            ->with(Account::class)
            ->willReturn($repository);

        return $registry;
    }
}
