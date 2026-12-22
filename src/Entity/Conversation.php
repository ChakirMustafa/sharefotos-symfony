<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'Conversation')]
class Conversation
{
    #[ORM\Id]
    #[ORM\Column(name: 'id', type: 'uuid')]
    private Uuid $id;

    #[ORM\Column(name: 'lastMessageAt', type: 'datetime_immutable')]
    private \DateTimeImmutable $lastMessageAt;

    #[ORM\Column(name: 'createdAt', type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'aId', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private User $a;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'bId', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private User $b;

    public function __construct()
    {
        $this->id = Uuid::v7();
        $this->lastMessageAt = new \DateTimeImmutable();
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

    public function getLastMessageAt(): \DateTimeImmutable
    {
        return $this->lastMessageAt;
    }

    public function setLastMessageAt(\DateTimeImmutable $lastMessageAt): static
    {
        $this->lastMessageAt = $lastMessageAt;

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

    public function getA(): User
    {
        return $this->a;
    }

    public function setA(User $a): static
    {
        $this->a = $a;

        return $this;
    }

    public function getB(): User
    {
        return $this->b;
    }

    public function setB(User $b): static
    {
        $this->b = $b;

        return $this;
    }
}
