<?php

namespace App\Models;

/**
 * A new residence application (or its approval) would clash with a stay the
 * student already has. $detail says what it clashes with so the API can tell the
 * student which dates are taken and from when an extension may start.
 */
class ResidenceStayConflict extends \DomainException
{
    /** @param array<string, mixed> $detail */
    public function __construct(string $code, public readonly array $detail = [])
    {
        parent::__construct($code);
    }
}
