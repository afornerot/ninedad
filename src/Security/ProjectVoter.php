<?php

namespace App\Security;

use App\Entity\Electorate;
use App\Entity\Project;
use App\Entity\User;
use App\Repository\ElectorateRepository;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

class ProjectVoter extends Voter
{
    public function __construct(
        private readonly ElectorateRepository $electorateRepository,
    ) {
    }

    // Les actions que ce voter supporte
    public const VIEW = 'VIEW';
    public const SUBMIT = 'SUBMIT';
    public const UPDATE = 'UPDATE';
    public const DELETE = 'DELETE';
    public const MOVEDRAFT = 'MOVEDRAFT';
    public const MOVEREADY = 'MOVEREADY';
    public const MOVEVOTING = 'MOVEVOTING';
    public const MOVEVOTED = 'MOVEVOTED';
    public const MOVEARCHIVED = 'MOVEARCHIVED';
    public const CANVOTE = 'CANVOTE';
    public const CANVOLUNTEER = 'CANVOLUNTEER';
    public const VALIDATETRUSTEES = 'VALIDATETRUSTEES';
    public const TOME = 'TOME';
    public const CANSUBSCRIBE = 'CANSUBSCRIBE';

    protected function supports(string $attribute, $subject): bool
    {
        $attributes = [self::VIEW, self::SUBMIT, self::UPDATE, self::DELETE, self::MOVEDRAFT, self::MOVEREADY, self::MOVEVOTING, self::MOVEVOTED, self::MOVEARCHIVED, self::CANVOTE, self::CANVOLUNTEER, self::VALIDATETRUSTEES, self::TOME, self::CANSUBSCRIBE];

        return in_array($attribute, $attributes) && $subject instanceof Project;
    }

    /**
     * Un utilisateur est électeur d'un projet s'il est membre du groupe de la nature du vote.
     */
    private function getElectorate(Project $project): ?Electorate
    {
        return $this->electorateRepository->findOneBy(['nature' => $project->getNature()]);
    }

    private function inElectorate(Project $project, User $user): bool
    {
        $electorate = $this->getElectorate($project);

        return null !== $electorate && $electorate->getUsers()->contains($user);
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

    /**
     * Brouillon -> Prêt : publie la proposition et crée l'élection Belenios.
     * Exige que la date de début et la durée du vote soient renseignées.
     */
    private function canMoveReady(Project $project, User $user): bool
    {
        $hasUser = $user->hasRole('ROLE_ADMIN') || $user->hasRole('ROLE_MASTER') || $project->getUsers()->contains($user);
        $hasStatus = Project::DRAFT === $project->getStatus();
        $hasDates = null !== $project->getDueDate() && null !== $project->getVoteDuration();

        return $hasUser && $hasStatus && $hasDates;
    }

    /**
     * Prêt -> Vote en cours : ouvre l'urne (admin/master).
     */
    private function canMoveVoting(Project $project, User $user): bool
    {
        $hasMaster = $user->hasRole('ROLE_ADMIN') || $user->hasRole('ROLE_MASTER');
        $hasStatus = Project::READY === $project->getStatus();

        return $hasMaster && $hasStatus;
    }

    /**
     * Vote en cours -> Voté : clôture + import du résultat (admin/master).
     */
    private function canMoveVoted(Project $project, User $user): bool
    {
        $hasMaster = $user->hasRole('ROLE_ADMIN') || $user->hasRole('ROLE_MASTER');
        $hasStatus = Project::VOTING === $project->getStatus();

        return $hasMaster && $hasStatus;
    }

    /**
     * Prêt -> Brouillon : retour arrière avant ouverture de l'urne.
     */
    private function canMoveDraft(Project $project, User $user): bool
    {
        $hasUser = $user->hasRole('ROLE_ADMIN') || $user->hasRole('ROLE_MASTER') || $project->getUsers()->contains($user);
        $hasStatus = Project::READY === $project->getStatus();

        return $hasUser && $hasStatus;
    }

    /**
     * Voté -> Archivé (admin/master).
     */
    private function canMoveArchived(Project $project, User $user): bool
    {
        $hasUser = $user->hasRole('ROLE_ADMIN') || $user->hasRole('ROLE_MASTER');
        $hasStatus = Project::VOTED === $project->getStatus();

        return $hasUser && $hasStatus;
    }

    /**
     * Peut voter : urne ouverte et utilisateur dans l'électorat (groupe de la nature).
     */
    private function canVote(Project $project, User $user): bool
    {
        return Project::VOTING === $project->getStatus() && $this->inElectorate($project, $user);
    }

    /**
     * Peut se déclarer trustee volontaire : statut Prêt, recrutement non clos, électeur, pas
     * déjà volontaire, et nombre requis pas encore atteint.
     */
    private function canVolunteer(Project $project, User $user): bool
    {
        $electorate = $this->getElectorate($project);

        // Volontariat libre (pas de plafond) tant que la liste n'est pas validée.
        return Project::READY === $project->getStatus()
            && !$project->isTrusteesLocked()
            && null !== $electorate
            && $electorate->getUsers()->contains($user)
            && !$project->getTrusteeVolunteers()->contains($user);
    }

    /**
     * Un admin/master valide manuellement la liste des trustees (au moins N volontaires et
     * strictement plus que le quorum, pour tolérer une perte de clé).
     */
    private function canValidateTrustees(Project $project, User $user): bool
    {
        $electorate = $this->getElectorate($project);
        if (null === $electorate) {
            return false;
        }
        $master = $user->hasRole('ROLE_ADMIN') || $user->hasRole('ROLE_MASTER');
        $count = $project->getTrusteeVolunteers()->count();
        $min = max($electorate->getTrusteeCount(), $electorate->getQuorum() + 1);

        return $master
            && Project::READY === $project->getStatus()
            && !$project->isTrusteesLocked()
            && $count >= $min;
    }

    private function toMe(Project $project, User $user): bool
    {
        return $project->getUsers()->contains($user);
    }

    private function canSubscribe(Project $project, User $user): bool
    {
        return $project->isOpen() && !$project->getUsers()->contains($user);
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
            self::MOVEREADY => $this->canMoveReady($project, $user),
            self::MOVEVOTING => $this->canMoveVoting($project, $user),
            self::MOVEVOTED => $this->canMoveVoted($project, $user),
            self::MOVEARCHIVED => $this->canMoveArchived($project, $user),
            self::CANVOTE => $this->canVote($project, $user),
            self::CANVOLUNTEER => $this->canVolunteer($project, $user),
            self::VALIDATETRUSTEES => $this->canValidateTrustees($project, $user),
            self::TOME => $this->toMe($project, $user),
            self::CANSUBSCRIBE => $this->canSubscribe($project, $user),
            default => false,
        };
    }
}
