<?php

namespace App\Ai\Contract;

use App\Ai\Dto\ReaderAssistantAnswer;
use App\Ai\Dto\ReaderAssistantRequest;
use App\Entity\User;

/**
 * Agent 2 : assistance conversationnelle, strictement informative.
 */
interface ReaderAssistantInterface
{
    public function answer(User $student, ReaderAssistantRequest $request): ReaderAssistantAnswer;

    /** @return list<\App\Ai\Dto\AiMessage> */
    public function conversation(User $student): array;

    public function clearConversation(User $student): void;
}
