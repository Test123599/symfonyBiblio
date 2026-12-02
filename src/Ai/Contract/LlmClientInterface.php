<?php

namespace App\Ai\Contract;

use App\Ai\Dto\AiMessage;

/**
 * Fournisseur LLM commun aux agents IA.
 *
 * Les implémentations ne reçoivent jamais d'entité Doctrine, ne peuvent exécuter
 * ni SQL ni outil, et ne doivent jamais persister de donnée applicative.
 */
interface LlmClientInterface
{
    /**
     * @param list<AiMessage> $messages historique conversationnel, sans donnée personnelle superflue
     * @param array<string, mixed> $options options non sensibles transmises au provider
     *
     * @throws \App\Ai\Exception\AiProviderUnavailableException
     */
    public function complete(string $systemPrompt, array $messages, array $options = []): string;
}
