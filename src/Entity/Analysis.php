<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'Analysis')]
class Analysis
{
    #[ORM\Id]
    #[ORM\Column(name: 'id', type: 'uuid')]
    private Uuid $id;

    #[ORM\Column(name: 'genre', type: 'text')]
    private string $genre;

    #[ORM\Column(name: 'composition', type: 'integer')]
    private int $composition = 0;

    #[ORM\Column(name: 'light', type: 'integer')]
    private int $light = 0;

    #[ORM\Column(name: 'impact', type: 'integer')]
    private int $impact = 0;

    #[ORM\Column(name: 'technique', type: 'integer')]
    private int $technique = 0;

    #[ORM\Column(name: 'summary', type: 'text')]
    private string $summary = '';

    #[ORM\Column(name: 'strengths', type: 'json')]
    private array $strengths = [];

    #[ORM\Column(name: 'improvements', type: 'json')]
    private array $improvements = [];

    #[ORM\Column(name: 'rubric', type: 'json')]
    private array $rubric = [];

    #[ORM\Column(name: 'issues', type: 'json')]
    private array $issues = [];

    #[ORM\Column(name: 'nextStep', type: 'text', nullable: true)]
    private ?string $nextStep = null;

    #[ORM\Column(name: 'crop', type: 'json', nullable: true)]
    private ?array $crop = null;

    #[ORM\Column(name: 'edit', type: 'json', nullable: true)]
    private ?array $edit = null;

    #[ORM\Column(name: 'exifNotes', type: 'json')]
    private array $exifNotes = [];

    #[ORM\Column(name: 'chat', type: 'json')]
    private array $chat = [];

    #[ORM\Column(name: 'provider', type: 'text')]
    private string $provider = 'simulated';

    #[ORM\Column(name: 'model', type: 'text', nullable: true)]
    private ?string $model = null;

    #[ORM\Column(name: 'inputTokens', type: 'integer', nullable: true)]
    private ?int $inputTokens = null;

    #[ORM\Column(name: 'outputTokens', type: 'integer', nullable: true)]
    private ?int $outputTokens = null;

    #[ORM\Column(name: 'costUsd', type: 'float', nullable: true)]
    private ?float $costUsd = null;

    #[ORM\Column(name: 'helpful', type: 'boolean', nullable: true)]
    private ?bool $helpful = null;

    #[ORM\Column(name: 'createdAt', type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\ManyToOne(targetEntity: Photo::class)]
    #[ORM\JoinColumn(name: 'photoId', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private Photo $photo;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'userId', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private User $user;

    public function __construct()
    {
        $this->id = Uuid::v7();
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function setId(Uuid $id): static
    {
        $this->id = $id;

        return $this;
    }

    public function getGenre(): string
    {
        return $this->genre;
    }

    public function setGenre(string $genre): static
    {
        $this->genre = $genre;

        return $this;
    }

    public function getComposition(): int
    {
        return $this->composition;
    }

    public function setComposition(int $composition): static
    {
        $this->composition = $composition;

        return $this;
    }

    public function getLight(): int
    {
        return $this->light;
    }

    public function setLight(int $light): static
    {
        $this->light = $light;

        return $this;
    }

    public function getImpact(): int
    {
        return $this->impact;
    }

    public function setImpact(int $impact): static
    {
        $this->impact = $impact;

        return $this;
    }

    public function getTechnique(): int
    {
        return $this->technique;
    }

    public function setTechnique(int $technique): static
    {
        $this->technique = $technique;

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

    public function getStrengths(): array
    {
        return $this->strengths;
    }

    public function setStrengths(array $strengths): static
    {
        $this->strengths = $strengths;

        return $this;
    }

    public function getImprovements(): array
    {
        return $this->improvements;
    }

    public function setImprovements(array $improvements): static
    {
        $this->improvements = $improvements;

        return $this;
    }

    public function getRubric(): array
    {
        return $this->rubric;
    }

    public function setRubric(array $rubric): static
    {
        $this->rubric = $rubric;

        return $this;
    }

    public function getIssues(): array
    {
        return $this->issues;
    }

    public function setIssues(array $issues): static
    {
        $this->issues = $issues;

        return $this;
    }

    public function getNextStep(): ?string
    {
        return $this->nextStep;
    }

    public function setNextStep(?string $nextStep): static
    {
        $this->nextStep = $nextStep;

        return $this;
    }

    public function getCrop(): ?array
    {
        return $this->crop;
    }

    public function setCrop(?array $crop): static
    {
        $this->crop = $crop;

        return $this;
    }

    public function getEdit(): ?array
    {
        return $this->edit;
    }

    public function setEdit(?array $edit): static
    {
        $this->edit = $edit;

        return $this;
    }

    public function getExifNotes(): array
    {
        return $this->exifNotes;
    }

    public function setExifNotes(array $exifNotes): static
    {
        $this->exifNotes = $exifNotes;

        return $this;
    }

    public function getChat(): array
    {
        return $this->chat;
    }

    public function setChat(array $chat): static
    {
        $this->chat = $chat;

        return $this;
    }

    public function getProvider(): string
    {
        return $this->provider;
    }

    public function setProvider(string $provider): static
    {
        $this->provider = $provider;

        return $this;
    }

    public function getModel(): ?string
    {
        return $this->model;
    }

    public function setModel(?string $model): static
    {
        $this->model = $model;

        return $this;
    }

    public function getInputTokens(): ?int
    {
        return $this->inputTokens;
    }

    public function setInputTokens(?int $inputTokens): static
    {
        $this->inputTokens = $inputTokens;

        return $this;
    }

    public function getOutputTokens(): ?int
    {
        return $this->outputTokens;
    }

    public function setOutputTokens(?int $outputTokens): static
    {
        $this->outputTokens = $outputTokens;

        return $this;
    }

    public function getCostUsd(): ?float
    {
        return $this->costUsd;
    }

    public function setCostUsd(?float $costUsd): static
    {
        $this->costUsd = $costUsd;

        return $this;
    }

    public function isHelpful(): ?bool
    {
        return $this->helpful;
    }

    public function setHelpful(?bool $helpful): static
    {
        $this->helpful = $helpful;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreatedAt(\DateTimeImmutable $createdAt): static
    {
        $this->createdAt = $createdAt;

        return $this;
    }

    public function getPhoto(): Photo
    {
        return $this->photo;
    }

    public function setPhoto(Photo $photo): static
    {
        $this->photo = $photo;

        return $this;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function setUser(User $user): static
    {
        $this->user = $user;

        return $this;
    }
}
