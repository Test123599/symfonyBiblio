<?php

namespace App\Entity;

use App\Repository\ReservationRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ReservationRepository::class)]
class Reservation
{
    public const STATUS_PENDING = 'En attente';
    public const STATUS_CONFIRMED = 'Confirmée';
    public const STATUS_FULFILLED = 'Honorée';
    public const STATUS_CANCELLED = 'Annulée';
    public const STATUS_EXPIRED = 'Expirée';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private ?\DateTime $dateReservation = null;

    #[ORM\Column]
    private ?\DateTime $dateExpiration = null;

    #[ORM\Column(length: 20)]
    private ?string $statut = null;

    #[ORM\ManyToOne(inversedBy: 'reservations')]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $user = null;

    #[ORM\ManyToOne(inversedBy: 'reservations')]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Book $book = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDateReservation(): ?\DateTime
    {
        return $this->dateReservation;
    }

    public function setDateReservation(\DateTimeInterface $dateReservation): static
    {
        $this->dateReservation = \DateTime::createFromInterface($dateReservation);

        return $this;
    }

    public function getDateExpiration(): ?\DateTime
    {
        return $this->dateExpiration;
    }

    public function setDateExpiration(\DateTimeInterface $dateExpiration): static
    {
        $this->dateExpiration = \DateTime::createFromInterface($dateExpiration);

        return $this;
    }

    public function getStatut(): ?string
    {
        return $this->statut;
    }

    public function setStatut(string $statut): static
    {
        $this->statut = $statut;

        return $this;
    }

    public function getUser(): ?User
    {
        return $this->user;
    }

    public function setUser(?User $user): static
    {
        $this->user = $user;

        return $this;
    }

    public function getBook(): ?Book
    {
        return $this->book;
    }

    public function setBook(?Book $book): static
    {
        $this->book = $book;

        return $this;
    }

    public function isConfirmed(): bool
    {
        return $this->statut === self::STATUS_CONFIRMED;
    }

    public function isFulfilled(): bool
    {
        return $this->statut === self::STATUS_FULFILLED;
    }

    public function isExpired(?\DateTimeInterface $now = null): bool
    {
        if ($this->dateExpiration === null) {
            return false;
        }

        $now = $now === null
            ? new \DateTimeImmutable()
            : \DateTimeImmutable::createFromInterface($now);

        $expiration = \DateTimeImmutable::createFromInterface($this->dateExpiration);

        return $expiration <= $now;
    }

    public function isActive(?\DateTimeInterface $now = null): bool
    {
        if (!$this->isConfirmed() || $this->dateExpiration === null) {
            return false;
        }

        $now = $now === null
            ? new \DateTimeImmutable()
            : \DateTimeImmutable::createFromInterface($now);

        $expiration = \DateTimeImmutable::createFromInterface($this->dateExpiration);

        return $expiration > $now;
    }

    public function getEffectiveStatut(): string
    {
        if ($this->isConfirmed() && !$this->isActive()) {
            return self::STATUS_EXPIRED;
        }

        return $this->statut ?? self::STATUS_PENDING;
    }

    public function getStatusClass(): string
    {
        return match ($this->getEffectiveStatut()) {
            self::STATUS_CONFIRMED => 'success',
            self::STATUS_PENDING => 'warning',
            self::STATUS_FULFILLED => 'secondary',
            self::STATUS_CANCELLED, self::STATUS_EXPIRED => 'danger',
            default => 'secondary',
        };
    }
}
