<?php

namespace App\Security;

use App\Entity\Group;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

class GroupVoter extends Voter
{
    // Les actions que ce voter supporte
    public const VIEW = 'VIEW';
    public const SUBMIT = 'SUBMIT';
    public const UPDATE = 'UPDATE';
    public const DELETE = 'DELETE';
    public const MOVETOACTIVE = 'MOVETOACTIVE';
    public const MOVETOINACTIVE = 'MOVETOINACTIVE';
    public const TOME = 'TOME';
    public const CANSUBSCRIBE = 'CANSUBSCRIBE';

    protected function supports(string $attribute, $subject): bool
    {
        $attributes = [self::VIEW, self::SUBMIT, self::UPDATE, self::DELETE, self::MOVETOACTIVE, self::MOVETOINACTIVE, self::TOME, self::CANSUBSCRIBE];

        return in_array($attribute, $attributes) && $subject instanceof Group;
    }

    private function canView(Group $group, User $user): bool
    {
        return true;
    }

    private function canSubmit(Group $group, User $user): bool
    {
        return true;
    }

    private function canUpdate(Group $group, User $user): bool
    {
        $hasMaster = $user->hasRole('ROLE_ADMIN') || $user->hasRole('ROLE_MASTER');
        $hasUser = $group->getUsers()->contains($user);
        $hasStatus = Group::ACTIVE === $group->getStatus();

        return $hasMaster || ($hasUser && $hasStatus);
    }

    private function canDelete(Group $group, User $user): bool
    {
        $hasMaster = $user->hasRole('ROLE_ADMIN') || $user->hasRole('ROLE_MASTER');
        $hasUser = $group->getUsers()->contains($user);
        $hasStatus = Group::ACTIVE === $group->getStatus();

        return $hasMaster || ($hasUser && $hasStatus);
    }

    private function canMoveToInactive(Group $group, User $user): bool
    {
        $hasUser = $user->hasRole('ROLE_ADMIN') || $user->hasRole('ROLE_MASTER') || $group->getUsers()->contains($user);
        $hasStatus = Group::ACTIVE === $group->getStatus();

        return $hasUser && $hasStatus;
    }

    private function canMoveToActive(Group $group, User $user): bool
    {
        $hasUser = $user->hasRole('ROLE_ADMIN') || $user->hasRole('ROLE_MASTER') || $group->getUsers()->contains($user);
        $hasStatus = Group::INACTIVE === $group->getStatus();

        return $hasUser && $hasStatus;
    }

    private function toMe(Group $group, User $user): bool
    {
        return $group->getUsers()->contains($user);
    }

    private function canSubscribe(Group $group, User $user): bool
    {
        return $group->isOpen() && !$group->getUsers()->contains($user);
    }

    protected function voteOnAttribute(string $attribute, $group, TokenInterface $token, ?\Symfony\Component\Security\Core\Authorization\Voter\Vote $vote = null): bool
    {
        $user = $token->getUser();
        if (!$user instanceof User) {
            return false;
        }

        return match ($attribute) {
            self::VIEW => $this->canView($group, $user),
            self::SUBMIT => $this->canSubmit($group, $user),
            self::UPDATE => $this->canUpdate($group, $user),
            self::DELETE => $this->canDelete($group, $user),
            self::MOVETOACTIVE => $this->canMoveToActive($group, $user),
            self::MOVETOINACTIVE => $this->canMoveToInactive($group, $user),
            self::TOME => $this->toMe($group, $user),
            self::CANSUBSCRIBE => $this->canSubscribe($group, $user),

            default => false,
        };
    }
}
