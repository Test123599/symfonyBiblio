<?php

namespace App\Tests\Ai;

use App\Ai\Contract\LlmClientInterface;
use App\Ai\Contract\ReaderAssistantInterface;
use App\Ai\Contract\SmartBookRecommendationInterface;
use App\Ai\Dto\AiMessage;
use App\Ai\Dto\ReaderAssistantAnswer;
use App\Ai\Dto\ReaderAssistantRequest;
use App\Ai\Dto\RecommendationRequest;
use App\Ai\Dto\SmartBookRecommendationResult;
use App\Entity\Book;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Vérifie la chaîne réelle Symfony AI -> Ollama et les deux agents.
 * Ces tests sont ignorés automatiquement quand Ollama n'est pas lancé.
 */
final class OllamaLiveIntegrationTest extends KernelTestCase
{
    private const OLLAMA_DEFAULT_URL = 'http://127.0.0.1:11434';

    protected function setUp(): void
    {
        if (!$this->isOllamaAvailable()) {
            self::markTestSkipped('Ollama n’est pas joignable sur '.$this->ollamaUrl().' ; test d’intégration ignoré.');
        }
    }

    public function testRealSymfonyAiClientReceivesARealModelResponse(): void
    {
        self::bootKernel();

        /** @var LlmClientInterface $client */
        $client = static::getContainer()->get(LlmClientInterface::class);

        $answer = trim($client->complete(
            'Tu es un test technique. Réponds très brièvement en français.',
            [AiMessage::user('Réponds uniquement par le mot OK.')],
        ));

        self::assertNotSame('', $answer);
    }

    public function testBothAgentsUseRealCatalogueAndRealModel(): void
    {
        self::bootKernel();
        $container = static::getContainer();

        /** @var EntityManagerInterface $entityManager */
        $entityManager = $container->get(EntityManagerInterface::class);

        $suffix = bin2hex(random_bytes(4));
        $book = (new Book())
            ->setTitre('000-live-'.$suffix)
            ->setIsbn('978'.random_int(1000000000, 9999999999))
            ->setAnnée(new \DateTime('2024-01-01'))
            ->setRésumé('Livre réel du test d’intégration '.$suffix)
            ->setQuantité(2);
        $entityManager->persist($book);
        $entityManager->flush();

        $student = (new User())
            ->setEmail('live_'.$suffix.'@example.test')
            ->setRoles(['ROLE_STUDENT'])
            ->setPassword('not-used');

        /** @var ReaderAssistantInterface $reader */
        $reader = $container->get(ReaderAssistantInterface::class);
        $readerAnswer = $reader->answer(
            $student,
            new ReaderAssistantRequest('Bonjour, peux-tu me présenter les livres disponibles dans notre bibliothèque ?'),
        );

        self::assertSame(ReaderAssistantAnswer::STATUS_OK, $readerAnswer->status);
        self::assertTrue($readerAnswer->providerAvailable);
        self::assertNotSame('', trim($readerAnswer->message));
        self::assertNotSame([], $readerAnswer->books);

        // La liste du catalogue est construite depuis la base : chaque référence renvoyée
        // doit être un vrai livre de la base de test, avec une disponibilité cohérente avec
        // sa quantité réelle. Aucun livre fictif et aucun statut inventé ne doit apparaître.
        foreach ($readerAnswer->books as $catalogueBook) {
            self::assertGreaterThan(0, $catalogueBook->id);
            self::assertSame($catalogueBook->quantity > 0, $catalogueBook->available);
            self::assertSame(
                $catalogueBook->quantity > 0 ? Book::STATUS_AVAILABLE : Book::STATUS_UNAVAILABLE,
                $catalogueBook->availability,
            );
        }
        // Chaque titre renvoyé existe réellement en base : aucun livre fictif ne peut apparaître.
        $realTitles = array_map(
            static fn (Book $realBook): string => (string) $realBook->getTitre(),
            $entityManager->getRepository(Book::class)->findBy([]),
        );
        foreach ($readerAnswer->books as $catalogueBook) {
            self::assertContains($catalogueBook->title, $realTitles);
        }
        self::assertDoesNotMatchRegularExpression('/catalogue\s+(?:est\s+)?vide/iu', $readerAnswer->message);

        // Le livre créé est bien présent en base et disponible (la vue générale peut être bornée).
        self::assertTrue($book->isAvailable());
        self::assertNotNull($entityManager->find(Book::class, $book->getId()));

        /** @var SmartBookRecommendationInterface $recommendation */
        $recommendation = $container->get(SmartBookRecommendationInterface::class);
        $recommendationResult = $recommendation->recommend(
            $student,
            new RecommendationRequest('Je cherche un livre disponible à lire.'),
        );

        self::assertContains($recommendationResult->status, [
            SmartBookRecommendationResult::STATUS_OK,
            SmartBookRecommendationResult::STATUS_NO_MATCHING_BOOKS,
        ]);
        self::assertTrue($recommendationResult->providerAvailable);

        foreach ($recommendationResult->recommendations as $recommended) {
            self::assertGreaterThan(0, $recommended->book->id);
            self::assertNotSame('', trim($recommended->reason));
        }
    }

    private function isOllamaAvailable(): bool
    {
        $context = stream_context_create(['http' => ['timeout' => 2]]);
        $response = @file_get_contents($this->ollamaUrl().'/api/tags', false, $context);

        return \is_string($response) && str_contains($response, 'models');
    }

    private function ollamaUrl(): string
    {
        $url = $_SERVER['OLLAMA_HOST_URL'] ?? $_ENV['OLLAMA_HOST_URL'] ?? self::OLLAMA_DEFAULT_URL;

        return \is_string($url) && trim($url) !== '' ? rtrim(trim($url), '/') : self::OLLAMA_DEFAULT_URL;
    }
}
