<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\Account\Account;
use App\Entity\Account\Profile;
use App\Security\ProfileVisibility;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

final class ProfileVoter extends Voter
{
    public const VIEW = 'PROFILE_VIEW';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $attribute === self::VIEW
            && $subject instanceof Profile;
    }

    protected function voteOnAttribute(
        string $attribute,
        mixed $subject,
        TokenInterface $token,
        ?Vote $vote = null,
    ): bool {
        $viewer = $token->getUser();

        return ProfileVisibility::canView(
            $subject,
            $viewer instanceof Account ? $viewer : null,
        );
    }
}
