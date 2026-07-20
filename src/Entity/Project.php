<?php

namespace App\Entity;

use App\Repository\ProjectRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ProjectRepository::class)]
#[ORM\HasLifecycleCallbacks]
class Project
{
    public const DRAFT = 'Brouillon';
    public const READY = 'Prêt';
    public const VOTING = 'Vote en cours';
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

    #[ORM\Column(type: 'text')]
    private string $summary;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $description = null;

    #[ORM\Column(type: 'string', length: 20)]
    private string $nature;

    #[ORM\Column(type: 'boolean', nullable: false)]
    private bool $open;

    #[ORM\Column]
    private string $status;

    #[ORM\Column(type: 'datetime', nullable: true)]
    private ?\DateTimeInterface $dueDate = null;

    #[ORM\Column(type: 'datetime', nullable: true)]
    private ?\DateTimeInterface $voteDate = null;

    #[ORM\Column(type: 'integer', nullable: true)]
    private ?int $voteDuration = null;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private ?string $beleniosUuid = null;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private ?string $beleniosUrl = null;

    // Trustees volontaires (votants s'étant déclarés) ; figé une fois le nombre requis atteint.
    #[ORM\Column(type: 'boolean')]
    private bool $trusteesLocked = false;

    /**
     * @var Collection<int, User>
     */
    #[ORM\ManyToMany(targetEntity: User::class)]
    #[ORM\JoinTable(name: 'project_trustee_volunteer')]
    private Collection $trusteeVolunteers;

    #[ORM\Column(type: 'integer')]
    private int $nbVoteWhite = 0;

    #[ORM\Column(type: 'integer')]
    private int $nbVoteNull = 0;

    #[ORM\Column(type: 'text', nullable: true)]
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
    #[ORM\OrderBy(['createdAt' => 'DESC'])]
    private Collection $timelines;

    /**
     * @var Collection<int, ProjectOption>
     */
    #[ORM\OneToMany(mappedBy: 'project', targetEntity: ProjectOption::class, cascade: ['remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['title' => 'ASC'])]
    private Collection $options;

    public function __construct()
    {
        $this->users = new ArrayCollection();
        $this->timelines = new ArrayCollection();
        $this->options = new ArrayCollection();
        $this->trusteeVolunteers = new ArrayCollection();
    }

    public function isTrusteesLocked(): bool
    {
        return $this->trusteesLocked;
    }

    public function setTrusteesLocked(bool $trusteesLocked): static
    {
        $this->trusteesLocked = $trusteesLocked;

        return $this;
    }

    /**
     * @return Collection<int, User>
     */
    public function getTrusteeVolunteers(): Collection
    {
        return $this->trusteeVolunteers;
    }

    public function addTrusteeVolunteer(User $user): static
    {
        if (!$this->trusteeVolunteers->contains($user)) {
            $this->trusteeVolunteers->add($user);
        }

        return $this;
    }

    public function removeTrusteeVolunteer(User $user): static
    {
        $this->trusteeVolunteers->removeElement($user);

        return $this;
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

    public function getVoteDuration(): ?int
    {
        return $this->voteDuration;
    }

    public function setVoteDuration(?int $voteDuration): static
    {
        $this->voteDuration = $voteDuration;

        return $this;
    }

    public function getBeleniosUuid(): ?string
    {
        return $this->beleniosUuid;
    }

    public function setBeleniosUuid(?string $beleniosUuid): static
    {
        $this->beleniosUuid = $beleniosUuid;

        return $this;
    }

    public function getBeleniosUrl(): ?string
    {
        return $this->beleniosUrl;
    }

    public function setBeleniosUrl(?string $beleniosUrl): static
    {
        $this->beleniosUrl = $beleniosUrl;

        return $this;
    }

    /**
     * Fin du vote = début (dueDate) + durée (voteDuration jours). Informatif.
     */
    public function getVoteEndDate(): ?\DateTimeInterface
    {
        if (null === $this->dueDate || null === $this->voteDuration) {
            return null;
        }

        return \DateTime::createFromInterface($this->dueDate)
            ->add(new \DateInterval('P'.$this->voteDuration.'D'));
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

    public function getTimelines(): Collection
    {
        return $this->timelines;
    }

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
