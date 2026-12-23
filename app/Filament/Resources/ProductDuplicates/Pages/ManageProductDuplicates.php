<?php

namespace App\Filament\Resources\ProductDuplicates\Pages;

use App\Filament\Resources\ProductDuplicates\ProductDuplicateResource;
use App\Support\DuplicateFinder;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

class ManageProductDuplicates extends ManageRecords
{
    protected static string $resource = ProductDuplicateResource::class;

    public function getSubheading(): ?string
    {
        return __('admin.product_duplicates.help');
    }

    public function getTabs(): array
    {
        return [
            'pending' => Tab::make(__('admin.product_duplicates.pending'))
                ->modifyQueryUsing(fn (Builder $query) => $query->whereNull('dismissed_at')),
            'dismissed' => Tab::make(__('admin.product_duplicates.dismissed'))
                ->modifyQueryUsing(fn (Builder $query) => $query->whereNotNull('dismissed_at')),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('scan')
                ->label(__('admin.product_duplicates.scan'))
                ->icon(Heroicon::OutlinedMagnifyingGlass)
                ->action(function (DuplicateFinder $finder): void {
                    set_time_limit(300);

                    Notification::make()
                        ->title(__('admin.product_duplicates.scanned', ['count' => $finder->scan()]))
                        ->success()
                        ->send();
                }),
        ];
    }
}
