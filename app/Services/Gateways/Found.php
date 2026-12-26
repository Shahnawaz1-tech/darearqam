<?php

namespace App\Services\Gateways;

/** What a gateway told this server about one payment. */
final readonly class Found
{
    public const PAID = 'paid';

    /** Not finished, or not known yet. */
    public const OPEN = 'open';

    public const FAILED = 'failed';

    /** Paid and then changed: given back, disputed. A person has to look. */
    public const CHANGED = 'changed';

    public function __construct(
        public string $state,
        /** Our own number, as the gateway knows it. */
        public string $reference = '',
        /** In paisa. Null when the gateway does not tell it at all. */
        public ?int $paisa = null,
        public string $currency = 'PKR',
        /** The number to look for in the gateway's own list. */
        public ?string $receipt = null,
    ) {}

    /** The first thing that does not fit, or null when all of it does. */
    public function mismatch(string $reference, int $rupees): ?string
    {
        return match (true) {
            $this->state === self::CHANGED => 'changed',
            ! hash_equals($reference, $this->reference) => 'reference',
            $this->currency !== 'PKR' => 'currency',
            $this->paisa !== null && $this->paisa !== $rupees * 100 => 'amount',
            default => null,
        };
    }
}
