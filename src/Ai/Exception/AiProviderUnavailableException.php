<?php

namespace App\Ai\Exception;

/**
 * Erreur sûre présentée à l'utilisateur sans détail interne ni secret.
 */
class AiProviderUnavailableException extends \RuntimeException
{
    public const DEFAULT_MESSAGE = 'Le service d’IA est actuellement indisponible.';

    public function __construct(?\Throwable $previous = null, ?string $message = null)
    {
        parent::__construct($message ?? self::DEFAULT_MESSAGE, 0, $previous);
    }
}
