<?php

namespace App\Tests\Module\Org\Controller;

use App\Entity\Account\Account;
use App\Entity\Account\Profile;
use App\Entity\Org\Organisation;
use App\Entity\Org\OrgRole;
use App\Entity\Project\ProjectRole;
use App\Security\Permission;
use App\Entity\Common\Status;
use App\Entity\Org\OrgMember;
use App\Entity\Project\Project;
use App\Entity\Project\ProjectParticipant;
use App\Kernel;
use App\Security\ProjectPermission;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Uid\Ulid;

final class CreateProjectTest extends WebTestCase
{
    private const PATH = '/org/projects/create';
    private array $owned = [];
    private ?Ulid $organisationId = null;

    private function persistFixture(EntityManagerInterface $em, object $entity): void
    {
        if (!$em->contains($entity)) {
            $this->owned[] = [$entity::class, $entity->getId()];
            $em->persist($entity);
        }
    }

    private function fixtureAccount(EntityManagerInterface $em): Account
    {
        $run = bin2hex(random_bytes(8));
        $status = [];
        foreach (['account', 'organisation', 'project', 'ProjectParticipant'] as $scope) {
            $name = $scope === 'project' ? 'draft' : 'active';
            $status[$scope] = $em->getRepository(Status::class)->findOneBy(['scope' => $scope, 'name' => $name])
                ?? (new Status())->setScope($scope)->setName($name)->setColourHex('#1098ad');
            $this->persistFixture($em, $status[$scope]);
        }
        $account = (new Account())->setUsername('or03-'.$run)->setEmail('or03-'.$run.'@example.test')->setPasswordHash('unused')->setStatus($status['account']);
        $profile = (new Profile())->setAccount($account)->setFirstName('Project')->setLastName('Reviewer')->setAvatarUrl('');
        $account->setProfile($profile);
        $organisation = (new Organisation())->setName('OR03 '.$run)->setSlug('or03-'.$run)->setOwnerAccount($account)->setStatus($status['organisation']);
        $role = (new OrgRole())->setOrganisation($organisation)->setName('Project manager '.$run)
            ->setPermissionsMask(Permission::ORG_VIEW->value | Permission::ORG_EDIT->value | Permission::ORG_MANAGE_PROJECTS->value);
        $membership = (new OrgMember())->setAccount($account)->setOrganisation($organisation)->setOrgRole($role);
        foreach ([$account, $profile, $organisation, $role, $membership] as $entity) {
            $this->persistFixture($em, $entity);
        }
        $em->flush();
        $this->organisationId = $organisation->getId();
        return $account;
    }

    protected function tearDown(): void
    {
        try {
            if ($this->owned !== []) {
                $em = self::getContainer()->get(EntityManagerInterface::class);
                $em->clear();
                $organisation = $em->find(Organisation::class, $this->organisationId);
                foreach ($em->getRepository(Project::class)->findBy(['ownerOrganisation' => $organisation]) as $project) {
                    foreach ($em->getRepository(ProjectParticipant::class)->findBy(['project' => $project]) as $participant) { $em->remove($participant); }
                    $em->flush();
                    foreach ($em->getRepository(ProjectRole::class)->findBy(['project' => $project]) as $role) { $em->remove($role); }
                    $em->flush();
                    $em->remove($project);
                    $em->flush();
                }
                foreach (array_reverse($this->owned) as [$class, $id]) {
                    if (($entity = $em->find($class, $id)) !== null) { $em->remove($entity); $em->flush(); }
                }
            }
        } finally {
            $this->owned = [];
            parent::tearDown();
        }
    }

    protected static function getKernelClass(): string
    {
        return Kernel::class;
    }

