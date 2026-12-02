<?php

namespace App\Ai\Exception;

/**
 * Le fournisseur IA n'a pas répondu dans le délai HTTP imparti.
 *
 * Sous-classe de AiProviderUnavailableException : tout appelant qui gère déjà
 * l'indisponibilité du fournisseur gère aussi les timeouts, sans détail interne.
 */
final class AiProviderTimeoutException extends AiProviderUnavailableException
{
    public const DEFAULT_MESSAGE = 'Le service d’IA n’a pas répondu dans le délai imparti. Aucune réponse IA n’est simulée.';

    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct($previous, self::DEFAULT_MESSAGE);
    }
}
