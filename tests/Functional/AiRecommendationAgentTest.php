<?php

namespace App\Tests\Functional;

use App\Ai\Contract\LlmClientInterface;
use App\Ai\Exception\AiProviderUnavailableException;
use App\Entity\Book;
use App\Entity\User;
use App\Tests\Ai\FakeLlmClient;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class AiRecommendationAgentTest extends WebTestCase
{
    private KernelBrowser $client;
    private User $student;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->student = $this->createUser('role', ['ROLE_STUDENT']);
    }

    public function testUnauthenticatedUsersCannotAccessRecommendationAgent(): void
    {
        $this->client->request('GET', '/student/ai-recommendations');
        $this->assertResponseRedirects('/login');

        $this->client->request('POST', '/student/ai-recommendations');
        $this->assertResponseRedirects('/login');
    }

    public function testLibrarianCannotAccessRecommendationAgentByDefault(): void
    {
        $librarian = $this->createUser('librarian_'.bin2hex(random_bytes(4)), ['ROLE_LIBRARIAN']);
        $this->client->loginUser($librarian);

        $this->client->request('GET', '/student/ai-recommendations');
        $this->assertResponseStatusCodeSame(403);
    }

    public function testStudentCanAccessFrenchRecommendationPageAndNavigationIsPreserved(): void
    {
        $this->client->loginUser($this->student);
        $crawler = $this->client->request('GET', '/student/ai-recommendations');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('h1', 'Recommandation de livres IA');
        $this->assertSelectorTextContains('body', 'Aucune demande pour le moment');
        self::assertCount(1, $crawler->filter('a:contains("Recommandation de livres IA")'));
        self::assertCount(1, $crawler->filter('a:contains("Assistant conversationnel IA")'));
        self::assertCount(1, $crawler->filter('a:contains("Tableau de bord")'));
        self::assertCount(1, $crawler->filter('a:contains("Catalogue")'));
    }

    public function testEmptyRequestValidationWithValidCsrf(): void
    {
        $this->client->loginUser($this->student);
        $fake = new FakeLlmClient();
        $this->setFakeLlm($fake);

        $token = $this->csrfToken('/student/ai-recommendations', 'input[name="_token"]');
        $this->client->request('POST', '/student/ai-recommendations', ['_token' => $token, 'request' => '   ']);

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', 'Veuillez décrire votre demande.');
        self::assertSame([], $fake->calls);
    }

    public function testExcessivelyLongRequestRejectedWithValidCsrf(): void
    {
        $this->client->loginUser($this->student);
        $fake = new FakeLlmClient();
        $this->setFakeLlm($fake);

        $token = $this->csrfToken('/student/ai-recommendations', 'input[name="_token"]');
        $this->client->request('POST', '/student/ai-recommendations', [
            '_token' => $token,
            'request' => str_repeat('a', 2001),
        ]);

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', '2000 caractères');
        self::assertSame([], $fake->calls);
    }

    public function testInvalidCsrfIsDenied(): void
    {
        $this->client->loginUser($this->student);
        $this->setFakeLlm(new FakeLlmClient());

        $this->client->request('POST', '/student/ai-recommendations', ['_token' => 'invalid', 'request' => 'python']);
        $this->assertResponseStatusCodeSame(403);
    }

    public function testValidGroundedRecommendationThroughRealRouteWithMockedLlm(): void
    {
        $book = $this->createBook('Python fonctionnel '.bin2hex(random_bytes(4)));
        $this->client->loginUser($this->student);

        $fake = new FakeLlmClient(json_encode([
            'recommendations' => [
                ['book_id' => $book->getId(), 'reason' => 'Titre réel correspondant à Python.'],
                ['book_id' => 99999999, 'reason' => 'Inconnu.'],
            ],
        ], JSON_THROW_ON_ERROR));
        $this->setFakeLlm($fake);

        $token = $this->csrfToken('/student/ai-recommendations', 'input[name="_token"]');
        $crawler = $this->client->request('POST', '/student/ai-recommendations', [
            '_token' => $token,
            'request' => (string) $book->getTitre(),
        ]);

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', (string) $book->getTitre());
        $this->assertSelectorTextContains('body', 'Auteur Réel');
        $this->assertSelectorTextContains('body', 'Programmation');
        $this->assertSelectorTextContains('body', 'DISPONIBLE');
        $this->assertSelectorTextContains('body', 'Pourquoi ce livre ?');
        self::assertGreaterThanOrEqual(1, $crawler->filter('a[href="/catalogue/book/'.$book->getId().'"]')->count());
        $this->assertSelectorTextNotContains('body', 'Livre inexistant');
        self::assertCount(1, $fake->calls);
    }

    public function testProviderUnavailableStateThroughRealRoute(): void
    {
        $this->createBook('Provider indisponible '.bin2hex(random_bytes(4)));
        $this->client->loginUser($this->student);

        $fake = new FakeLlmClient();
        $fake->exception = new AiProviderUnavailableException(new \RuntimeException('SECRET'));
        $this->setFakeLlm($fake);

        $token = $this->csrfToken('/student/ai-recommendations', 'input[name="_token"]');
        $this->client->request('POST', '/student/ai-recommendations', ['_token' => $token, 'request' => 'provider']);

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', 'Service IA indisponible');
        $this->assertSelectorTextNotContains('body', 'SECRET');
        $this->assertSelectorTextNotContains('body', 'Livre inexistant');
    }

    public function testNoMatchingBooksStateThroughRealRouteWithMockedLlm(): void
    {
        $this->client->loginUser($this->student);
        $fake = new FakeLlmClient();
        $this->setFakeLlm($fake);

        $token = $this->csrfToken('/student/ai-recommendations', 'input[name="_token"]');
        $this->client->request('POST', '/student/ai-recommendations', [
            '_token' => $token,
            'request' => 'xyzzy_no_match_'.bin2hex(random_bytes(5)),
        ]);

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', 'Aucun livre pertinent');
        self::assertSame([], $fake->calls);
    }

    private function setFakeLlm(FakeLlmClient $fake): void
    {
        $this->client->getContainer()->get('test.service_container')->set(\App\Ai\Service\SymfonyPlatformLlmClient::class, $fake);
    }

    private function csrfToken(string $uri, string $selector): string
    {
        $crawler = $this->client->request('GET', $uri);

        return (string) $crawler->filter($selector)->extract(['value'])[0];
    }

    private function createBook(string $title): Book
    {
        /** @var EntityManagerInterface $entityManager */
        $entityManager = $this->client->getContainer()->get(EntityManagerInterface::class);
        $book = (new Book())
            ->setTitre($title)
            ->setIsbn('978'.random_int(1000000000, 9999999999))
            ->setAnnée(new \DateTime('2024-01-01'))
            ->setRésumé('Livre Python réel')
            ->setQuantité(2);

        // Auteur/catégorie réels pour vérifier l'affichage.
        $author = new \App\Entity\Author();
        $author->setPrénom('Auteur')->setNom('Réel')->setBiographie('');
        $category = new \App\Entity\Category();
        $category->setNom('Programmation');
        $book->setAuthor($author);
        $book->setCategory($category);

        $entityManager->persist($author);
        $entityManager->persist($category);
        $entityManager->persist($book);
        $entityManager->flush();

        return $book;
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
