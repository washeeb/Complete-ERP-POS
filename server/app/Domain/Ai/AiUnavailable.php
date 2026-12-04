<?php

namespace App\Domain\Ai;

use App\Domain\Support\DomainException;

/**
 * The AI cannot answer (switched off, over budget, local model not running…); the message says why, in plain words.
 * $reason, when the AI service itself refused (busy, limit, key, unreachable, error): pages that keep the service's name
 * out of sight (Ask your business) word it themselves; the message, naming the service, goes to the AI usage log.
 */
final class AiUnavailable extends DomainException
{
    public function __construct(string $message, public readonly ?string $reason = null)
    {
        parent::__construct($message, 'ai_unavailable');
    }
}