    public function testCreatesOnePrivateDraftAndAssignsProjectLead(): void
    {
        $client = self::createClient();
        $form = $this->openCreateForm($client);
        $input = $form['input'];
        $client->request('POST', self::PATH, ['create_project' => $input]);
        self::assertResponseStatusCodeSame(303);
        $editUrl = $client->getResponse()->headers->get('Location');
        self::assertStringStartsWith('/org/projects/modify/', $editUrl);
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $project = $em->getRepository(Project::class)->findOneBy(['title' => $input['name']]);
        self::assertInstanceOf(Project::class, $project);
        self::assertSame($form['organisation'], (string) $project->getOwnerOrganisation()->getId());
        self::assertSame($form['account'], (string) $project->getOwnerAccount()->getId());
        self::assertContains($project->getStatus()->getName(), ['draft', 'active']);
        self::assertNull($project->getPublishedAt());
        $participant = $em->getRepository(ProjectParticipant::class)->findOneBy(['project' => $project, 'profile' => $project->getOwnerAccount()->getProfile()]);
        self::assertInstanceOf(ProjectParticipant::class, $participant);
        self::assertTrue(ProjectPermission::EDIT->in($participant->getRole()->getPermissionsMask()));
        $page = $client->request('GET', $editUrl);
        self::assertResponseIsSuccessful();
        $client->submit($page->selectButton('Modify project')->form(['modify_project[capacity]' => '']));
        self::assertResponseStatusCodeSame(422);
        self::assertSame(10, self::getContainer()->get(EntityManagerInterface::class)->find(Project::class, $project->getId())->getCapacity());
        $page = $client->request('GET', $editUrl);
        $client->submit($page->selectButton('Modify project')->form(['modify_project[summary]' => 'Updated through the Symfony form']));
        self::assertResponseRedirects();
        self::assertSame('Updated through the Symfony form', self::getContainer()->get(EntityManagerInterface::class)->find(Project::class, $project->getId())->getSummary());
        $client->request('GET', '/org/projects');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString($input['name'], $client->getResponse()->getContent());
        $client->request('POST', self::PATH, ['create_project' => $input]);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(1, self::getContainer()->get(EntityManagerInterface::class)->getRepository(Project::class)->count(['title' => $input['name']]));
        $client->restart();
        $client->request('GET', '/projects');
        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString($input['name'], $client->getResponse()->getContent());
    }

    public function testRejectsMissingInvalidAndUnauthorisedInput(): void
    {
        $client = self::createClient();
        $form = $this->openCreateForm($client);
        $input = $form['input'];
        foreach ([['name' => '', 'summary' => '', 'description' => ''], ['description' => ''],
            ['capacity' => ''], ['capacity' => '0'], ['capacity' => '501'],
            ['ownerOrganisation' => (string) new Ulid()], ['_token' => 'invalid'],
            ['status' => 'published'], ['ownerAccount' => (string) new Ulid()]] as $invalid) {
            $client->request('POST', self::PATH, ['create_project' => array_replace($input, $invalid)]);
            self::assertResponseStatusCodeSame(422);
        }
        self::assertSame(0, self::getContainer()->get(EntityManagerInterface::class)->getRepository(Project::class)->count(['title' => $input['name']]));
        $client->restart();
        $client->request('POST', self::PATH, ['create_project' => $input]);
        self::assertResponseRedirects('/auth/login');
    }

    public function testLifecycleActionsRemainProtectedAfterFormIntegration(): void
    {
        $client = self::createClient();
        $form = $this->openCreateForm($client);
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $published = $em->getRepository(Status::class)->findOneBy(['scope' => 'project', 'name' => 'published']);
        if ($published === null) {
            $this->persistFixture($em, (new Status())->setScope('project')->setName('published')->setColourHex('#1098ad'));
            $em->flush();
        }
        $client->request('POST', self::PATH, ['create_project' => $form['input']]);
        self::assertResponseStatusCodeSame(303);
        $url = $client->getResponse()->headers->get('Location');
        $page = $client->request('GET', $url);
        $publish = $page->selectButton('published')->form();
        $client->request('POST', $url, ['intent' => 'transition', 'transition' => 'published', '_token' => 'invalid']);
        self::assertResponseStatusCodeSame(403);
        $client->submit($publish);
        self::assertResponseStatusCodeSame(303);
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $project = $em->getRepository(Project::class)->findOneBy(['title' => $form['input']['name']]);
        self::assertSame('published', $project->getStatus()->getName());
        self::assertNotNull($project->getPublishedAt());
        $page = $client->request('GET', $url);
        $token = $page->filter('input[name="_token"]')->first()->attr('value');
        $client->request('POST', $url, ['intent' => 'transition', 'transition' => 'completed', '_token' => $token]);
        self::assertResponseStatusCodeSame(303);
        $project = self::getContainer()->get(EntityManagerInterface::class)->getRepository(Project::class)->findOneBy(['title' => $form['input']['name']]);
        self::assertSame('published', $project->getStatus()->getName());
    }

    private function openCreateForm(KernelBrowser $client): array
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $account = $this->fixtureAccount($em);
        $membership = $em->getRepository(OrgMember::class)->findOneBy(['account' => $account]);
        $organisation = (string) $membership->getOrganisation()->getId();
        $client->loginUser($account);
        $page = $client->request('GET', self::PATH);
        self::assertResponseIsSuccessful();
        return ['organisation' => $organisation, 'account' => (string) $account->getId(), 'input' => [
            'ownerOrganisation' => $organisation,
            '_token' => $page->filter('input[name="create_project[_token]"]')->attr('value'),
            'name' => 'OR03 test ' . new Ulid(), 'summary' => 'Test project summary',
            'description' => 'Description for the OR03 test project.', 'visibility' => 'public', 'capacity' => '10',
        ]];
    }
}
