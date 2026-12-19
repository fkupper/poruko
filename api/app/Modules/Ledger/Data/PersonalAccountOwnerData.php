<?php

namespace App\Modules\Ledger\Data;

/**
 * A member's personal accounts within one space.
 */
final readonly class PersonalAccountOwnerData
{
    public function __construct(
        public int $ledgerId,
        public int $ownerId,
    ) {}
}
