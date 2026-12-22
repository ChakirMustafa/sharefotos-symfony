<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'Photo')]
class Photo
{
    #[ORM\Id]
    #[ORM\Column(name: 'id', type: 'uuid')]
    private Uuid $id;

    #[ORM\Column(name: 'title', type: 'text')]
    private string $title;

    #[ORM\Column(name: 'description', type: 'text', nullable: true)]
    private ?string $description = null;

    #[ORM\Column(name: 'genre', type: 'text')]
    private string $genre;

    #[ORM\Column(name: 'section', type: 'text', nullable: true)]
    private ?string $section = null;

    #[ORM\Column(name: 'lang', type: 'text')]
    private string $lang = 'de';

    #[ORM\Column(name: 'visibility', type: 'text')]
    private string $visibility = 'PRIVATE';

    #[ORM\Column(name: 'storageKey', type: 'text')]
    private string $storageKey;

    #[ORM\Column(name: 'width', type: 'integer', nullable: true)]
    private ?int $width = null;

    #[ORM\Column(name: 'height', type: 'integer', nullable: true)]
    private ?int $height = null;

    #[ORM\Column(name: 'exif', type: 'json', nullable: true)]
    private ?array $exif = null;

    #[ORM\Column(name: 'hidden', type: 'boolean')]
    private bool $hidden = false;

    #[ORM\Column(name: 'license', type: 'text')]
    private string $license = 'ARR';

    #[ORM\Column(name: 'watermark', type: 'boolean')]
    private bool $watermark = false;

    #[ORM\Column(name: 'lat', type: 'float', nullable: true)]
    private ?float $lat = null;

    #[ORM\Column(name: 'lng', type: 'float', nullable: true)]
    private ?float $lng = null;

    #[ORM\Column(name: 'geoExact', type: 'boolean')]
    private bool $geoExact = false;

    #[ORM\Column(name: 'place', type: 'text', nullable: true)]
    private ?string $place = null;

    #[ORM\Column(name: 'portfolioPos', type: 'integer', nullable: true)]
    private ?int $portfolioPos = null;

    #[ORM\Column(name: 'createdAt', type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\ManyToOne(targetEntity: User::class, inversedBy: 'photos')]
    #[ORM\JoinColumn(name: 'userId', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\ManyToOne(targetEntity: Series::class, inversedBy: 'photos')]
    #[ORM\JoinColumn(name: 'seriesId', referencedColumnName: 'id', nullable: true, onDelete: 'CASCADE')]
    private ?Series $series = null;

    /** @var Collection<int, PhotoCategory> */
    #[ORM\OneToMany(targetEntity: PhotoCategory::class, mappedBy: 'photo')]
    private Collection $categories;

    /** @var Collection<int, Comment> */
    #[ORM\OneToMany(targetEntity: Comment::class, mappedBy: 'photo')]
    private Collection $comments;

    /** @var Collection<int, Reaction> */
    #[ORM\OneToMany(targetEntity: Reaction::class, mappedBy: 'photo')]
    private Collection $reactions;

    /** @var Collection<int, SavedPhoto> */
    #[ORM\OneToMany(targetEntity: SavedPhoto::class, mappedBy: 'photo')]
    private Collection $saved;

    /** @var Collection<int, Notification> */
    #[ORM\OneToMany(targetEntity: Notification::class, mappedBy: 'photo')]
    private Collection $notifications;

