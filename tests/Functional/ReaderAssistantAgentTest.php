<?php

namespace App\Tests\Functional;

use App\Ai\Contract\LlmClientInterface;
use App\Ai\Exception\AiProviderTimeoutException;
use App\Ai\Exception\AiProviderUnavailableException;
use App\Entity\Book;
use App\Entity\User;
use App\Repository\BookRepository;
use App\Tests\Ai\FakeLlmClient;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class ReaderAssistantAgentTest extends WebTestCase
{
    private KernelBrowser $client;
    private User $student;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->student = $this->createUser('reader', ['ROLE_STUDENT']);
    }

    public function testUnauthenticatedUsersCannotAccessReaderAssistant(): void
    {
        $this->client->request('GET', '/student/reader-assistant');
        $this->assertResponseRedirects('/login');

        $this->client->request('POST', '/student/reader-assistant');
        $this->assertResponseRedirects('/login');
    }

    public function testLibrarianCannotAccessReaderAssistantByDefault(): void
    {
        $librarian = $this->createUser('reader_librarian_'.bin2hex(random_bytes(4)), ['ROLE_LIBRARIAN']);
        $this->client->loginUser($librarian);

        $this->client->request('GET', '/student/reader-assistant');
        $this->assertResponseStatusCodeSame(403);
    }

    public function testStudentCanAccessFrenchConversationPageWithEmptyState(): void
    {
        $this->client->loginUser($this->student);
        $crawler = $this->client->request('GET', '/student/reader-assistant');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('h1', 'Assistant conversationnel IA');
        $this->assertSelectorTextContains('body', 'Aucune conversation pour le moment');
        self::assertCount(1, $crawler->filter('a:contains("Recommandation de livres IA")'));
        self::assertCount(1, $crawler->filter('a:contains("Assistant conversationnel IA")'));
    }

    public function testEmptyMessageValidationWithValidCsrf(): void
    {
        $this->client->loginUser($this->student);
        $fake = new FakeLlmClient('Réponse');
        $this->setFakeLlm($fake);

        $token = $this->csrfToken('/student/reader-assistant');
        $this->client->request('POST', '/student/reader-assistant', ['_token' => $token, 'message' => '   ']);

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', 'Veuillez saisir un message.');
        self::assertSame([], $fake->calls);
    }

    public function testExcessivelyLongMessageRejectedWithValidCsrf(): void
    {
        $this->client->loginUser($this->student);
        $fake = new FakeLlmClient('Réponse');
        $this->setFakeLlm($fake);

        $token = $this->csrfToken('/student/reader-assistant');
        $this->client->request('POST', '/student/reader-assistant', [
            '_token' => $token,
            'message' => str_repeat('a', 2001),
        ]);

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', '2000 caractères');
        self::assertSame([], $fake->calls);
    }

    public function testInvalidCsrfIsDenied(): void
    {
        $this->client->loginUser($this->student);
        $this->setFakeLlm(new FakeLlmClient('Réponse'));

        $this->client->request('POST', '/student/reader-assistant', ['_token' => 'invalid', 'message' => 'Bonjour']);
        $this->assertResponseStatusCodeSame(403);
    }

    public function testConversationThroughRealRouteAndFollowUpContext(): void
    {
        $this->client->loginUser($this->student);
        $fake = new FakeLlmClient(['Une réservation dure 24 heures.', 'Elle peut être annulée si elle est confirmée et active.']);
        $this->setFakeLlm($fake);

        $token = $this->csrfToken('/student/reader-assistant');
        $this->client->request('POST', '/student/reader-assistant', ['_token' => $token, 'message' => 'Combien de temps dure une réservation ?']);
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', 'Vous');
        $this->assertSelectorTextContains('body', 'Assistant IA');
        $this->assertSelectorTextContains('body', 'Une réservation dure 24 heures.');

        $token = $this->csrfToken('/student/reader-assistant');
        $this->client->request('POST', '/student/reader-assistant', ['_token' => $token, 'message' => 'Peut-on l’annuler ?']);
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', 'Elle peut être annulée si elle est confirmée et active.');
        self::assertCount(2, $fake->calls);

        $messages = $fake->calls[1]['messages'];
        $encodedMessages = (string) json_encode($messages, JSON_UNESCAPED_UNICODE);
        self::assertStringContainsString('Combien de temps dure une réservation ?', $encodedMessages);
        self::assertStringContainsString('Une réservation dure 24 heures.', $encodedMessages);
    }

    public function testClearOwnConversationRequiresCsrfAndKeepsOtherDataSafe(): void
    {
        $this->client->loginUser($this->student);
        $this->setFakeLlm(new FakeLlmClient('Réponse.'));

        $token = $this->csrfToken('/student/reader-assistant');
        $this->client->request('POST', '/student/reader-assistant', ['_token' => $token, 'message' => 'Bonjour']);
        $this->assertResponseIsSuccessful();

        $this->client->request('POST', '/student/reader-assistant/clear', ['_token' => 'invalid']);
        $this->assertResponseStatusCodeSame(403);

        $crawler = $this->client->request('GET', '/student/reader-assistant');
        $clearToken = (string) $crawler->filter('form[action="/student/reader-assistant/clear"] input[name="_token"]')->extract(['value'])[0];
        $this->client->request('POST', '/student/reader-assistant/clear', ['_token' => $clearToken]);
        $this->assertResponseRedirects('/student/reader-assistant');

        $this->client->followRedirect();
        $this->assertSelectorTextContains('body', 'Aucune conversation pour le moment');
    }

    public function testProviderUnavailableStateThroughRealRoute(): void
    {
        $this->client->loginUser($this->student);
        $fake = new FakeLlmClient();
        $fake->exception = new AiProviderUnavailableException(new \RuntimeException('SECRET'));
        $this->setFakeLlm($fake);

        $token = $this->csrfToken('/student/reader-assistant');
        $this->client->request('POST', '/student/reader-assistant', ['_token' => $token, 'message' => 'Comment emprunter ?']);

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', 'Service IA indisponible');
        $this->assertSelectorTextNotContains('body', 'SECRET');
        $this->assertSelectorTextContains('body', 'Aucune règle ni disponibilité n’est inventée.');
    }

    public function testProviderUnavailableReturnsClearJsonErrorThroughRealRoute(): void
    {
        $this->client->loginUser($this->student);
        $fake = new FakeLlmClient();
        $fake->exception = new AiProviderUnavailableException(new \RuntimeException('SECRET-INTERNAL'));
        $this->setFakeLlm($fake);

        $token = $this->csrfToken('/student/reader-assistant');
        $this->client->request('POST', '/student/reader-assistant', ['_token' => $token, 'message' => 'Comment emprunter ?'], [], [
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest',
        ]);

        $this->assertResponseStatusCodeSame(503);
        $this->assertResponseHeaderSame('content-type', 'application/json');

        $payload = json_decode((string) $this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame('provider_unavailable', $payload['status']);
        self::assertSame('provider_unavailable', $payload['error']);
        self::assertFalse($payload['providerAvailable']);
        self::assertSame([], $payload['books']);
        self::assertStringContainsString('indisponible', $payload['message']);
        self::assertStringNotContainsString('SECRET-INTERNAL', (string) json_encode($payload, JSON_THROW_ON_ERROR));
    }

    public function testProviderTimeoutReturnsClearJsonErrorWithoutInternalDetail(): void
    {
        $this->client->loginUser($this->student);
        $fake = new FakeLlmClient();
        $fake->exception = new AiProviderTimeoutException(new \RuntimeException('Idle timeout for secret-internal-url'));
        $this->setFakeLlm($fake);

        $token = $this->csrfToken('/student/reader-assistant');
        $this->client->request('POST', '/student/reader-assistant', ['_token' => $token, 'message' => 'Bonjour'], [], [
            'HTTP_ACCEPT' => 'application/json',
        ]);

        $this->assertResponseStatusCodeSame(503);
        $this->assertResponseHeaderSame('content-type', 'application/json');

        $payload = json_decode((string) $this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame('provider_unavailable', $payload['status']);
        self::assertFalse($payload['providerAvailable']);
        self::assertStringNotContainsString('secret-internal-url', (string) json_encode($payload, JSON_THROW_ON_ERROR));
        self::assertStringNotContainsString('Idle timeout', (string) json_encode($payload, JSON_THROW_ON_ERROR));
    }

    public function testSuccessfulProviderAnswerReturnsJsonThroughRealRoute(): void
    {
        $this->client->loginUser($this->student);
        $this->setFakeLlm(new FakeLlmClient('Réponse JSON réelle du fournisseur.'));

        $token = $this->csrfToken('/student/reader-assistant');
        $this->client->request('POST', '/student/reader-assistant', ['_token' => $token, 'message' => 'Bonjour'], [], [
            'HTTP_ACCEPT' => 'application/json',
        ]);

        $this->assertResponseStatusCodeSame(200);
        $this->assertResponseHeaderSame('content-type', 'application/json');

        $payload = json_decode((string) $this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame('ok', $payload['status']);
        self::assertSame('Réponse JSON réelle du fournisseur.', $payload['message']);
        self::assertTrue($payload['providerAvailable']);
        self::assertArrayHasKey('books', $payload);
        self::assertNotSame([], $payload['conversation']);
    }

    public function testUnknownRuleNotInventedSystemInstructionThroughServiceIntegration(): void
    {
        $this->client->loginUser($this->student);
        $fake = new FakeLlmClient("Cette information n'est pas spécifiée dans l'application.");
        $this->setFakeLlm($fake);

        $token = $this->csrfToken('/student/reader-assistant');
        $this->client->request('POST', '/student/reader-assistant', ['_token' => $token, 'message' => 'Quelle amende exacte ?']);

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', 'spécifiée dans');
        self::assertStringContainsString(
            "n'est pas spécifiée",
            (string) json_encode($fake->calls[0]['systemPrompt'], JSON_UNESCAPED_UNICODE),
        );
    }

    public function testCatalogueListingThroughRealRouteReturnsOnlyRealDatabaseBooks(): void
    {
        $this->client->loginUser($this->student);

        $fake = new FakeLlmClient('Le Petit Prince, Le Comte de Monte-Cristo, Le Golem');
        $this->setFakeLlm($fake);

        /** @var EntityManagerInterface $entityManager */
        $entityManager = $this->client->getContainer()->get(EntityManagerInterface::class);

        $suffix = bin2hex(random_bytes(4));
        $book = (new Book())
            ->setTitre('000-exact-'.$suffix)
            ->setIsbn('978'.random_int(1000000000, 9999999999))
            ->setAnnée(new \DateTime('2024-01-01'))
            ->setRésumé('Livre réel du test fonctionnel '.$suffix)
            ->setQuantité(2);
        $entityManager->persist($book);
        $entityManager->flush();

        $token = $this->csrfToken('/student/reader-assistant');
        $this->client->request('POST', '/student/reader-assistant', [
            '_token' => $token,
            'message' => 'Quels sont les livres réellement enregistrés dans le catalogue de ma bibliothèque ? Donne-moi leurs titres exacts et leur disponibilité actuelle.',
        ], [], ['HTTP_ACCEPT' => 'application/json']);

        $this->assertResponseStatusCodeSame(200);
        $payload = json_decode((string) $this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame('ok', $payload['status']);
        self::assertSame([], $fake->calls, 'Une liste factuelle ne doit pas être générée par le LLM.');

        /** @var BookRepository $repository */
        $repository = $entityManager->getRepository(Book::class);
        $expectedTitles = array_map(
            static fn (Book $realBook): string => (string) $realBook->getTitre(),
            $repository->findCatalogueOverview(false, 50),
        );
        $actualTitles = array_map(
            static fn (array $returnedBook): string => (string) $returnedBook['titre'],
            $payload['books'],
        );

        self::assertSame($expectedTitles, $actualTitles);
        self::assertNotNull($entityManager->find(Book::class, $book->getId()));

        foreach (['Le Petit Prince', 'Le Comte de Monte-Cristo', 'Le Golem'] as $inventedTitle) {
            self::assertStringNotContainsString($inventedTitle, (string) $payload['message']);
        }
    }

    private function setFakeLlm(FakeLlmClient $fake): void
    {
        $this->client->getContainer()->get('test.service_container')->set(\App\Ai\Service\SymfonyPlatformLlmClient::class, $fake);
    }

    private function csrfToken(string $uri): string
    {
        $crawler = $this->client->request('GET', $uri);

        return (string) $crawler->filter('form[action="/student/reader-assistant"] input[name="_token"]')->extract(['value'])[0];
    }

    private function createUser(string $prefix, array $roles): User
    {
        /** @var EntityManagerInterface $entityManager */
        $entityManager = $this->client->getContainer()->get(EntityManagerInterface::class);
        $user = (new User())
            ->setEmail($prefix.'_'.bin2hex(random_bytes(5)).'@example.test')
            ->setRoles($roles)
            ->setPassword('hashed-password');

        $entityManager->persist($user);
        $entityManager->flush();

        return $user;
    }
}
