<?php

namespace App\Security;

use App\Entity\Project;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

class ProjectVoter extends Voter
{
    // Les actions que ce voter supporte
    public const VIEW = 'VIEW';
    public const SUBMIT = 'SUBMIT';
    public const UPDATE = 'UPDATE';
    public const DELETE = 'DELETE';
    public const MOVEDRAFT = 'MOVEDRAFT';
    public const MOVETOVOTE = 'MOVETOVOTE';
    public const MOVEVOTED = 'MOVEVOTED';
    public const MOVEARCHIVED = 'MOVEARCHIVED';
    public const TOME = 'TOME';
    public const CANSUBSCRIBE = 'CANSUBSCRIBE';

    protected function supports(string $attribute, $subject): bool
    {
        $attributes = [self::VIEW, self::SUBMIT, self::UPDATE, self::DELETE, self::MOVEDRAFT, self::MOVETOVOTE, self::MOVEVOTED, self::MOVEARCHIVED, self::TOME, self::CANSUBSCRIBE];

        return in_array($attribute, $attributes) && $subject instanceof Project;
    }

    private function canView(Project $project, User $user): bool
    {
        if (Project::DRAFT === $project->getStatus() && !$project->isOpen()) {
            $hasMaster = $user->hasRole('ROLE_ADMIN') || $user->hasRole('ROLE_MASTER');
            $hasUser = $project->getUsers()->contains($user);

            return $hasMaster || $hasUser;
        }

        return true;
    }

    private function canSubmit(Project $project, User $user): bool
    {
        return true;
    }

    private function canUpdate(Project $project, User $user): bool
    {
        $hasMaster = $user->hasRole('ROLE_ADMIN') || $user->hasRole('ROLE_MASTER');
        $hasUser = $project->getUsers()->contains($user);
        $hasStatus = Project::DRAFT === $project->getStatus();

        return $hasMaster || ($hasUser && $hasStatus);
    }

    private function canDelete(Project $project, User $user): bool
    {
        $hasMaster = $user->hasRole('ROLE_ADMIN') || $user->hasRole('ROLE_MASTER');
        $hasUser = $project->getUsers()->contains($user);
        $hasStatus = Project::DRAFT === $project->getStatus();

        return $hasMaster || ($hasUser && $hasStatus);
    }

    private function canMoveDraft(Project $project, User $user): bool
    {
        $hasUser = $user->hasRole('ROLE_ADMIN') || $user->hasRole('ROLE_MASTER') || $project->getUsers()->contains($user);
        $hasStatus = Project::TOVOTE === $project->getStatus();

        return $hasUser && $hasStatus;
    }

    private function canMoveToVote(Project $project, User $user): bool
    {
        $hasMaster = $user->hasRole('ROLE_ADMIN') || $user->hasRole('ROLE_MASTER');
        $hasUser = $project->getUsers()->contains($user);
        if (Project::VOTED === $project->getStatus()) {
            return $hasMaster;
        } elseif (Project::DRAFT === $project->getStatus()) {
            return $hasMaster || $hasUser;
        } else {
            return false;
        }
    }

    private function canMoveVoted(Project $project, User $user): bool
    {
        $hasUser = $user->hasRole('ROLE_ADMIN') || $user->hasRole('ROLE_MASTER');
        $hasStatus = Project::TOVOTE === $project->getStatus() || Project::ARCHIVED === $project->getStatus();

        return $hasUser && $hasStatus;
    }

    private function canMoveArchived(Project $project, User $user): bool
    {
        $hasUser = $user->hasRole('ROLE_ADMIN') || $user->hasRole('ROLE_MASTER');
        $hasStatus = Project::VOTED === $project->getStatus();

        return $hasUser && $hasStatus;
    }

    private function toMe(Project $project, User $user): bool
    {
        return $project->getUsers()->contains($user);
    }

    private function canSubscribe(Project $project, User $user): bool
    {
        return $project->isOpen() && !$project->getUsers()->contains($user);
    }

    protected function voteOnAttribute(string $attribute, $project, TokenInterface $token, ?\Symfony\Component\Security\Core\Authorization\Voter\Vote $vote = null): bool
    {
        $user = $token->getUser();
        if (!$user instanceof User) {
            return false;
        }

        return match ($attribute) {
            self::VIEW => $this->canView($project, $user),
            self::SUBMIT => $this->canSubmit($project, $user),
            self::UPDATE => $this->canUpdate($project, $user),
            self::DELETE => $this->canDelete($project, $user),
            self::MOVEDRAFT => $this->canMoveDraft($project, $user),
            self::MOVETOVOTE => $this->canMoveToVote($project, $user),
            self::MOVEVOTED => $this->canMoveVoted($project, $user),
            self::MOVEARCHIVED => $this->canMoveArchived($project, $user),
            self::TOME => $this->toMe($project, $user),
            self::CANSUBSCRIBE => $this->canSubscribe($project, $user),
            default => false,
        };
    }
}
