<?php

namespace App\Services\Syllabus;

use App\Models\SyllabusItem;
use Illuminate\Support\Collection;

/** The items of one version in teaching order. */
final class Outline
{
    /** Unit, chapter, lesson, part: deeper than this is hard to read on a phone. */
    public const MAX_DEPTH = 4;

    /** @var list<OutlineNode> */
    public readonly array $nodes;

    /** @param Collection<int, SyllabusItem> $items */
    public function __construct(Collection $items)
    {
        $nodes = [];
        $children = $items->sortBy([['position', 'asc'], ['id', 'asc']])->groupBy(fn (SyllabusItem $item): int => (int) $item->parent_id);

        $walk = function (int $parentId, ?OutlineNode $parent) use (&$walk, &$nodes, $children): void {
            foreach ($children->get($parentId, collect())->values() as $index => $item) {
                $node = new OutlineNode(
                    item: $item,
                    depth: $parent === null ? 0 : $parent->depth + 1,
                    number: ($parent === null ? '' : $parent->number.'.').($index + 1),
                    isTopic: ! $children->has($item->id),
                    isActive: $item->is_active && ($parent === null || $parent->isActive),
                    from: $item->planned_from ?? ($item->planned_to === null ? $parent?->from : null),
                    to: $item->planned_to ?? ($item->planned_from === null ? $parent?->to : null),
                    path: $parent === null ? [] : [...$parent->path, $parent->item->title],
                );
                $nodes[] = $node;
                $walk($item->id, $node);
            }
        };
        $walk(0, null);
        $this->nodes = $nodes;
    }

    /** @return list<OutlineNode> What is taught, in order. */
    public function topics(): array
    {
        return array_values(array_filter($this->nodes, fn (OutlineNode $node): bool => $node->isTopic && $node->isActive));
    }

    public function find(int $itemId): ?OutlineNode
    {
        foreach ($this->nodes as $node) {
            if ($node->item->id === $itemId) {
                return $node;
            }
        }

        return null;
    }
}
