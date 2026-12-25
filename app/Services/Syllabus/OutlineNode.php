<?php

namespace App\Services\Syllabus;

use App\Models\SyllabusItem;
use Carbon\CarbonImmutable;

/** One line of an outline, in its place. */
final readonly class OutlineNode
{
    /**
     * @param  string  $number  "2.1.3"
     * @param  bool  $isTopic  Nothing is under it, so it is what gets taught.
     * @param  bool  $isActive  It and everything above it are in use.
     * @param  CarbonImmutable|null  $from  Its own first day, or that of the heading above.
     * @param  list<string>  $path  The headings above it.
     */
    public function __construct(
        public SyllabusItem $item,
        public int $depth,
        public string $number,
        public bool $isTopic,
        public bool $isActive,
        public ?CarbonImmutable $from,
        public ?CarbonImmutable $to,
        public array $path,
    ) {}
}
