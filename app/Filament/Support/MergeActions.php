<?php

namespace App\Filament\Support;

use App\Models\Product;
use App\Models\ProductOffer;
use App\Support\Catalog;
use App\Support\ProductMerger;
use DomainException;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Radio;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection;

class MergeActions
{
    public static function bulk(): BulkAction
    {
        return BulkAction::make('merge')
            ->label(__('admin.product_duplicates.merge'))
            ->icon(Heroicon::OutlinedLink)
            ->modalHeading(fn (Collection $records): string => __('admin.product_duplicates.merge_heading', ['count' => $records->count()]))
            ->modalDescription(__('admin.product_duplicates.merge_help'))
            ->modalSubmitActionLabel(__('admin.product_duplicates.merge'))
            ->schema(fn (Collection $records): array => [
                Radio::make('main_id')
                    ->label(__('admin.product_duplicates.main'))
                    ->helperText(__('admin.product_duplicates.main_help'))
                    ->options($records->mapWithKeys(fn (Product $product) => [$product->id => static::name($product)])->all())
                    ->descriptions($records->mapWithKeys(fn (Product $product) => [$product->id => static::summary($product)])->all())
                    ->default($records->sortBy([['is_active', 'desc'], ['id', 'asc']])->first()?->id)
                    ->required(),
            ])
            ->action(function (Collection $records, array $data): void {
                $main = $records->find((int) $data['main_id']);

                if ($main) {
                    static::merge($main, $records->except([$main->id])->all());
                }
            })
            ->deselectRecordsAfterCompletion();
    }

    /**
     * @param  array<Product>  $duplicates
     */
    public static function merge(Product $main, array $duplicates): bool
    {
        try {
            app(ProductMerger::class)->merge($main, $duplicates);
        } catch (DomainException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();

            return false;
        }

        $main->refresh();

        Notification::make()
            ->title(__('admin.product_duplicates.merged'))
            ->body(__($main->price_lock ? 'admin.product_duplicates.merged_locked' : 'admin.product_duplicates.merged_body', [
                'price' => Catalog::money($main->price),
                'supplier' => (string) $main->bestOffer()?->supplier?->name,
            ]))
            ->status($main->price_lock ? 'warning' : 'success')
            ->send();

        return true;
    }

    public static function name(Product $product): string
    {
        return $product->kaTranslation?->name ?? $product->sku;
    }

    public static function summary(Product $product): string
    {
        $product->loadMissing('offers.supplier');

        return implode(' · ', array_filter([
            Catalog::money($product->price),
            $product->offers->map(fn (ProductOffer $offer) => $offer->supplier?->name)->filter()->unique()->implode(', '),
            __('admin.products.stock').': '.$product->stock,
            $product->is_active ? null : __('admin.common.inactive'),
        ]));
    }
}
