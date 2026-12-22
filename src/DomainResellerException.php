<?php

declare(strict_types=1);

namespace ArabyHost\DomainReseller;

/**
 * The API answered with an error. Decide by `$reason` (`insufficient_balance`, `not_available`, …), never by the message.
 * All of them: https://arabyhost.com/en/domain-reseller/docs/
 */
class DomainResellerException extends \RuntimeException
{
    /** @param array<string, mixed> $details the whole error: price, balance, fields, retry_after, order… */
    public function __construct(
        public readonly string $reason,
        string $message,
        public readonly int $status = 0,
        public readonly array $details = [],
    ) {
        parent::__construct($message, $status);
    }
}
