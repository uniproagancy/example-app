<?php

namespace App\Filament\Resources\ProductDuplicates;

use App\Filament\Resources\ProductDuplicates\Pages\ManageProductDuplicates;
use App\Filament\Resources\Products\ProductResource;
use App\Filament\Support\AdminOnly;
use App\Filament\Support\HasAdminLabels;
use App\Filament\Support\MergeActions;
use App\Models\Product;
use App\Models\ProductDuplicate;
use App\Support\ProductMerger;
use BackedEnum;
use DomainException;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class ProductDuplicateResource extends Resource
{
    use AdminOnly;
    use HasAdminLabels;

    protected static string $labelKey = 'product_duplicates';

    protected static string $groupKey = 'catalog';

    protected static ?string $model = ProductDuplicate::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLink;

    protected static ?int $navigationSort = 8;

    public static function getNavigationBadge(): ?string
    {
        $pending = ProductDuplicate::query()->pending()->count();

        return $pending > 0 ? (string) $pending : null;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->open()->with([
            'firstProduct.kaTranslation', 'firstProduct.coverImage', 'firstProduct.offers.supplier',
            'secondProduct.kaTranslation', 'secondProduct.coverImage', 'secondProduct.offers.supplier',
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort(fn (Builder $query): Builder => $query->orderByDesc('score')->orderBy('id'))
            ->columns([
                ...static::productColumns('firstProduct', __('admin.product_duplicates.first')),
                ...static::productColumns('secondProduct', __('admin.product_duplicates.second')),
                TextColumn::make('differences')
                    ->label(__('admin.product_duplicates.differences'))
                    ->badge()
                    ->color('warning')
                    ->placeholder(__('admin.product_duplicates.same')),
            ])
            ->recordActions([
                static::keepAction('keepFirst', 'firstProduct', 'secondProduct', __('admin.product_duplicates.keep_first')),
                static::keepAction('keepSecond', 'secondProduct', 'firstProduct', __('admin.product_duplicates.keep_second')),
                Action::make('dismiss')
                    ->label(__('admin.product_duplicates.dismiss'))
                    ->icon(Heroicon::OutlinedXMark)
                    ->color('gray')
                    ->visible(fn (ProductDuplicate $record): bool => $record->dismissed_at === null)
                    ->action(fn (ProductDuplicate $record) => $record->update(['dismissed_at' => now()])),
                Action::make('reopen')
                    ->label(__('admin.product_duplicates.reopen'))
                    ->icon(Heroicon::OutlinedArrowUturnLeft)
                    ->color('gray')
                    ->visible(fn (ProductDuplicate $record): bool => $record->dismissed_at !== null)
                    ->action(fn (ProductDuplicate $record) => $record->update(['dismissed_at' => null])),
            ])
            ->toolbarActions([
                BulkAction::make('mergeSelected')
                    ->label(__('admin.product_duplicates.merge_selected'))
                    ->icon(Heroicon::OutlinedLink)
                    ->requiresConfirmation()
                    ->modalDescription(__('admin.product_duplicates.merge_selected_help'))
                    ->action(fn (Collection $records) => static::mergeSelected($records))
                    ->deselectRecordsAfterCompletion(),
                BulkAction::make('dismissSelected')
                    ->label(__('admin.product_duplicates.dismiss'))
                    ->icon(Heroicon::OutlinedXMark)
                    ->color('gray')
                    ->action(fn (Collection $records) => $records->each->update(['dismissed_at' => now()]))
                    ->deselectRecordsAfterCompletion(),
            ])
            ->emptyStateHeading(__('admin.product_duplicates.empty'))
            ->emptyStateDescription(__('admin.product_duplicates.empty_help'));
    }

    protected static function productColumns(string $relation, string $label): array
    {
        return [
            ImageColumn::make($relation.'.coverImage.path')
                ->label('')
                ->disk('public')
                ->imageHeight(56)
                ->square(),
            TextColumn::make($relation.'.kaTranslation.name')
                ->label($label)
                ->description(fn (ProductDuplicate $record): string => MergeActions::summary($record->{$relation}))
                ->url(fn (ProductDuplicate $record): string => ProductResource::getUrl('edit', ['record' => $record->{$relation}]), shouldOpenInNewTab: true)
                ->searchable(query: fn (Builder $query, string $search) => $query->orWhereHas($relation.'.translations', fn (Builder $names) => $names->where('name', 'like', "%{$search}%")))
                ->wrap(),
        ];
    }

    protected static function keepAction(string $name, string $main, string $duplicate, string $label): Action
    {
        return Action::make($name)
            ->label($label)
            ->icon(Heroicon::OutlinedLink)
            ->requiresConfirmation()
            ->modalHeading(__('admin.product_duplicates.merge'))
            ->modalDescription(fn (ProductDuplicate $record): string => __('admin.product_duplicates.keep_help', [
                'main' => MergeActions::name($record->{$main}),
                'duplicate' => MergeActions::name($record->{$duplicate}),
            ]))
            ->action(fn (ProductDuplicate $record) => MergeActions::merge($record->{$main}, [$record->{$duplicate}]));
    }

    /**
     * @param  Collection<int, ProductDuplicate>  $records
     */
    protected static function mergeSelected(Collection $records): void
    {
        $merged = 0;
        $failed = 0;

        foreach ($records->sortBy('id') as $record) {
            $first = static::root($record->first_id);
            $second = static::root($record->second_id);

            if (! $first || ! $second || $first->is($second)) {
                continue;
            }

            try {
                $merged += app(ProductMerger::class)->merge($first, [$second]);
            } catch (DomainException) {
                $failed++;
            }
        }

        Notification::make()
            ->title(__('admin.product_duplicates.merged_count', ['count' => $merged]))
            ->body($failed ? __('admin.product_duplicates.failed_count', ['count' => $failed]) : null)
            ->status($failed ? 'warning' : 'success')
            ->send();
    }

    protected static function root(int $productId): ?Product
    {
        $product = Product::query()->find($productId);

        return $product?->merged_into_id ? Product::query()->find($product->merged_into_id) : $product;
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageProductDuplicates::route('/'),
        ];
    }
}
