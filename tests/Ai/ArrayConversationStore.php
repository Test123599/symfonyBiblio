<?php

namespace App\Tests\Ai;

use App\Ai\Contract\ConversationStoreInterface;
use App\Ai\Dto\AiMessage;
use App\Entity\User;

final class ArrayConversationStore implements ConversationStoreInterface
{
    /** @var array<string, list<AiMessage>> */
    public array $conversations = [];

    public function load(User $student): array
    {
        return $this->conversations[$this->key($student)] ?? [];
    }

    public function appendExchange(User $student, string $userMessage, string $assistantMessage): void
    {
        $key = $this->key($student);
        $this->conversations[$key][] = AiMessage::user($userMessage);
        $this->conversations[$key][] = AiMessage::assistant($assistantMessage);
    }

    public function clear(User $student): void
    {
        unset($this->conversations[$this->key($student)]);
    }

    private function key(User $student): string
    {
        return (string) ($student->getId() ?? $student->getUserIdentifier());
    }
}
