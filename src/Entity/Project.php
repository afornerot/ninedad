<?php

namespace App\Entity;

use App\Repository\ProjectRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use SortDirection;

#[ORM\Entity(repositoryClass: ProjectRepository::class)]
#[ORM\HasLifecycleCallbacks]
class Project
{
    public const DRAFT = 'Brouillon';
    public const TOVOTE = 'A Voter';
    public const VOTED = 'Voté';
    public const ARCHIVED = 'Archivé';
    public const NATURE_COLLECTIVE = 'Collective';
    public const NATURE_STRATEGIC = 'Stratégique';
    public const NATURE_TACTICAL = 'Tactique';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    private ?string $title = null;

    #[ORM\Column(type: \Doctrine\DBAL\Types\Types::TEXT)]
    private string $summary;

    #[ORM\Column(type: \Doctrine\DBAL\Types\Types::TEXT, nullable: true)]
    private ?string $description = null;

    #[ORM\Column(type: \Doctrine\DBAL\Types\Types::STRING, length: 20)]
    private string $nature;

    #[ORM\Column(type: \Doctrine\DBAL\Types\Types::BOOLEAN, nullable: false)]
    private bool $open;

    #[ORM\Column]
    private string $status;

    #[ORM\Column(type: \Doctrine\DBAL\Types\Types::DATETIME_MUTABLE, nullable: true)]
    private ?\DateTimeInterface $dueDate = null;

    #[ORM\Column(type: \Doctrine\DBAL\Types\Types::DATETIME_MUTABLE, nullable: true)]
    private ?\DateTimeInterface $voteDate = null;

    #[ORM\Column(type: \Doctrine\DBAL\Types\Types::INTEGER)]
    private int $nbVoteWhite = 0;

    #[ORM\Column(type: \Doctrine\DBAL\Types\Types::INTEGER)]
    private int $nbVoteNull = 0;

    #[ORM\Column(type: \Doctrine\DBAL\Types\Types::TEXT, nullable: true)]
    private ?string $resultVote = null;

    /**
     * @var Collection<int, User>
     */
    #[ORM\ManyToMany(targetEntity: User::class, mappedBy: 'projects')]
    private Collection $users;

    /**
     * @var Collection<int, ProjectTimeline>
     */
    #[ORM\OneToMany(mappedBy: 'project', targetEntity: ProjectTimeline::class, cascade: ['remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['createdAt' => SortDirection::Descending])]
    private Collection $timelines;

    /**
     * @var Collection<int, ProjectOption>
     */
    #[ORM\OneToMany(mappedBy: 'project', targetEntity: ProjectOption::class, cascade: ['remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['title' => SortDirection::Ascending])]
    private Collection $options;

    public function __construct()
    {
        $this->users = new ArrayCollection();
        $this->timelines = new ArrayCollection();
        $this->options = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTitle(): ?string
    {
        return $this->title;
    }

    public function setTitle(string $title): static
    {
        $this->title = $title;

        return $this;
    }

    public function getSummary(): string
    {
        return $this->summary;
    }

    public function setSummary(string $summary): static
    {
        $this->summary = $summary;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;

        return $this;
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

    public function isOpen(): bool
    {
        return $this->open;
    }

    public function setOpen(bool $open): static
    {
        $this->open = $open;

        return $this;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function setStatus(string $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getDueDate(): ?\DateTimeInterface
    {
        return $this->dueDate;
    }

    public function setDueDate(?\DateTimeInterface $dueDate): static
    {
        $this->dueDate = $dueDate;

        return $this;
    }

    public function getVoteDate(): ?\DateTimeInterface
    {
        return $this->voteDate;
    }

    public function setVoteDate(?\DateTimeInterface $voteDate): static
    {
        $this->voteDate = $voteDate;

        return $this;
    }

    public function getNbVoteWhite(): int
    {
        return $this->nbVoteWhite;
    }

    public function setNbVoteWhite(int $nbVoteWhite): self
    {
        $this->nbVoteWhite = $nbVoteWhite;

        return $this;
    }

    public function getNbVoteNull(): int
    {
        return $this->nbVoteNull;
    }

    public function setNbVoteNull(int $nbVoteNull): self
    {
        $this->nbVoteNull = $nbVoteNull;

        return $this;
    }

    public function getResultVote(): ?string
    {
        return $this->resultVote;
    }

    public function setResultVote(?string $resultVote): self
    {
        $this->resultVote = $resultVote;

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
            $user->addProject($this);
        }

        return $this;
    }

    public function removeUser(User $user): static
    {
        if ($this->users->removeElement($user)) {
            $user->removeProject($this);
        }

        return $this;
    }

    /**
     * @return \Doctrine\Common\Collections\Collection<int, \App\Entity\ProjectTimeline>
     */
    public function getTimelines(): Collection
    {
        return $this->timelines;
    }

    /**
     * @return \Doctrine\Common\Collections\Collection<int, \App\Entity\ProjectOption>
     */
    public function getOptions(): Collection
    {
        return $this->options;
    }

    public function addOption(ProjectOption $option): self
    {
        if (!$this->options->contains($option)) {
            $this->options->add($option);
            $option->setProject($this);
        }

        return $this;
    }

    public function removeOption(ProjectOption $option): self
    {
        $this->options->removeElement($option);

        return $this;
    }
}
