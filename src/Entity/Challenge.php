<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\ChallengeRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: ChallengeRepository::class)]
#[ORM\Table(name: 'Challenge')]
class Challenge
{
    #[ORM\Id]
    #[ORM\Column(name: 'id', type: 'uuid')]
    private Uuid $id;

    #[ORM\Column(name: 'slug', type: 'text')]
    private string $slug;

    #[ORM\Column(name: 'i18n', type: 'json')]
    private array $i18n;

    #[ORM\Column(name: 'startsAt', type: 'datetime_immutable')]
    private \DateTimeImmutable $startsAt;

    #[ORM\Column(name: 'endsAt', type: 'datetime_immutable')]
    private \DateTimeImmutable $endsAt;

    public function __construct()
    {
        $this->id = Uuid::v7();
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

    public function getSlug(): string
    {
        return $this->slug;
    }

    public function setSlug(string $slug): static
    {
        $this->slug = $slug;

        return $this;
    }

    public function getI18n(): array
    {
        return $this->i18n;
    }

    public function setI18n(array $i18n): static
    {
        $this->i18n = $i18n;

        return $this;
    }

    public function getStartsAt(): \DateTimeImmutable
    {
        return $this->startsAt;
    }

    public function setStartsAt(\DateTimeImmutable $startsAt): static
    {
        $this->startsAt = $startsAt;

        return $this;
    }

    public function getEndsAt(): \DateTimeImmutable
    {
        return $this->endsAt;
    }

    public function setEndsAt(\DateTimeImmutable $endsAt): static
    {
        $this->endsAt = $endsAt;

        return $this;
    }
}
