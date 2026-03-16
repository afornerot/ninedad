<?php

namespace App\Security;

use App\Entity\User;
use App\Repository\GroupRepository;
use App\Repository\ProjectRepository;
use Bnine\FilesBundle\Security\AbstractFileVoter;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;

class FileVoter extends AbstractFileVoter
{
    private ProjectRepository $projectRepository;
    private GroupRepository $groupRepository;

    public function __construct(ProjectRepository $projectRepository, GroupRepository $groupRepository)
    {
        $this->projectRepository = $projectRepository;
        $this->groupRepository = $groupRepository;
    }

    protected function canView(string $domain, $id, TokenInterface $token): bool
    {
        $user = $token->getUser();
        if (!$user instanceof User) {
            return false;
        }

        return true;
    }

    protected function canEdit(string $domain, $id, TokenInterface $token): bool
    {
        $user = $token->getUser();
        if (!$user instanceof User) {
            return false;
        }
        if ($user->hasRole('ROLE_ADMIN')) {
            return true;
        }

        dump($domain);

        switch ($domain) {
            case 'project':
                $project = $this->projectRepository->find($id);
                if ($project && $project->getUsers()->contains($user)) {
                    return true;
                }
                break;

            case 'group':
                dump('group');
                $group = $this->groupRepository->find($id);
                dump($group);
                if ($group && $group->getUsers()->contains($user)) {
                    return true;
                }
                break;
        }

        return false;
    }

    protected function canDelete(string $domain, $id, TokenInterface $token): bool
    {
        $user = $token->getUser();
        if (!$user instanceof User) {
            return false;
        }
        if ($user->hasRole('ROLE_ADMIN')) {
            return true;
        }

        switch ($domain) {
            case 'project':
                $project = $this->projectRepository->find($id);
                if ($project && $project->getUsers()->contains($user)) {
                    return true;
                }
                break;
            case 'group':
                $group = $this->groupRepository->find($id);
                if ($group && $group->getUsers()->contains($user)) {
                    return true;
                }
                break;
        }

        return false;
    }
}
