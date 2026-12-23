<?php

declare(strict_types=1);

namespace App\Common\Trait;

use App\Common\Exception\AbstractBusinessException;

/**
 * @template TParent of object
 * @template TItem of object
 * @template TDto of object
 */
trait ChecklistSynchronizationTrait
{
    /**
     * @param array<int, TDto> $items
     * @return list<TDto>
     */
    private function sortByPosition(array $items): array
    {
        usort($items, static fn ($left, $right): int => $left->position <=> $right->position);

        return $items;
    }

    /**
     * @param TParent $parent
     * @param array<int, TDto> $checklistItems
     */
    private function createChecklistItems(object $parent, array $checklistItems): void
    {
        foreach ($this->sortByPosition($checklistItems) as $index => $itemDto) {
            $this->create($parent, $itemDto, $index + 1);
        }
    }

    /**
     * @template TConflict of AbstractBusinessException
     * @param TParent $parent
     * @param iterable<TItem> $existingItems
     * @param array<int, TDto> $checklistItems
     * @param list<string> $removedChecklistItemIds
     * @param class-string<TConflict> $conflictException
     * @throws TConflict
     */
    private function synchronizeChecklistItems(
        object $parent,
        iterable $existingItems,
        array $checklistItems,
        array $removedChecklistItemIds,
        string $conflictException,
    ): void {
        $remaining = [];
        foreach ($existingItems as $item) {
            $remaining[$item->getId()] = $item;
        }

        foreach ($this->sortByPosition($checklistItems) as $index => $itemDto) {
            if ($itemDto->id === null) {
                $this->create($parent, $itemDto, $index + 1);
                continue;
            }

            $item = $remaining[$itemDto->id] ?? throw new $conflictException();
            unset($remaining[$itemDto->id]);

            $this->update($item, $itemDto, $index + 1);
        }

        foreach ($removedChecklistItemIds as $id) {
            $item = $remaining[$id] ?? throw new $conflictException();
            unset($remaining[$id]);
            $this->delete($item);
        }

        if ($remaining !== []) {
            throw new $conflictException();
        }
    }
}
