<?php

namespace App\Filament\Resources\Categories\Pages;

use App\Filament\Resources\Categories\CategoryResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Session;

class ListCategories extends ListRecords
{
    protected static string $resource = CategoryResource::class;

    #[Session(key: 'admin.categories.expanded')]
    public array $expanded = [];

    protected function getHeaderActions(): array
    {
        return [
            Action::make('expandAll')
                ->label(__('admin.categories.expand_all'))
                ->icon(Heroicon::OutlinedChevronDoubleDown)
                ->color('gray')
                ->action(fn () => $this->expandAllCategories()),
            Action::make('collapseAll')
                ->label(__('admin.categories.collapse_all'))
                ->icon(Heroicon::OutlinedChevronDoubleUp)
                ->color('gray')
                ->action(fn () => $this->collapseAllCategories()),
            CreateAction::make(),
        ];
    }

    public function toggleCategory(int $categoryId): void
    {
        $this->expanded = in_array($categoryId, $this->expanded, true)
            ? array_values(array_diff($this->expanded, [$categoryId]))
            : [...$this->expanded, $categoryId];
    }

    public function expandAllCategories(): void
    {
        $this->expanded = CategoryResource::parentIds();
    }

    public function collapseAllCategories(): void
    {
        $this->expanded = [];
    }

    public function isExpanded(int $categoryId): bool
    {
        return in_array($categoryId, $this->expanded, true);
    }

    public function collapsesTree(): bool
    {
        return blank($this->getTableSearch())
            && blank($this->getTableFilterState('parent_id')['value'] ?? null)
            && blank($this->getTableFilterState('roots')['value'] ?? null)
            && blank($this->getTableFilterState('trashed')['value'] ?? null);
    }

    public function reorderTable(array $order, int|string|null $draggedRecordKey = null): void
    {
        if (! $this->getTable()->isReorderable()) {
            return;
        }

        CategoryResource::reorderSiblings($order);
    }
}
