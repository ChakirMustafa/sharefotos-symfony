<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
// "User" e' parola riservata in PostgreSQL: la quotatura globale
// (App\Doctrine\QuotingStrategy) la emette come "User".
#[ORM\Table(name: 'User')]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    #[ORM\Id]
    #[ORM\Column(name: 'id', type: 'uuid')]
    private Uuid $id;

    #[ORM\Column(name: 'email', type: 'text')]
    private string $email;

    #[ORM\Column(name: 'username', type: 'text')]
    private string $username;

    #[ORM\Column(name: 'name', type: 'text')]
    private string $name;

    #[ORM\Column(name: 'password', type: 'text')]
    private string $password;

    #[ORM\Column(name: 'bio', type: 'text', nullable: true)]
    private ?string $bio = null;

    #[ORM\Column(name: 'genres', type: 'text')]
    private string $genres = '';

    #[ORM\Column(name: 'level', type: 'text')]
    private string $level = 'amatoriale';

    #[ORM\Column(name: 'role', type: 'text')]
    private string $role = 'USER';

    #[ORM\Column(name: 'plan', type: 'text')]
    private string $plan = 'FREE';

    #[ORM\Column(name: 'stripeCustomerId', type: 'text', nullable: true)]
    private ?string $stripeCustomerId = null;

    #[ORM\Column(name: 'stripeSubscriptionId', type: 'text', nullable: true)]
    private ?string $stripeSubscriptionId = null;

    #[ORM\Column(name: 'proInterval', type: 'text', nullable: true)]
    private ?string $proInterval = null;

    #[ORM\Column(name: 'proRenewsAt', type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $proRenewsAt = null;

    #[ORM\Column(name: 'proEndsAt', type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $proEndsAt = null;

    #[ORM\Column(name: 'proCanceledAt', type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $proCanceledAt = null;

    #[ORM\Column(name: 'locale', type: 'text')]
    private string $locale = 'de';

    #[ORM\Column(name: 'critiqueCredits', type: 'integer')]
    private int $critiqueCredits = 2;

    #[ORM\Column(name: 'karma', type: 'integer')]
    private int $karma = 0;

    #[ORM\Column(name: 'light', type: 'integer')]
    private int $light = 0;

    #[ORM\Column(name: 'streak', type: 'integer')]
    private int $streak = 0;

    #[ORM\Column(name: 'streakBest', type: 'integer')]
    private int $streakBest = 0;

    #[ORM\Column(name: 'lastActiveDay', type: 'text', nullable: true)]
    private ?string $lastActiveDay = null;

    #[ORM\Column(name: 'streakFreezeWeek', type: 'text', nullable: true)]
    private ?string $streakFreezeWeek = null;

    #[ORM\Column(name: 'avatarKey', type: 'text', nullable: true)]
    private ?string $avatarKey = null;

    #[ORM\Column(name: 'blockedAt', type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $blockedAt = null;

    #[ORM\Column(name: 'emailNotify', type: 'boolean')]
    private bool $emailNotify = true;

    #[ORM\Column(name: 'portfolioOn', type: 'boolean')]
    private bool $portfolioOn = false;

    #[ORM\Column(name: 'portfolioLayout', type: 'text')]
    private string $portfolioLayout = 'grid';

    #[ORM\Column(name: 'headline', type: 'text', nullable: true)]
    private ?string $headline = null;

    #[ORM\Column(name: 'city', type: 'text', nullable: true)]
    private ?string $city = null;

    #[ORM\Column(name: 'website', type: 'text', nullable: true)]
    private ?string $website = null;

    #[ORM\Column(name: 'contactEmail', type: 'text', nullable: true)]
    private ?string $contactEmail = null;

    #[ORM\Column(name: 'createdAt', type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    /** @var Collection<int, Photo> */
    #[ORM\OneToMany(targetEntity: Photo::class, mappedBy: 'user')]
    private Collection $photos;

    /** @var Collection<int, Comment> */
    #[ORM\OneToMany(targetEntity: Comment::class, mappedBy: 'user')]
    private Collection $comments;

    /** @var Collection<int, Reaction> */
    #[ORM\OneToMany(targetEntity: Reaction::class, mappedBy: 'user')]
    private Collection $reactions;

    /** @var Collection<int, Follow> */
    #[ORM\OneToMany(targetEntity: Follow::class, mappedBy: 'follower')]
    private Collection $following;

    /** @var Collection<int, Follow> */
    #[ORM\OneToMany(targetEntity: Follow::class, mappedBy: 'followed')]
    private Collection $followers;

    /** @var Collection<int, SavedPhoto> */
    #[ORM\OneToMany(targetEntity: SavedPhoto::class, mappedBy: 'user')]
    private Collection $saved;

    /** @var Collection<int, Notification> */
    #[ORM\OneToMany(targetEntity: Notification::class, mappedBy: 'recipient')]
    private Collection $notifications;

    /** @var Collection<int, Notification> */
    #[ORM\OneToMany(targetEntity: Notification::class, mappedBy: 'actor')]
    private Collection $acted;

    /** @var Collection<int, Series> */
    #[ORM\OneToMany(targetEntity: Series::class, mappedBy: 'user')]
    private Collection $series;

    public function __construct()
    {
        $this->id = Uuid::v7();
        $this->createdAt = new \DateTimeImmutable();
        $this->photos = new ArrayCollection();
        $this->comments = new ArrayCollection();
        $this->reactions = new ArrayCollection();
        $this->following = new ArrayCollection();
        $this->followers = new ArrayCollection();
        $this->saved = new ArrayCollection();
        $this->notifications = new ArrayCollection();
        $this->acted = new ArrayCollection();
        $this->series = new ArrayCollection();
    }

    public function getUserIdentifier(): string
    {
        return $this->email;
    }

    public function getPassword(): string
    {
        return $this->password;
    }

    public function getRoles(): array
    {
        $roles = ['ROLE_USER', 'ROLE_' . strtoupper($this->role)];

        return array_values(array_unique($roles));
    }

    public function eraseCredentials(): void
    {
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

    public function getEmail(): string
    {
        return $this->email;
    }

    public function setEmail(string $email): static
    {
        $this->email = $email;

        return $this;
    }

    public function getUsername(): string
    {
        return $this->username;
    }

    public function setUsername(string $username): static
    {
        $this->username = $username;

        return $this;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function setPassword(string $password): static
    {
        $this->password = $password;

        return $this;
    }

    public function getBio(): ?string
    {
        return $this->bio;
    }

    public function setBio(?string $bio): static
    {
        $this->bio = $bio;

        return $this;
    }

    public function getGenres(): string
    {
        return $this->genres;
    }

    public function setGenres(string $genres): static
    {
        $this->genres = $genres;

        return $this;
    }

    public function getLevel(): string
    {
        return $this->level;
    }

    public function setLevel(string $level): static
    {
        $this->level = $level;

        return $this;
    }

    public function getRole(): string
    {
        return $this->role;
    }

    public function setRole(string $role): static
    {
        $this->role = $role;

        return $this;
    }

    public function getPlan(): string
    {
        return $this->plan;
    }

    public function setPlan(string $plan): static
    {
        $this->plan = $plan;

        return $this;
    }

    public function getStripeCustomerId(): ?string
    {
        return $this->stripeCustomerId;
    }

    public function setStripeCustomerId(?string $stripeCustomerId): static
    {
        $this->stripeCustomerId = $stripeCustomerId;

        return $this;
    }

    public function getStripeSubscriptionId(): ?string
    {
        return $this->stripeSubscriptionId;
    }

    public function setStripeSubscriptionId(?string $stripeSubscriptionId): static
    {
        $this->stripeSubscriptionId = $stripeSubscriptionId;

        return $this;
    }

    public function getProInterval(): ?string
    {
        return $this->proInterval;
    }

    public function setProInterval(?string $proInterval): static
    {
        $this->proInterval = $proInterval;

        return $this;
    }

    public function getProRenewsAt(): ?\DateTimeImmutable
    {
        return $this->proRenewsAt;
    }

    public function setProRenewsAt(?\DateTimeImmutable $proRenewsAt): static
    {
        $this->proRenewsAt = $proRenewsAt;

        return $this;
    }

    public function getProEndsAt(): ?\DateTimeImmutable
    {
        return $this->proEndsAt;
    }

    public function setProEndsAt(?\DateTimeImmutable $proEndsAt): static
    {
        $this->proEndsAt = $proEndsAt;

        return $this;
    }

    public function getProCanceledAt(): ?\DateTimeImmutable
    {
        return $this->proCanceledAt;
    }

    public function setProCanceledAt(?\DateTimeImmutable $proCanceledAt): static
    {
        $this->proCanceledAt = $proCanceledAt;

        return $this;
    }

    public function getLocale(): string
    {
        return $this->locale;
    }

    public function setLocale(string $locale): static
    {
        $this->locale = $locale;

        return $this;
    }

    public function getCritiqueCredits(): int
    {
        return $this->critiqueCredits;
    }

    public function setCritiqueCredits(int $critiqueCredits): static
    {
        $this->critiqueCredits = $critiqueCredits;

        return $this;
    }

    public function getKarma(): int
    {
        return $this->karma;
    }

    public function setKarma(int $karma): static
    {
        $this->karma = $karma;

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

    public function getStreak(): int
    {
        return $this->streak;
    }

    public function setStreak(int $streak): static
    {
        $this->streak = $streak;

        return $this;
    }

    public function getStreakBest(): int
    {
        return $this->streakBest;
    }

    public function setStreakBest(int $streakBest): static
    {
        $this->streakBest = $streakBest;

        return $this;
    }

    public function getLastActiveDay(): ?string
    {
        return $this->lastActiveDay;
    }

    public function setLastActiveDay(?string $lastActiveDay): static
    {
        $this->lastActiveDay = $lastActiveDay;

        return $this;
    }

    public function getStreakFreezeWeek(): ?string
    {
        return $this->streakFreezeWeek;
    }

    public function setStreakFreezeWeek(?string $streakFreezeWeek): static
    {
        $this->streakFreezeWeek = $streakFreezeWeek;

        return $this;
    }

    public function getAvatarKey(): ?string
    {
        return $this->avatarKey;
    }

    public function setAvatarKey(?string $avatarKey): static
    {
        $this->avatarKey = $avatarKey;

        return $this;
    }

    public function getBlockedAt(): ?\DateTimeImmutable
    {
        return $this->blockedAt;
    }

    public function setBlockedAt(?\DateTimeImmutable $blockedAt): static
    {
        $this->blockedAt = $blockedAt;

        return $this;
    }

    public function isEmailNotify(): bool
    {
        return $this->emailNotify;
    }

    public function setEmailNotify(bool $emailNotify): static
    {
        $this->emailNotify = $emailNotify;

        return $this;
    }

    public function isPortfolioOn(): bool
    {
        return $this->portfolioOn;
    }

    public function setPortfolioOn(bool $portfolioOn): static
    {
        $this->portfolioOn = $portfolioOn;

        return $this;
    }

    public function getPortfolioLayout(): string
    {
        return $this->portfolioLayout;
    }

    public function setPortfolioLayout(string $portfolioLayout): static
    {
        $this->portfolioLayout = $portfolioLayout;

        return $this;
    }

    public function getHeadline(): ?string
    {
        return $this->headline;
    }

    public function setHeadline(?string $headline): static
    {
        $this->headline = $headline;

        return $this;
    }

    public function getCity(): ?string
    {
        return $this->city;
    }

    public function setCity(?string $city): static
    {
        $this->city = $city;

        return $this;
    }

    public function getWebsite(): ?string
    {
        return $this->website;
    }

    public function setWebsite(?string $website): static
    {
        $this->website = $website;

        return $this;
    }

    public function getContactEmail(): ?string
    {
        return $this->contactEmail;
    }

    public function setContactEmail(?string $contactEmail): static
    {
        $this->contactEmail = $contactEmail;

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

    /**
     * @return Collection<int, Photo>
     */
    public function getPhotos(): Collection
    {
        return $this->photos;
    }

    /**
     * @param Collection<int, Photo> $photos
     */
    public function setPhotos(Collection $photos): static
    {
        $this->photos = $photos;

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
     * @return Collection<int, Follow>
     */
    public function getFollowing(): Collection
    {
        return $this->following;
    }

    /**
     * @param Collection<int, Follow> $following
     */
    public function setFollowing(Collection $following): static
    {
        $this->following = $following;

        return $this;
    }

    /**
     * @return Collection<int, Follow>
     */
    public function getFollowers(): Collection
    {
        return $this->followers;
    }

    /**
     * @param Collection<int, Follow> $followers
     */
    public function setFollowers(Collection $followers): static
    {
        $this->followers = $followers;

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

    /**
     * @return Collection<int, Notification>
     */
    public function getActed(): Collection
    {
        return $this->acted;
    }

    /**
     * @param Collection<int, Notification> $acted
     */
    public function setActed(Collection $acted): static
    {
        $this->acted = $acted;

        return $this;
    }

    /**
     * @return Collection<int, Series>
     */
    public function getSeries(): Collection
    {
        return $this->series;
    }

    /**
     * @param Collection<int, Series> $series
     */
    public function setSeries(Collection $series): static
    {
        $this->series = $series;

        return $this;
    }
}
