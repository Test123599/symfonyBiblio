<?php

namespace App\Ai\Service;

use App\Ai\Contract\ConversationStoreInterface;
use App\Ai\Dto\AiMessage;
use App\Entity\User;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Conversation en session Symfony, sans table dédiée et isolée par utilisateur.
 */
final class SessionConversationStore implements ConversationStoreInterface
{
    private const SESSION_PREFIX = 'app.reader_assistant.';
    private const MAX_MESSAGES = 20;
    private const MAX_MESSAGE_LENGTH = 2000;

    public function __construct(
        private readonly RequestStack $requestStack,
    ) {
    }

    /** @return list<AiMessage> */
    public function load(User $student): array
    {
        try {
            $rawMessages = $this->requestStack->getSession()->get($this->key($student), []);
        } catch (\Throwable) {
            return [];
        }

        if (!\is_array($rawMessages)) {
            return [];
        }

        $messages = [];

        foreach ($rawMessages as $rawMessage) {
            if (!\is_array($rawMessage)) {
                continue;
            }

            $role = $rawMessage['role'] ?? null;
            $content = $rawMessage['content'] ?? null;

            if (!\is_string($content)) {
                continue;
            }

            if ($role === AiMessage::ROLE_USER) {
                $messages[] = AiMessage::user(mb_substr($content, 0, self::MAX_MESSAGE_LENGTH));
            } elseif ($role === AiMessage::ROLE_ASSISTANT) {
                $messages[] = AiMessage::assistant(mb_substr($content, 0, self::MAX_MESSAGE_LENGTH));
            }
        }

        return \array_slice($messages, -self::MAX_MESSAGES);
    }

    public function appendExchange(User $student, string $userMessage, string $assistantMessage): void
    {
        $messages = $this->load($student);
        $messages[] = AiMessage::user(mb_substr($userMessage, 0, self::MAX_MESSAGE_LENGTH));
        $messages[] = AiMessage::assistant(mb_substr($assistantMessage, 0, self::MAX_MESSAGE_LENGTH));
        $messages = \array_slice($messages, -self::MAX_MESSAGES);

        try {
            $this->requestStack->getSession()->set(
                $this->key($student),
                array_map(
                    static fn (AiMessage $message): array => ['role' => $message->role, 'content' => $message->content],
                    $messages,
                ),
            );
        } catch (\Throwable) {
            // Sans session, la conversation reste vide ; aucune fuite cross-user.
        }
    }

    public function clear(User $student): void
    {
        try {
            $this->requestStack->getSession()->remove($this->key($student));
        } catch (\Throwable) {
            // Rien à nettoyer sans session.
        }
    }

    private function key(User $student): string
    {
        $identity = $student->getId() !== null
            ? 'id-'.(string) $student->getId()
            : 'identifier-'.hash('sha256', $student->getUserIdentifier());

        return self::SESSION_PREFIX.$identity;
    }
}
