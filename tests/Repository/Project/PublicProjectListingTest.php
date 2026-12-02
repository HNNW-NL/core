<?php

declare(strict_types=1);

namespace App\Tests\Repository\Project;

use App\Repository\Project\ProjectRepository;
use App\Module\Main\Service\PublicProjectListingService;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Database integration tests for PublicProjectListingFixtures.
 *
 * Requires the existing project fixtures and their dependencies
 * to be loaded in the isolated test database.
 *
 * Uses the real Doctrine repository and listing service.
 * No repository or query results are mocked.
 */
final class PublicProjectListingTest extends KernelTestCase
{
    private ProjectRepository $repository;
    private PublicProjectListingService $listingService;

    protected function setUp(): void
    {
        parent::setUp();
        self::bootKernel();

        $this->repository = self::getContainer()->get(
            ProjectRepository::class
        );

        $this->listingService = self::getContainer()->get(
            PublicProjectListingService::class
        );

        self::assertNotNull(
            $this->repository->findOneBy([
                'slug' => 'ms04-openbaar-project-01',
            ]),
            'Load PublicProjectListingFixtures and its dependencies in the test database.'
        );
    }

    private function expectedSlugs(int $count = 21): array
    {
        return array_map(
            static fn (int $number): string =>
                sprintf('ms04-openbaar-project-%02d', $number),
            range(1, $count)
        );
    }

    public function testPublicProjectsArePaginatedWithoutDuplicates(): void
    {
        $firstPage = $this->listingService->getListing([
            'q' => 'MS04',
            'page' => '1',
        ]);

        $secondPage = $this->listingService->getListing([
            'q' => 'MS04',
            'page' => '2',
        ]);

        self::assertSame(21, $firstPage['totalProjects']);
        self::assertSame(21, $secondPage['totalProjects']);
        self::assertSame(2, $firstPage['totalPages']);
        self::assertSame(2, $secondPage['totalPages']);

        self::assertSame(1, $firstPage['currentPage']);
        self::assertSame(2, $secondPage['currentPage']);

        $firstSlugs = array_column(
            $firstPage['publicProjects'],
            'slug'
        );

        $secondSlugs = array_column(
            $secondPage['publicProjects'],
            'slug'
        );

        self::assertCount(20, $firstSlugs);
        self::assertCount(1, $secondSlugs);

        self::assertSame(
            [],
            array_values(array_intersect($firstSlugs, $secondSlugs))
        );

        self::assertEqualsCanonicalizing(
            $this->expectedSlugs(),
            array_merge($firstSlugs, $secondSlugs)
        );

        self::assertSame(
            $firstSlugs,
            array_column(
                $this->listingService->getListing([
                    'q' => 'MS04',
                    'page' => '1',
                ])['publicProjects'],
                'slug'
            )
        );
    }

    public function testDraftIsExcludedFromResultsAndCount(): void
    {
        self::assertNotNull(
            $this->repository->findOneBy([
                'slug' => 'ms04-conceptproject',
            ])
        );

        self::assertNull(
            $this->repository->findOnePublicBySlug(
                'ms04-conceptproject'
            )
        );

        self::assertSame(
            0,
            $this->repository->countPublicProjects(
                'MS04 conceptproject',
                false
            )
        );

        self::assertSame(
            [],
            $this->repository->findPaginatedPublicProjects(
                'MS04 conceptproject',
                false,
                1,
                20
            )
        );

        self::assertSame(
            21,
            $this->repository->countPublicProjects('MS04', false)
        );
    }

    public function testFullProjectCannotAcceptApplications(): void
    {
        $projects = $this->repository->findPaginatedPublicProjects(
            'MS04',
            false,
            1,
            30
        );

        $bySlug = array_column($projects, null, 'slug');

        self::assertArrayHasKey(
            'ms04-openbaar-project-21',
            $bySlug
        );

        self::assertFalse(
            (bool) $bySlug['ms04-openbaar-project-21']['canApply']
        );

        $openProjects = $this->repository
            ->findPaginatedPublicProjects(
                'MS04',
                true,
                1,
                30
            );

        self::assertSame(
            20,
            $this->repository->countPublicProjects('MS04', true)
        );

        self::assertEqualsCanonicalizing(
            $this->expectedSlugs(20),
            array_column($openProjects, 'slug')
        );

        foreach ($openProjects as $project) {
            self::assertTrue((bool) $project['canApply']);
        }
    }

    public function testPublicSelectionAndSearchCountAreConsistent(): void
    {
        $homepageProjects = array_filter(
            $this->repository->findPublicProjects(),
            static fn (array $project): bool =>
                str_starts_with($project['slug'], 'ms04-')
        );

        $searchProjects = $this->repository
            ->findPaginatedPublicProjects(
                'zoekterm samenvatting',
                true,
                1,
                30
            );

        self::assertCount(20, $homepageProjects);
        self::assertCount(20, $searchProjects);

        self::assertSame(
            count($searchProjects),
            $this->repository->countPublicProjects(
                'zoekterm samenvatting',
                true
            )
        );

        self::assertEqualsCanonicalizing(
            $this->expectedSlugs(20),
            array_column($homepageProjects, 'slug')
        );

        self::assertEqualsCanonicalizing(
            array_column($homepageProjects, 'slug'),
            array_column($searchProjects, 'slug')
        );
    }
}
