<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'PhotoCategory')]
class PhotoCategory
{
    #[ORM\Id]
    #[ORM\Column(name: 'id', type: 'uuid')]
    private Uuid $id;

    #[ORM\Column(name: 'genre', type: 'text')]
    private string $genre;

    #[ORM\Column(name: 'section', type: 'text')]
    private string $section = '';

    #[ORM\Column(name: 'position', type: 'integer')]
    private int $position = 0;

    #[ORM\ManyToOne(targetEntity: Photo::class, inversedBy: 'categories')]
    #[ORM\JoinColumn(name: 'photoId', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private Photo $photo;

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

    public function getGenre(): string
    {
        return $this->genre;
    }

    public function setGenre(string $genre): static
    {
        $this->genre = $genre;

        return $this;
    }

    public function getSection(): string
    {
        return $this->section;
    }

    public function setSection(string $section): static
    {
        $this->section = $section;

        return $this;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setPosition(int $position): static
    {
        $this->position = $position;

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
}
