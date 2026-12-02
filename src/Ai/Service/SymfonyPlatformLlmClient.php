<?php

namespace App\Ai\Service;

use App\Ai\Contract\LlmClientInterface;
use App\Ai\Dto\AiMessage;
use App\Ai\Exception\AiProviderTimeoutException;
use App\Ai\Exception\AiProviderUnavailableException;
use Symfony\AI\Platform\Message\Message;
use Symfony\AI\Platform\Message\MessageBag;
use Symfony\AI\Platform\PlatformInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\TimeoutExceptionInterface;

/**
 * Adaptateur Symfony AI Platform, commun aux deux agents.
 *
 * Le fournisseur réel (Symfony AI Platform) est injecté par le conteneur.
 * Toute panne, absence de provider, timeout HTTP ou réponse invalide est
 * convertie en AiProviderUnavailableException sûre : aucun message interne,
 * clé, URL ou détail provider n'est exposé. Aucune réponse n'est simulée.
 */
final class SymfonyPlatformLlmClient implements LlmClientInterface
{
    public function __construct(
        #[Autowire('%env(AI_MODEL)%')]
        private readonly string $model,
        // Alias commun exposé par Symfony AI (ex. ai.traceable_platform.ollama).
        // Nullable : le provider peut être absent sans faire échouer la compilation.
        private readonly ?PlatformInterface $platform = null,
    ) {
    }

    public function complete(string $systemPrompt, array $messages, array $options = []): string
    {
        if (!$this->platform instanceof PlatformInterface) {
            throw new AiProviderUnavailableException();
        }

        if (trim($this->model) === '') {
            throw new AiProviderUnavailableException();
        }

        $messageBag = new MessageBag(Message::forSystem($systemPrompt));

        foreach ($messages as $message) {
            if (!$message instanceof AiMessage) {
                continue;
            }

            $messageBag->add($message->role === AiMessage::ROLE_ASSISTANT
                ? Message::ofAssistant($message->content)
                : Message::ofUser($message->content));
        }

        try {
            $text = $this->platform->invoke(
                $this->model,
                $messageBag,
                array_merge([
                    'temperature' => 0.1,
                    'max_output_tokens' => 1400,
                ], $options),
            )->asText();
        } catch (AiProviderUnavailableException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            // Ne pas exposer message/clé/provider/URL interne à l'étudiant ni dans les pages.
            if ($this->isTimeout($exception)) {
                throw new AiProviderTimeoutException($exception);
            }

            throw new AiProviderUnavailableException($exception);
        }

        if (trim($text) === '') {
            throw new AiProviderUnavailableException();
        }

        return $text;
    }

    /** Détecte un timeout HTTP dans la chaîne d'exceptions (provider peut l'encapsuler). */
    private function isTimeout(\Throwable $exception): bool
    {
        $current = $exception;

        while ($current !== null) {
            if ($current instanceof TimeoutExceptionInterface) {
                return true;
            }

            // Certains clients lèvent une exception de transport « timeout » sans implémenter l'interface.
            if (str_contains(strtolower($current::class), 'timeout')) {
                return true;
            }

            $current = $current->getPrevious();
        }

        return false;
    }
}
