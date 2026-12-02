<?php

namespace App\Ai\Contract;

use App\Ai\Dto\AiMessage;
use App\Entity\User;

/**
 * Stockage de conversation isolé par étudiant.
 */
interface ConversationStoreInterface
{
    /** @return list<AiMessage> */
    public function load(User $student): array;

    public function appendExchange(User $student, string $userMessage, string $assistantMessage): void;

    public function clear(User $student): void;
}
