<?php

declare(strict_types=1);

namespace ArabyHost\DomainReseller;

/** The API could not be reached, or did not answer in time. A purchase can be sent again with the same request id. */
final class NoAnswerException extends DomainResellerException
{
    public function __construct(string $message)
    {
        parent::__construct('no_answer', $message);
    }
}
