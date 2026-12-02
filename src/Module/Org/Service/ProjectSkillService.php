<?php

declare(strict_types=1);

namespace App\Module\Org\Service;

use App\Entity\Account\Skill;
use App\Entity\Project\Project;
use App\Entity\Project\ProjectSkill;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Ulid;

final readonly class ProjectSkillService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function availableSkills(): array
    {
        return $this->entityManager
            ->getRepository(Skill::class)
            ->findBy(['active' => true], ['name' => 'ASC']);
    }

    public function update(Project $project, mixed $submittedIds): void
    {
        $organisation = $project->getOwnerOrganisation();
        $status = strtolower(trim((string) $project->getStatus()?->getName()));

        if (
            $project->getDeletedAt() !== null
            || $organisation === null
            || $organisation->getDeletedAt() !== null
            || !in_array($status, ['draft', 'active', 'published'], true)
        ) {
            throw new \DomainException(
                'Project skills cannot be modified in the current project state.'
            );
        }

        if (!is_array($submittedIds)) {
            throw new \InvalidArgumentException('Invalid skills selection.');
        }

        $skillIds = [];

        foreach ($submittedIds as $submittedId) {
            if (!is_string($submittedId) || !Ulid::isValid($submittedId)) {
                throw new \InvalidArgumentException('Invalid skill selected.');
            }

            $id = Ulid::fromString($submittedId);
            $skillIds[$id->toBase32()] = $id;
        }

        $skills = $skillIds === []
            ? []
            : $this->entityManager
                ->getRepository(Skill::class)
                ->findBy([
                    'id' => array_values($skillIds),
                    'active' => true,
                ]);

        if (count($skills) !== count($skillIds)) {
            throw new \InvalidArgumentException(
                'One or more selected skills are invalid or inactive.'
            );
        }

        $selectedSkills = [];

        foreach ($skills as $skill) {
            $selectedSkills[$skill->getId()->toBase32()] = $skill;
        }

        foreach ($project->getSkills()->toArray() as $projectSkill) {
            $skillId = $projectSkill->getSkill()->getId()->toBase32();

            if (!isset($selectedSkills[$skillId])) {
                $project->getSkills()->removeElement($projectSkill);
                $this->entityManager->remove($projectSkill);
                continue;
            }

            unset($selectedSkills[$skillId]);
        }

        foreach ($selectedSkills as $skill) {
            $projectSkill = new ProjectSkill();
            $projectSkill->setProject($project);
            $projectSkill->setSkill($skill);

            $project->getSkills()->add($projectSkill);
            $this->entityManager->persist($projectSkill);
        }

        $this->entityManager->flush();
    }
}
