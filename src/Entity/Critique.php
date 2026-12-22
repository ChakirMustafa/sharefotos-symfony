<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'Critique')]
class Critique
{
    #[ORM\Id]
    #[ORM\Column(name: 'id', type: 'uuid')]
    private Uuid $id;

    #[ORM\Column(name: 'works', type: 'text')]
    private string $works;

    #[ORM\Column(name: 'tryNext', type: 'text')]
    private string $tryNext;

    #[ORM\Column(name: 'lang', type: 'text')]
    private string $lang = 'de';

    #[ORM\Column(name: 'aiAssisted', type: 'boolean')]
    private bool $aiAssisted = false;

    #[ORM\Column(name: 'helpful', type: 'boolean', nullable: true)]
    private ?bool $helpful = null;

    #[ORM\Column(name: 'createdAt', type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\ManyToOne(targetEntity: CritiqueRequest::class)]
    #[ORM\JoinColumn(name: 'requestId', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private CritiqueRequest $request;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'authorId', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private User $author;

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

    public function getWorks(): string
    {
        return $this->works;
    }

    public function setWorks(string $works): static
    {
        $this->works = $works;

        return $this;
    }

    public function getTryNext(): string
    {
        return $this->tryNext;
    }

    public function setTryNext(string $tryNext): static
    {
        $this->tryNext = $tryNext;

        return $this;
    }

    public function getLang(): string
    {
        return $this->lang;
    }

    public function setLang(string $lang): static
    {
        $this->lang = $lang;

        return $this;
    }

    public function isAiAssisted(): bool
    {
        return $this->aiAssisted;
    }

    public function setAiAssisted(bool $aiAssisted): static
    {
        $this->aiAssisted = $aiAssisted;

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

    public function getRequest(): CritiqueRequest
    {
        return $this->request;
    }

    public function setRequest(CritiqueRequest $request): static
    {
        $this->request = $request;

        return $this;
    }

    public function getAuthor(): User
    {
        return $this->author;
    }

    public function setAuthor(User $author): static
    {
        $this->author = $author;

        return $this;
    }
}
