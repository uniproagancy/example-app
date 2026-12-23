<?php

namespace App\Filament\Resources\Products\RelationManagers;

use App\Filament\Resources\Products\ProductResource;
use App\Filament\Support\MergeActions;
use App\Models\Product;
use App\Models\ProductOffer;
use App\Support\Catalog;
use App\Support\ProductMerger;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class OffersRelationManager extends RelationManager
{
    protected static string $relationship = 'offers';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('admin.product_import.offers');
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $ownerRecord->offers()->exists();
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('cost_price')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('supplier'))
            ->paginated(false)
            ->columns([
                TextColumn::make('supplier.name')
                    ->label(__('admin.mapping.supplier'))
                    ->description(fn (ProductOffer $record) => $record->external_id)
                    ->weight('bold'),
                TextColumn::make('cost_price')
                    ->label(__('admin.suppliers.cost_price'))
                    ->formatStateUsing(fn ($state) => Catalog::money($state))
                    ->description(fn (ProductOffer $record) => $record->old_cost_price ? Catalog::money($record->old_cost_price) : null),
                TextColumn::make('selling_price')
                    ->label(__('admin.product_duplicates.selling_price'))
                    ->state(fn (ProductOffer $record): string => Catalog::money($record->sellingPrice()))
                    ->badge()
                    ->color(fn (ProductOffer $record): string => $record->id === $this->bestOfferId() ? 'success' : 'gray')
                    ->description(fn (ProductOffer $record): ?string => match (true) {
                        $record->id !== $this->bestOfferId() => null,
                        $this->getOwnerRecord()->price_lock => __('admin.product_duplicates.locked'),
                        default => __('admin.product_duplicates.shown_now'),
                    }),
                TextColumn::make('stock')
                    ->label(__('admin.products.stock'))
                    ->badge()
                    ->color(fn (int $state) => $state > 0 ? 'success' : 'danger'),
                TextColumn::make('external_category')
                    ->label(__('admin.suppliers.external_category'))
                    ->wrap()
                    ->toggleable(),
                TextColumn::make('synced_at')
                    ->label(__('admin.suppliers.synced_at'))
                    ->since(),
            ])
            ->headerActions([
                Action::make('attach')
                    ->label(__('admin.product_duplicates.attach'))
                    ->icon(Heroicon::OutlinedLink)
                    ->visible(fn (): bool => $this->getOwnerRecord()->merged_into_id === null && ! $this->getOwnerRecord()->trashed())
                    ->modalDescription(__('admin.product_duplicates.attach_help'))
                    ->schema([
                        Select::make('product_ids')
                            ->label(__('admin.product_duplicates.products'))
                            ->multiple()
                            ->searchable()
                            ->getSearchResultsUsing(fn (string $search): array => $this->candidates($search))
                            ->getOptionLabelsUsing(fn (array $values): array => $this->labels(Product::query()->whereKey($values)))
                            ->required(),
                    ])
                    ->action(function (array $data): void {
                        if (MergeActions::merge($this->getOwnerRecord(), Product::query()->whereKey($data['product_ids'])->get()->all())) {
                            $this->reopen();
                        }
                    }),
            ])
            ->recordActions([
                Action::make('split')
                    ->label(__('admin.product_duplicates.split'))
                    ->icon(Heroicon::OutlinedArrowUturnLeft)
                    ->color('gray')
                    ->requiresConfirmation()
                    ->modalDescription(__('admin.product_duplicates.split_help'))
                    ->visible(fn (ProductOffer $record): bool => $record->merged_from_id !== null && Product::query()->whereKey($record->merged_from_id)->exists())
                    ->action(function (ProductOffer $record): void {
                        app(ProductMerger::class)->split(Product::query()->findOrFail($record->merged_from_id));
                        Notification::make()->title(__('admin.product_duplicates.split_done'))->success()->send();
                        $this->reopen();
                    }),
            ]);
    }

    protected function bestOfferId(): ?int
    {
        return once(fn () => $this->getOwnerRecord()->bestOffer()?->id);
    }

    protected function reopen(): void
    {
        $this->redirect(ProductResource::getUrl('edit', ['record' => $this->getOwnerRecord()]));
    }

    /**
     * @return array<int, string>
     */
    protected function candidates(string $search): array
    {
        return $this->labels(Product::query()
            ->whereKeyNot($this->getOwnerRecord()->getKey())
            ->whereNull('merged_into_id')
            ->has('offers')
            ->where(fn (Builder $query) => $query
                ->where('sku', 'like', "%{$search}%")
                ->orWhereHas('translations', fn (Builder $names) => $names->where('name', 'like', "%{$search}%")))
            ->limit(50));
    }

    /**
     * @return array<int, string>
     */
    protected function labels(Builder $query): array
    {
        return $query->with(['kaTranslation', 'offers.supplier'])->get()
            ->mapWithKeys(fn (Product $product) => [$product->id => MergeActions::name($product).' · '.MergeActions::summary($product)])
            ->all();
    }
}
