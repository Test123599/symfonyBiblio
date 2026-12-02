<?php

namespace App\Entity;

use App\Repository\LoanRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: LoanRepository::class)]
class Loan
{
    public const STATUS_RETURNED = 'Rendu';
    public const STATUS_OVERDUE = 'En retard';
    public const STATUS_ACTIVE = 'En cours';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private ?\DateTime $dateEmprunt = null;

    #[ORM\Column(name: 'date_retour_prévue')]
    private ?\DateTime $dateRetourPrevue = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTime $dateRetourEffective = null;

    #[ORM\ManyToOne(inversedBy: 'loans')]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $user = null;

    #[ORM\ManyToOne(inversedBy: 'loans')]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Book $book = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDateEmprunt(): ?\DateTime
    {
        return $this->dateEmprunt;
    }

    public function setDateEmprunt(\DateTimeInterface $dateEmprunt): static
    {
        $this->dateEmprunt = \DateTime::createFromInterface($dateEmprunt);

        return $this;
    }

    public function getDateRetourPrevue(): ?\DateTime
    {
        return $this->dateRetourPrevue;
    }

    public function setDateRetourPrevue(\DateTimeInterface $dateRetourPrevue): static
    {
        $this->dateRetourPrevue = \DateTime::createFromInterface($dateRetourPrevue);

        return $this;
    }

    public function getDateRetourEffective(): ?\DateTime
    {
        return $this->dateRetourEffective;
    }

    public function setDateRetourEffective(?\DateTimeInterface $dateRetourEffective): static
    {
        $this->dateRetourEffective = $dateRetourEffective === null
            ? null
            : \DateTime::createFromInterface($dateRetourEffective);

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

    public function isReturned(): bool
    {
        return $this->dateRetourEffective !== null;
    }

    public function isOverdue(?\DateTimeInterface $today = null): bool
    {
        if ($this->isReturned() || $this->dateRetourPrevue === null) {
            return false;
        }

        $today = $today === null
            ? new \DateTimeImmutable('today')
            : \DateTimeImmutable::createFromInterface($today);

        $dueDate = \DateTimeImmutable::createFromInterface($this->dateRetourPrevue);

        return $dueDate->setTime(0, 0) < $today->setTime(0, 0);
    }

    public function getDaysOverdue(?\DateTimeInterface $today = null): int
    {
        if (!$this->isOverdue($today) || $this->dateRetourPrevue === null) {
            return 0;
        }

        $today = $today === null
            ? new \DateTimeImmutable('today')
            : \DateTimeImmutable::createFromInterface($today);

        $dueDate = \DateTimeImmutable::createFromInterface($this->dateRetourPrevue);

        return (int) $dueDate->setTime(0, 0)->diff($today->setTime(0, 0))->days;
    }

    public function getStatusLabel(): string
    {
        if ($this->isReturned()) {
            return self::STATUS_RETURNED;
        }

        return $this->isOverdue() ? self::STATUS_OVERDUE : self::STATUS_ACTIVE;
    }

    public function getStatusClass(): string
    {
        if ($this->isReturned()) {
            return 'success';
        }

        return $this->isOverdue() ? 'danger' : 'warning';
    }
}
