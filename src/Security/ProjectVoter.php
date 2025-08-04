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

    protected function supports(string $attribute, $subject): bool
    {
        $attributes = [self::VIEW, self::SUBMIT, self::UPDATE, self::DELETE, self::MOVEDRAFT, self::MOVETOVOTE];

        return in_array($attribute, $attributes) && $subject instanceof Project;
    }

    private function canView(Project $project, User $user): bool
    {
        return true;
    }

    private function canSubmit(Project $project, User $user): bool
    {
        return true;
    }

    private function canUpdate(Project $project, User $user): bool
    {
        return $user->hasRole('ROLE_ADMIN') || (Project::DRAFT === $project->getStatus() && $project->getUsers()->contains($user));
    }

    private function canDelete(Project $project, User $user): bool
    {
        return $user->hasRole('ROLE_ADMIN') || (Project::DRAFT === $project->getStatus() && $project->getUsers()->contains($user));
    }

    private function canMoveDraft(Project $project, User $user): bool
    {
        return $user->hasRole('ROLE_ADMIN') || (Project::TOVOTE === $project->getStatus() && $project->getUsers()->contains($user));
    }

    private function canMoveToVote(Project $project, User $user): bool
    {
        return $user->hasRole('ROLE_ADMIN') || (Project::DRAFT === $project->getStatus() && $project->getUsers()->contains($user));
    }

    protected function voteOnAttribute(string $attribute, $project, TokenInterface $token): bool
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
            default => false,
        };
    }
}
