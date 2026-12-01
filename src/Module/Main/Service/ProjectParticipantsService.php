<?php

namespace App\Module\Main\Service;

use App\Entity\Project\Project;
use App\Module\Main\DTO\ProjectParticipantsOverview;

final class ProjectParticipantsService
{
    public function overview(Project $project): ProjectParticipantsOverview
    {
        $participants = [];

        foreach ($project->getParticipants() as $participant) {
            if (
                $participant->getJoinedAt() === null
                || $participant->getJoinedAt() > new \DateTimeImmutable()
                || $participant->getLeftAt() !== null
                || !in_array(
                    strtolower($participant->getStatus()?->getName() ?? ''),
                    ['active', 'actief'],
                    true
                )
                || $participant->getProfile() === null
                || $participant->getProfile()->getDeletedAt() !== null
            ) {
                continue;
            }

            $participants[] = $participant;
        }

        return new ProjectParticipantsOverview($project, $participants);
    }
}
