<?php

namespace App\Entity;

use App\Repository\ElectorateRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Catégorie d'utilisateurs autorisés à voter, associée à une nature de vote
 * (Project::NATURE_*). Gérée par un administrateur. Distincte des groupes de travail (Group).
 */
#[ORM\Entity(repositoryClass: ElectorateRepository::class)]
#[ORM\UniqueConstraint(name: 'UNIQ_ELECTORATE_NATURE', fields: ['nature'])]
class Electorate
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(type: 'string', length: 20)]
    private string $nature;

    // Nombre minimum de trustees (N) à réunir par volontariat ; doit être > quorum (k < N).
    #[ORM\Column(type: 'integer')]
    #[Assert\GreaterThan(propertyPath: 'quorum', message: 'Le nombre de trustees (N) doit être strictement supérieur au quorum (k).')]
    private int $trusteeCount = 3;

    // Quorum de trustees (k) requis pour déchiffrer les votes de cette nature.
    #[ORM\Column(type: 'integer')]
    #[Assert\GreaterThanOrEqual(1, message: 'Le quorum doit être au moins 1.')]
    private int $quorum = 2;

    /**
     * @var Collection<int, User>
     */
    #[ORM\ManyToMany(targetEntity: User::class)]
    #[ORM\JoinTable(name: 'electorate_user')]
    private Collection $users;

    public function __construct()
    {
        $this->users = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNature(): string
    {
        return $this->nature;
    }

    public function setNature(string $nature): static
    {
        $this->nature = $nature;

        return $this;
    }

    public function getTrusteeCount(): int
    {
        return $this->trusteeCount;
    }

    public function setTrusteeCount(int $trusteeCount): static
    {
        $this->trusteeCount = $trusteeCount;

        return $this;
    }

    public function getQuorum(): int
    {
        return $this->quorum;
    }

    public function setQuorum(int $quorum): static
    {
        $this->quorum = $quorum;

        return $this;
    }

    /**
     * @return Collection<int, User>
     */
    public function getUsers(): Collection
    {
        return $this->users;
    }

    public function addUser(User $user): static
    {
        if (!$this->users->contains($user)) {
            $this->users->add($user);
        }

        return $this;
    }

    public function removeUser(User $user): static
    {
        $this->users->removeElement($user);

        return $this;
    }
}
