<?php

namespace App\Security;

use App\Entity\Project;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

class ProjectVoter extends Voter
{
    // Les actions que ce voter supporte
    private const EDIT = 'EDIT';
    private const VIEW = 'VIEW';
    private const DELETE = 'DELETE';
    private const MOVEDRAFT = 'MOVEDRAFT';

    protected function supports(string $attribute, $subject): bool
    {
        $attributes = [self::EDIT, self::VIEW, self::DELETE, self::MOVEDRAFT];

        return in_array($attribute, $attributes) && $subject instanceof Project;
    }

    private function canView(Project $project, User $user): bool
    {
        return true;
    }

    private function canEdit(Project $project, User $user): bool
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

    protected function voteOnAttribute(string $attribute, $project, TokenInterface $token): bool
    {
        $user = $token->getUser();
        if (!$user instanceof User) {
            return false;
        }

        return match ($attribute) {
            self::VIEW => $this->canView($project, $user),
            self::EDIT => $this->canEdit($project, $user),
            self::DELETE => $this->canDelete($project, $user),
            self::MOVEDRAFT => $this->canMoveDraft($project, $user),
            default => false,
        };
    }
}
