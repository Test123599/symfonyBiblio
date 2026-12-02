<?php

namespace App\Tests\Ai;

use App\Ai\Dto\AiMessage;
use App\Ai\Dto\CatalogueBook;
use App\Ai\Dto\ReaderAssistantAnswer;
use App\Ai\Dto\ReaderAssistantRequest;
use App\Ai\Exception\AiProviderUnavailableException;
use App\Ai\Service\LibraryRulesService;
use App\Ai\Service\ReaderAssistantService;
use App\Entity\Book;
use App\Entity\User;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class ReaderAssistantServiceTest extends KernelTestCase
{
    public function testCatalogueQuestionReceivesRealCatalogueInformationAndValidatedReferences(): void
    {
        $book = $this->book(id: 123, title: 'Python débutant', quantity: 0, available: false);
        $fakeLlm = new FakeLlmClient('Ce livre réel est indiqué INDISPONIBLE.');
        $service = $this->service($fakeLlm, [$book]);

        $answer = $service->answer($this->student('a@example.test'), new ReaderAssistantRequest('Ce livre Python est-il disponible ?'));

        self::assertSame(ReaderAssistantAnswer::STATUS_OK, $answer->status);
        self::assertSame('Ce livre réel est indiqué INDISPONIBLE.', $answer->message);
        self::assertSame([$book], $answer->books);

        $prompt = $fakeLlm->calls[0]['messages'][\count($fakeLlm->calls[0]['messages']) - 1]->content;
        self::assertStringContainsString('Python débutant', $prompt);
        self::assertStringContainsString('"quantite":0', $prompt);
        self::assertStringContainsString('INDISPONIBLE', $prompt);
    }

    public function testCatalogueListingIsBuiltDirectlyFromDatabaseWithoutLlm(): void
    {
        $available = $this->book(id: 1, title: 'Princess', quantity: 3, available: true);
        $unavailable = $this->book(id: 2, title: 'la vie', quantity: 0, available: false);

        // Le faux LLM renvoie volontairement des livres fictifs : s'il était appelé,
        // ces titres apparaîtraient dans la réponse. Le test prouve qu'il ne l'est pas.
        $fakeLlm = new FakeLlmClient('Le Petit Prince, Le Comte de Monte-Cristo, Le Golem');
        $service = $this->service($fakeLlm, [$available, $unavailable]);

        $answer = $service->answer(
            $this->student(),
            new ReaderAssistantRequest('Quels sont les livres réellement enregistrés dans le catalogue de ma bibliothèque ? Donne-moi leurs titres exacts et leur disponibilité actuelle.'),
        );

        self::assertSame(ReaderAssistantAnswer::STATUS_OK, $answer->status);
        self::assertSame([], $fakeLlm->calls, 'Le LLM ne doit jamais générer une liste factuelle du catalogue.');
        self::assertSame([$available, $unavailable], $answer->books);

        self::assertStringContainsString('Princess', $answer->message);
        self::assertStringContainsString('la vie', $answer->message);
        self::assertStringContainsString('Quantité disponible : 3', $answer->message);
        self::assertStringContainsString('Quantité disponible : 0', $answer->message);
        self::assertStringContainsString(Book::STATUS_AVAILABLE, $answer->message);
        self::assertStringContainsString(Book::STATUS_UNAVAILABLE, $answer->message);
        self::assertStringContainsString('bien enregistré', $answer->message);

        foreach (['Le Petit Prince', 'Le Comte de Monte-Cristo', 'Le Golem'] as $inventedTitle) {
            self::assertStringNotContainsString($inventedTitle, $answer->message);
        }
    }

    public function testSeveralCatalogueListingPhrasingsNeverCallLlm(): void
    {
        $book = $this->book(id: 7, title: 'Livre Réel Unique', quantity: 1, available: true);

        foreach ([
            'Quels sont les livres enregistrés ?',
            'Donne-moi la liste des livres.',
            'Présente les livres disponibles.',
            'Que contient la bibliothèque ?',
            'Quels livres contient la bibliothèque ?',
        ] as $question) {
            $fakeLlm = new FakeLlmClient('Titre inventé');
            $answer = $this->service($fakeLlm, [$book])->answer($this->student(), new ReaderAssistantRequest($question));

            self::assertSame([], $fakeLlm->calls, 'Le LLM ne doit pas être appelé pour : '.$question);
            self::assertStringContainsString('Livre Réel Unique', $answer->message, $question);
            self::assertStringNotContainsString('Titre inventé', $answer->message, $question);
        }
    }

    public function testEmptyCatalogueIsReportedAsEmptyWithoutInventingBooks(): void
    {
        $fakeLlm = new FakeLlmClient('Le Petit Prince');
        $service = $this->service($fakeLlm, []);

        $answer = $service->answer(
            $this->student(),
            new ReaderAssistantRequest('Donne-moi la liste des livres du catalogue.'),
        );

        self::assertSame(ReaderAssistantAnswer::STATUS_OK, $answer->status);
        self::assertSame([], $answer->books);
        self::assertSame([], $fakeLlm->calls);
        self::assertStringContainsString('aucun livre enregistré', $answer->message);
        self::assertStringContainsString('vide', $answer->message);
        self::assertStringNotContainsString('Le Petit Prince', $answer->message);
    }

    public function testBorrowingAndReservationQuestionsReceiveRealApplicationRules(): void
    {
        $fakeLlm = new FakeLlmClient('Voici les règles.');
        $service = $this->service($fakeLlm, []);

        $service->answer($this->student(), new ReaderAssistantRequest('Comment réserver et emprunter ? Combien de temps ?'));

        $prompt = $fakeLlm->calls[0]['messages'][\count($fakeLlm->calls[0]['messages']) - 1]->content;
        self::assertStringContainsString('24 heures', $prompt);
        self::assertStringContainsString('ROLE_STUDENT', $prompt);
        self::assertStringContainsString('ROLE_LIBRARIAN', $prompt);
        self::assertStringContainsString('aucune règle externe', $prompt);
        self::assertStringContainsString('aucune amende', $prompt);
        self::assertStringContainsString('Annulation réservation', $prompt);
        self::assertStringContainsString('Retour', $prompt);
    }

    public function testUnknownRulesAreNotInventedAndPromptRequiresExplicitUnknown(): void
    {
        $fakeLlm = new FakeLlmClient("Cette information n'est pas spécifiée dans l'application.");
        $answer = $this->service($fakeLlm, [])->answer($this->student(), new ReaderAssistantRequest('Quelle amende exacte ?'));

        self::assertStringContainsString('spécifiée', $answer->message);
        self::assertStringContainsString("N'invente jamais", $fakeLlm->calls[0]['systemPrompt']);
        self::assertStringContainsString('aucune amende', implode("\n", (new LibraryRulesService())->rules()));
    }

    public function testConversationalQuestionsKeepLlmButForbidInventedBookData(): void
    {
        $fakeLlm = new FakeLlmClient('Réponse conversationnelle.');
        $service = $this->service($fakeLlm, []);

        $answer = $service->answer(
            $this->student(),
            new ReaderAssistantRequest('Comment fonctionne l’emprunt d’un livre ?'),
        );

        self::assertSame(ReaderAssistantAnswer::STATUS_OK, $answer->status);
        self::assertCount(1, $fakeLlm->calls, 'Une question conversationnelle doit toujours utiliser le LLM.');

        $systemPrompt = $fakeLlm->calls[0]['systemPrompt'];
        self::assertStringContainsString('Ne cite AUCUN titre de livre', $systemPrompt);
        self::assertStringContainsString('connaissances générales', $systemPrompt);
        self::assertStringContainsString('aucun exemple', $systemPrompt);
    }

    public function testFollowUpConversationContextIsMaintained(): void
    {
        $fakeLlm = new FakeLlmClient(['Première réponse.', 'Réponse de suivi.']);
        $store = new ArrayConversationStore();
        $service = $this->service($fakeLlm, [], $store);
        $student = $this->student();

        $first = $service->answer($student, new ReaderAssistantRequest('Le livre Python est-il disponible ?'));
        $second = $service->answer($student, new ReaderAssistantRequest('Et sa date de retour ?'));

        self::assertSame(ReaderAssistantAnswer::STATUS_OK, $first->status);
        self::assertSame(ReaderAssistantAnswer::STATUS_OK, $second->status);
        self::assertCount(4, $second->conversation);

        $secondCallMessages = $fakeLlm->calls[1]['messages'];
        self::assertCount(3, $secondCallMessages);
        self::assertSame('Le livre Python est-il disponible ?', $secondCallMessages[0]->content);
        self::assertSame('Première réponse.', $secondCallMessages[1]->content);
        self::assertSame(AiMessage::ROLE_ASSISTANT, $secondCallMessages[1]->role);
        self::assertStringContainsString('Et sa date de retour ?', $secondCallMessages[2]->content);
    }

    public function testConversationPrivacyBetweenStudents(): void
    {
        $fakeLlm = new FakeLlmClient(['Réponse privée.', 'Autre réponse.']);
        $store = new ArrayConversationStore();
        $service = $this->service($fakeLlm, [], $store);
        $alice = $this->student('alice@example.test');
        $bob = $this->student('bob@example.test');

        $service->answer($alice, new ReaderAssistantRequest('Message privé Alice'));

        self::assertSame([], $service->conversation($bob));
        self::assertNotSame([], $service->conversation($alice));
        self::assertStringNotContainsString('Message privé Alice', json_encode($service->conversation($bob)));
        self::assertStringNotContainsString('alice@example.test', json_encode($fakeLlm->calls));

        $service->answer($bob, new ReaderAssistantRequest('Question Bob'));
        $bobPrompt = json_encode($fakeLlm->calls[1]['messages']);
        self::assertStringNotContainsString('Message privé Alice', $bobPrompt);
        self::assertStringNotContainsString('Réponse privée.', $bobPrompt);
        self::assertStringNotContainsString('alice@example.test', $bobPrompt);
    }

    public function testConversationCanBeClearedForOwnUserOnly(): void
    {
        $fakeLlm = new FakeLlmClient('Réponse.');
        $store = new ArrayConversationStore();
        $service = $this->service($fakeLlm, [], $store);
        $alice = $this->student('alice@example.test');
        $bob = $this->student('bob@example.test');

        $service->answer($alice, new ReaderAssistantRequest('Bonjour'));
        $service->clearConversation($bob);
        self::assertNotSame([], $service->conversation($alice));

        $service->clearConversation($alice);
        self::assertSame([], $service->conversation($alice));
    }

    public function testEmptyAndTooLongMessagesAreRejectedBeforeLlm(): void
    {
        $fakeLlm = new FakeLlmClient();
        $service = $this->service($fakeLlm, []);

        $empty = $service->answer($this->student(), new ReaderAssistantRequest('   '));
        self::assertSame(ReaderAssistantAnswer::STATUS_INVALID_REQUEST, $empty->status);

        $tooLong = $service->answer($this->student(), new ReaderAssistantRequest(str_repeat('a', ReaderAssistantRequest::MAX_LENGTH + 1)));
        self::assertSame(ReaderAssistantAnswer::STATUS_TOO_LONG, $tooLong->status);
        self::assertSame([], $fakeLlm->calls);
    }

    public function testProviderUnavailableIsSafeAndNotStored(): void
    {
        $fakeLlm = new FakeLlmClient();
        $fakeLlm->exception = new AiProviderUnavailableException(new \RuntimeException('API key secret / internal URL'));
        $store = new ArrayConversationStore();
        $service = $this->service($fakeLlm, [], $store);
        $student = $this->student();

        $answer = $service->answer($student, new ReaderAssistantRequest('Comment emprunter ?'));

        self::assertSame(ReaderAssistantAnswer::STATUS_PROVIDER_UNAVAILABLE, $answer->status);
        self::assertFalse($answer->providerAvailable);
        self::assertStringNotContainsString('secret', $answer->message);
        self::assertStringNotContainsString('internal URL', $answer->message);
        self::assertSame([], $service->conversation($student));
    }

    public function testProviderTimeoutIsSafeAndNotStored(): void
    {
        $fakeLlm = new FakeLlmClient();
        $fakeLlm->exception = new \App\Ai\Exception\AiProviderTimeoutException(new \RuntimeException('Idle timeout reached for secret-url'));
        $store = new ArrayConversationStore();
        $service = $this->service($fakeLlm, [], $store);
        $student = $this->student();

        $answer = $service->answer($student, new ReaderAssistantRequest('Comment emprunter ?'));

        self::assertSame(ReaderAssistantAnswer::STATUS_PROVIDER_UNAVAILABLE, $answer->status);
        self::assertFalse($answer->providerAvailable);
        self::assertStringNotContainsString('secret-url', $answer->message);
        self::assertStringNotContainsString('timeout', strtolower($answer->message));
        self::assertStringNotContainsString('Idle timeout', $answer->message);
        self::assertSame([], $service->conversation($student));
    }

    public function testSuccessfulResponseUsesRealProviderAnswer(): void
    {
        $fakeLlm = new FakeLlmClient('Réponse réelle du fournisseur IA.');
        $service = $this->service($fakeLlm, []);

        $answer = $service->answer($this->student(), new ReaderAssistantRequest('Bonjour'));

        self::assertSame(ReaderAssistantAnswer::STATUS_OK, $answer->status);
        self::assertSame('Réponse réelle du fournisseur IA.', $answer->message);
        self::assertTrue($answer->providerAvailable);
        self::assertNotSame([], $answer->conversation);
    }

    public function testOnlyStudentsCanUseAssistant(): void
    {
        $fakeLlm = new FakeLlmClient();
        $service = $this->service($fakeLlm, []);
        $librarian = (new User())->setEmail('lib@example.test')->setRoles(['ROLE_LIBRARIAN'])->setPassword('x');

        $answer = $service->answer($librarian, new ReaderAssistantRequest('Bonjour'));
        self::assertSame(ReaderAssistantAnswer::STATUS_FORBIDDEN, $answer->status);
        self::assertSame([], $fakeLlm->calls);
    }

    /** @param list<CatalogueBook> $books */
    private function service(FakeLlmClient $fakeLlm, array $books, ?ArrayConversationStore $store = null): ReaderAssistantService
    {
        return new ReaderAssistantService(
            new FakeCatalogueRetrievalService($books),
            $store ?? new ArrayConversationStore(),
            $fakeLlm,
            new LibraryRulesService(),
        );
    }

    private function student(string $email = 'student@example.test'): User
    {
        return (new User())->setEmail($email)->setRoles(['ROLE_STUDENT'])->setPassword('hashed-password');
    }

    private function book(int $id, string $title, int $quantity, bool $available): CatalogueBook
    {
        return new CatalogueBook(
            id: $id,
            title: $title,
            author: 'Auteur Réel',
            category: 'Programmation',
            publisher: 'Éditeur Réel',
            isbn: '9780000000000',
            summary: 'Résumé réel',
            quantity: $quantity,
            available: $available,
            availability: $available ? Book::STATUS_AVAILABLE : Book::STATUS_UNAVAILABLE,
            year: 2024,
        );
    }
}
