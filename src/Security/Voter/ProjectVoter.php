<?php

namespace App\Security\Voter;

use App\Entity\Account\Account;
use App\Entity\Project\Project;
use App\Entity\Project\ProjectRole;
use App\Repository\Project\ProjectParticipantRepository;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

class ProjectVoter extends Voter
{
    public const VIEW = 'PROJECT_VIEW';
    public const EDIT = 'PROJECT_EDIT';
    public const DELETE = 'PROJECT_DELETE';

    public function __construct(
        private readonly ProjectParticipantRepository $participantRepository
    ) {
    }

    protected function supports(
        string $attribute,
        mixed $subject
    ): bool {
        return $subject instanceof Project
            && in_array($attribute, [
                self::VIEW,
                self::EDIT,
                self::DELETE,
            ], true);
    }

    protected function voteOnAttribute(
        string $attribute,
        mixed $subject,
        TokenInterface $token,
        ?Vote $vote = null
    ): bool {

        // 1. Controleer of de gebruiker is ingelogd.
        $user = $token->getUser();

        if (!$user instanceof Account) {
            return false;
        }

        /** @var Project $project */
        $project = $subject;

        // 2. Controleer of de gebruiker een profiel heeft.
        $profile = $user->getProfile();

        if ($profile === null) {
            return false;
        }

        // 3. Controleer of de gebruiker actief deelneemt
        // aan dit specifieke project.
        $participant = $this->participantRepository
            ->findActiveParticipant($project, $profile);

        if ($participant === null) {
            return false;
        }

        // 4. De eigenaar heeft volledige projectrechten,
        // maar alleen zolang deze actief deelneemt.
        if ($project->getOwnerAccount() === $user) {
            return true;
        }

        // 5. Haal de projectrol van de gebruiker op.
        $role = $participant->getRole();

        if ($role === null) {
            return false;
        }

        // 6. Controleer de rechten van de projectrol.
        return match ($attribute) {

            self::VIEW =>
                $role->hasPermission(
                    ProjectRole::PERMISSION_VIEW
                ),

            self::EDIT =>
                $role->hasPermission(
                    ProjectRole::PERMISSION_EDIT
                ),

            self::DELETE =>
                $role->hasPermission(
                    ProjectRole::PERMISSION_DELETE
                ),

            default => false,
        };
    }
}
