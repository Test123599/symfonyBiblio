<?php

namespace App\Tests\Ai;

use App\Ai\Contract\LlmClientInterface;

final class FakeLlmClient implements LlmClientInterface
{
    /** @var list<array{systemPrompt:string,messages:array<mixed>,options:array<string,mixed>}> */
    public array $calls = [];

    /** @var list<string> */
    public array $responses = [];
    public ?\Throwable $exception = null;

    public function __construct(string|array $responses = [])
    {
        $this->responses = \is_array($responses) ? array_values($responses) : [$responses];
    }

    public function complete(string $systemPrompt, array $messages, array $options = []): string
    {
        $this->calls[] = [
            'systemPrompt' => $systemPrompt,
            'messages' => $messages,
            'options' => $options,
        ];

        if ($this->exception !== null) {
            throw $this->exception;
        }

        if ($this->responses === []) {
            return '{"recommendations": []}';
        }

        return array_shift($this->responses);
    }
}
