<?php

namespace App\Entity;

use App\Repository\BookRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: BookRepository::class)]
#[ORM\HasLifecycleCallbacks]
class Book
{
    public const STATUS_AVAILABLE = 'DISPONIBLE';
    public const STATUS_UNAVAILABLE = 'INDISPONIBLE';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    private ?string $titre = null;

    #[ORM\Column(length: 20, unique: true)]
    private ?string $isbn = null;

    #[ORM\Column]
    private ?\DateTime $année = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $résumé = null;

    #[ORM\Column]
    private ?int $quantité = null;

    #[ORM\Column(length: 20)]
    private ?string $statut = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $image = null;

    #[ORM\ManyToOne(inversedBy: 'books')]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Author $author = null;

    #[ORM\ManyToOne(inversedBy: 'books')]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Category $category = null;

    #[ORM\ManyToOne(inversedBy: 'books')]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Publisher $publisher = null;

    /**
     * @var Collection<int, Loan>
     */
    #[ORM\OneToMany(mappedBy: 'book', targetEntity: Loan::class)]
    private Collection $loans;

    /**
     * @var Collection<int, Reservation>
     */
    #[ORM\OneToMany(mappedBy: 'book', targetEntity: Reservation::class)]
    private Collection $reservations;

    public function __construct()
    {
        $this->loans = new ArrayCollection();
        $this->reservations = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTitre(): ?string
    {
        return $this->titre;
    }

    public function setTitre(string $titre): static
    {
        $this->titre = $titre;
        return $this;
    }

    public function getIsbn(): ?string
    {
        return $this->isbn;
    }

    public function setIsbn(string $isbn): static
    {
        $this->isbn = $isbn;
        return $this;
    }

    public function getAnnée(): ?\DateTime
    {
        return $this->année;
    }

    public function setAnnée(\DateTime $année): static
    {
        $this->année = $année;
        return $this;
    }

    public function getRésumé(): ?string
    {
        return $this->résumé;
    }

    public function setRésumé(?string $résumé): static
    {
        $this->résumé = $résumé;
        return $this;
    }

    public function getQuantité(): ?int
    {
        return $this->quantité;
    }

    public function setQuantité(int $quantité): static
    {
        $this->quantité = max(0, $quantité);
        $this->statut = $this->computeStatut();

        return $this;
    }

    /**
     * Le statut est toujours dérivé de la quantité disponible :
     * il ne peut donc jamais contredire le stock réel.
     */
    public function getStatut(): string
    {
        return $this->computeStatut();
    }

    /**
     * La valeur transmise est volontairement ignorée : le statut est calculé
     * côté serveur à partir de la quantité, jamais choisi manuellement.
     */
    public function setStatut(?string $statut): static
    {
        $this->statut = $this->computeStatut();

        return $this;
    }

    #[ORM\PrePersist]
    #[ORM\PreUpdate]
    public function refreshStatut(): void
    {
        $this->statut = $this->computeStatut();
    }

    private function computeStatut(): string
    {
        return $this->isAvailable() ? self::STATUS_AVAILABLE : self::STATUS_UNAVAILABLE;
    }

    public function getImage(): ?string
    {
        return $this->image;
    }

    public function setImage(?string $image): static
    {
        $this->image = $image;
        return $this;
    }

    public function getAuthor(): ?Author
    {
        return $this->author;
    }

    public function setAuthor(?Author $author): static
    {
        $this->author = $author;
        return $this;
    }

    public function getCategory(): ?Category
    {
        return $this->category;
    }

    public function setCategory(?Category $category): static
    {
        $this->category = $category;
        return $this;
    }

    public function getPublisher(): ?Publisher
    {
        return $this->publisher;
    }

    public function setPublisher(?Publisher $publisher): static
    {
        $this->publisher = $publisher;
        return $this;
    }

    /**
     * @return Collection<int, Loan>
     */
    public function getLoans(): Collection
    {
        return $this->loans;
    }

    public function addLoan(Loan $loan): static
    {
        if (!$this->loans->contains($loan)) {
            $this->loans->add($loan);
            $loan->setBook($this);
        }

        return $this;
    }

    public function removeLoan(Loan $loan): static
    {
        if ($this->loans->removeElement($loan) && $loan->getBook() === $this) {
            $loan->setBook(null);
        }

        return $this;
    }

    /**
     * @return Collection<int, Reservation>
     */
    public function getReservations(): Collection
    {
        return $this->reservations;
    }

    public function addReservation(Reservation $reservation): static
    {
        if (!$this->reservations->contains($reservation)) {
            $this->reservations->add($reservation);
            $reservation->setBook($this);
        }

        return $this;
    }

    public function removeReservation(Reservation $reservation): static
    {
        if ($this->reservations->removeElement($reservation) && $reservation->getBook() === $this) {
            $reservation->setBook(null);
        }

        return $this;
    }

    public function isAvailable(): bool
    {
        return ($this->quantité ?? 0) > 0;
    }
}
