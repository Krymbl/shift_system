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
     * @param TParent $parent
     * @param list<TDto> $checklistItems
     */
    private function createChecklistItems(object $parent, array $checklistItems): void
    {
        $position = 1;
        foreach ($checklistItems as $itemDto) {
            $this->create($parent, $itemDto, $position++);
        }
    }

    /**
     * @template TConflict of AbstractBusinessException
     * @param TParent $parent
     * @param iterable<TItem> $existingItems
     * @param list<TDto> $checklistItems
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

        $position = 1;
        foreach ($checklistItems as $itemDto) {
            if ($itemDto->id === null) {
                $this->create($parent, $itemDto, $position++);
                continue;
            }

            $item = $remaining[$itemDto->id] ?? throw new $conflictException();
            unset($remaining[$itemDto->id]);

            $this->update($item, $itemDto, $position++);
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
