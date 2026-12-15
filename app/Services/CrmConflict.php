<?php

namespace App\Services;

use RuntimeException;

/**
 * A save was refused because the data changed underneath it:
 *   changed   — someone else saved the same record first
 *   duplicate — invoice no. / student ST ID already used by another record
 *   overpaid  — payments would exceed the invoice total (collected twice)
 */
class CrmConflict extends RuntimeException
{
    /** @param string[] $keys */
    public function __construct(public readonly string $reason, public readonly array $keys)
    {
        parent::__construct("Conflict ($reason): ".implode(', ', $keys));
    }
}