    public function __construct()
    {
        $this->id = Uuid::v7();
        $this->createdAt = new \DateTimeImmutable();
        $this->categories = new ArrayCollection();
        $this->comments = new ArrayCollection();
        $this->reactions = new ArrayCollection();
        $this->saved = new ArrayCollection();
        $this->notifications = new ArrayCollection();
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

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(string $title): static
    {
        $this->title = $title;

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

    public function getGenre(): string
    {
        return $this->genre;
    }

    public function setGenre(string $genre): static
    {
        $this->genre = $genre;

        return $this;
    }

    public function getSection(): ?string
    {
        return $this->section;
    }

    public function setSection(?string $section): static
    {
        $this->section = $section;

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

    public function getVisibility(): string
    {
        return $this->visibility;
    }

    public function setVisibility(string $visibility): static
    {
        $this->visibility = $visibility;

        return $this;
    }

    public function getStorageKey(): string
    {
        return $this->storageKey;
    }

    public function setStorageKey(string $storageKey): static
    {
        $this->storageKey = $storageKey;

        return $this;
    }

    public function getWidth(): ?int
    {
        return $this->width;
    }

    public function setWidth(?int $width): static
    {
        $this->width = $width;

        return $this;
    }

    public function getHeight(): ?int
    {
        return $this->height;
    }

    public function setHeight(?int $height): static
    {
        $this->height = $height;

        return $this;
    }

    public function getExif(): ?array
    {
        return $this->exif;
    }

    public function setExif(?array $exif): static
    {
        $this->exif = $exif;

        return $this;
    }

    public function isHidden(): bool
    {
        return $this->hidden;
    }

    public function setHidden(bool $hidden): static
    {
        $this->hidden = $hidden;

        return $this;
    }

    public function getLicense(): string
    {
        return $this->license;
    }

    public function setLicense(string $license): static
    {
        $this->license = $license;

        return $this;
    }

    public function isWatermark(): bool
    {
        return $this->watermark;
    }

    public function setWatermark(bool $watermark): static
    {
        $this->watermark = $watermark;

        return $this;
    }

    public function getLat(): ?float
    {
        return $this->lat;
    }

    public function setLat(?float $lat): static
    {
        $this->lat = $lat;

        return $this;
    }

    public function getLng(): ?float
    {
        return $this->lng;
    }

    public function setLng(?float $lng): static
    {
        $this->lng = $lng;

        return $this;
    }

    public function isGeoExact(): bool
    {
        return $this->geoExact;
    }

    public function setGeoExact(bool $geoExact): static
    {
        $this->geoExact = $geoExact;

        return $this;
    }

    public function getPlace(): ?string
    {
        return $this->place;
    }

    public function setPlace(?string $place): static
    {
        $this->place = $place;

        return $this;
    }

    public function getPortfolioPos(): ?int
    {
        return $this->portfolioPos;
    }

    public function setPortfolioPos(?int $portfolioPos): static
    {
        $this->portfolioPos = $portfolioPos;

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

    public function getUser(): User
    {
        return $this->user;
    }

    public function setUser(User $user): static
    {
        $this->user = $user;

        return $this;
    }

    public function getSeries(): ?Series
    {
        return $this->series;
    }

    public function setSeries(?Series $series): static
    {
        $this->series = $series;

        return $this;
    }

    /**
     * @return Collection<int, PhotoCategory>
     */
    public function getCategories(): Collection
    {
        return $this->categories;
    }

    /**
     * @param Collection<int, PhotoCategory> $categories
     */
    public function setCategories(Collection $categories): static
    {
        $this->categories = $categories;

        return $this;
    }

    /**
     * @return Collection<int, Comment>
     */
    public function getComments(): Collection
    {
        return $this->comments;
    }

    /**
     * @param Collection<int, Comment> $comments
     */
    public function setComments(Collection $comments): static
    {
        $this->comments = $comments;

        return $this;
    }

    /**
     * @return Collection<int, Reaction>
     */
    public function getReactions(): Collection
    {
        return $this->reactions;
    }

    /**
     * @param Collection<int, Reaction> $reactions
     */
    public function setReactions(Collection $reactions): static
    {
        $this->reactions = $reactions;

        return $this;
    }

    /**
     * @return Collection<int, SavedPhoto>
     */
    public function getSaved(): Collection
    {
        return $this->saved;
    }

    /**
     * @param Collection<int, SavedPhoto> $saved
     */
    public function setSaved(Collection $saved): static
    {
        $this->saved = $saved;

        return $this;
    }

    /**
     * @return Collection<int, Notification>
     */
    public function getNotifications(): Collection
    {
        return $this->notifications;
    }

    /**
     * @param Collection<int, Notification> $notifications
     */
    public function setNotifications(Collection $notifications): static
    {
        $this->notifications = $notifications;

        return $this;
    }
}
