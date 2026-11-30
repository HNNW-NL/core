<?php

namespace App\Tests\Repository\Project;

use App\Entity\Account\Account;
use App\Entity\Account\Profile;
use App\Entity\Org\Organisation;
use App\Module\Org\Service\ProjectManagementAccess;
use App\Repository\Project\ProjectRepository;
use App\Security\CurrentAccountProvider;
use App\Twig\Components\Org\ProjectsView;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Result;
use Doctrine\DBAL\Types\Type;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Bundle\SecurityBundle\Security;

final class OrganisationProjectOverviewTest extends TestCase
{
    private ProjectRepository $repository;
    private Connection $connection;

    protected function setUp(): void
    {
        if (!Type::hasType(UlidType::NAME)) {
            Type::addType(UlidType::NAME, UlidType::class);
        }

        $config = ORMSetup::createAttributeMetadataConfiguration([__DIR__.'/../../../src/Entity'], true);
        $config->enableNativeLazyObjects(true);
        $this->connection = $this->createMock(Connection::class);
        $this->connection->method('getDatabasePlatform')->willReturn(new PostgreSQLPlatform());
        $this->connection->method('quote')->willReturnCallback(
            static fn (string $value): string => "'" . str_replace("'", "''", $value) . "'",
        );
        $manager = new EntityManager($this->connection, $config);
        $registry = $this->createStub(ManagerRegistry::class);
        $registry->method('getManagerForClass')->willReturn($manager);
        $this->repository = new ProjectRepository($registry);
    }

    public function testAnonymousAccountHasEmptyScope(): void
    {
        $this->connection->expects(self::never())->method('executeQuery');
        $query = $this->repository->organisationOverviewQuery('', [], null);

        self::assertStringContainsString('1 = 0', $query->getQuery()->getSQL());
    }

    public function testProjectLeaderSearchIsRestrictedToAssignedProjects(): void
    {
        $this->connection->expects(self::never())->method('executeQuery');
        $account = (new Account())->setProfile(new Profile());
        $query = $this->repository->organisationOverviewQuery('', [], $account);
        $sql = $query->getQuery()->getSQL();

        self::assertStringContainsString('EXISTS', $sql);
        self::assertMatchesRegularExpression('/project_id = [a-z0-9_]+\.id/', $sql);
        self::assertStringContainsString('leftAt IS NULL', $query->getDQL());
        self::assertStringNotContainsString('project.ownerAccount =', $query->getDQL());
        $filtered = $this->repository->organisationOverviewQuery('50%_!', [], $account);
        self::assertStringContainsString('EXISTS', $filtered->getDQL());
        self::assertSame('%50!%!_!!%', $filtered->getParameter('title')->getValue());
    }

    public function testOwnerScopeKeepsBothAccountAndOrganisationConditions(): void
    {
        $this->connection->expects(self::never())->method('executeQuery');
        $organisation = new Organisation();
        $query = $this->repository->organisationOverviewQuery('', [$organisation], new Account());

        self::assertStringContainsString('project.ownerAccount = :account AND organisation.id IN (:organisationIds)', $query->getDQL());
        self::assertSame([$organisation->getId()->toRfc4122()], $query->getParameter('organisationIds')->getValue());
    }

    public function testMalformedFiltersProduceAnEmptyPageWithoutQueryingTheDatabase(): void
    {
        $this->connection->expects(self::never())->method('executeQuery');
        $security = $this->createStub(Security::class);
        $view = new ProjectsView(
            $this->repository,
            new ProjectManagementAccess($security, $this->repository),
            new CurrentAccountProvider($security),
        );
        $view->query = "project\0name";
        $view->page = PHP_INT_MAX;

        self::assertSame([], $view->getProjects());
        self::assertSame(0, $view->getProjectAmount());
        self::assertSame(1, $view->getSafePage());

        $view->query = '';
        $view->status = "\xFF";

        self::assertSame([], $view->getProjects());
        self::assertSame(0, $view->getPageCount());
    }

    public function testEmptyPageUsesDeterministicDatabasePagination(): void
    {
        $result = $this->createStub(Result::class);
        $result->method('fetchAllAssociative')->willReturn([]);
        $this->connection->expects(self::once())->method('executeQuery')->willReturnCallback(
            static function (string $sql) use ($result): Result {
                self::assertMatchesRegularExpression(
                    '/ORDER BY ([a-z0-9_]+)\.title ASC, \1\.id ASC LIMIT 16 OFFSET 16$/',
                    $sql,
                );
                self::assertStringContainsString('project_applications', $sql);

                return $result;
            },
        );
        $query = $this->repository->organisationOverviewQuery('', [], null);

        self::assertSame([], $this->repository->findOrganisationOverviewPage($query, 16, 16));
    }
}
