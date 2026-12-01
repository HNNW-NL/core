<?php

namespace App\Security\Voter;

use App\Entity\Account\Account;
use App\Entity\Project\Project;
use App\Security\ProjectPermission;
use App\Repository\Project\ProjectParticipantRepository;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

class ProjectVoter extends Voter
{
    public const VIEW = 'PROJECT_VIEW';
    public const VIEW_PARTICIPANTS = 'PROJECT_VIEW_PARTICIPANTS';
    public const EDIT = 'PROJECT_EDIT';
    public const DELETE = 'PROJECT_DELETE';

    public function __construct(
        private readonly ProjectParticipantRepository $participantRepository
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $subject instanceof Project
            && in_array($attribute, [
                self::VIEW,
                self::VIEW_PARTICIPANTS,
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
        $user = $token->getUser();

        if (!$user instanceof Account) {
            return false;
        }

        /** @var Project $project */
        $project = $subject;

        /*
         * De eigenaar van het project heeft volledige toegang
         * tot zijn eigen project.
         */
        if ($project->getOwnerAccount() === $user) {
            return true;
        }

        /*
         * Voor object-level permissions hebben we het profiel
         * van de ingelogde gebruiker nodig.
         */
        $profile = $user->getProfile();

        if ($profile === null) {
            return false;
        }

        /*
         * OBJECT-LEVEL CHECK
         *
         * Controleer of deze gebruiker daadwerkelijk een actieve
         * participant is van DIT specifieke project.
         */
        $participant = $this->participantRepository
            ->findActiveParticipant($project, $profile);

        if ($participant === null) {
            return false;
        }

        /*
         * Een participant zonder projectrol heeft geen
         * projectrechten.
         */
        $role = $participant->getRole();

        if ($role === null) {
            return false;
        }

        /*
         * Controleer de permissionsMask van de rol
         * binnen dit specifieke project.
         */
        return match ($attribute) {
            self::VIEW =>
                ProjectPermission::VIEW->in($role->getPermissionsMask()),

            self::VIEW_PARTICIPANTS =>
                ProjectPermission::VIEW->in($role->getPermissionsMask()),

            self::EDIT =>
                ProjectPermission::EDIT->in($role->getPermissionsMask()),

            self::DELETE =>
                ProjectPermission::DELETE->in($role->getPermissionsMask()),

            default => false,
        };
    }
}