<?php

namespace App\Filament\Pages;

use App\Filament\Support\AdminOnlyPage;
use App\Filament\Support\CategoryOptions;
use App\Models\Product;
use App\Support\Catalog;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\TextInputColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use UnitEnum;

class ProductPriorities extends Page implements HasTable
{
    use AdminOnlyPage;
    use InteractsWithTable;

    public const MAX = 1_000_000;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowsUpDown;

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'product-priorities';

    protected string $view = 'filament.pages.product-priorities';

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.groups.catalog');
    }

    public static function getNavigationLabel(): string
    {
        return __('admin.product_priorities.label');
    }

    public function getTitle(): string
    {
        return __('admin.product_priorities.label');
    }

    public function getSubheading(): ?string
    {
        return __('admin.product_priorities.help');
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => Product::query()
                ->with(['kaTranslation', 'coverImage', 'category.kaTranslation', 'brand'])
                ->where('is_active', true)
                ->where('stock', '>', 0))
            ->defaultSort(fn (Builder $query): Builder => $query->orderByDesc('priority')->orderByDesc('id'))
            ->columns([
                ImageColumn::make('coverImage.path')
                    ->label('')
                    ->disk('public')
                    ->imageHeight(44)
                    ->square(),
                TextColumn::make('kaTranslation.name')
                    ->label(__('admin.products.name'))
                    ->description(fn (Product $record): string => $record->sku)
                    ->searchable(query: fn (Builder $query, string $search) => $query->where(fn (Builder $query) => $query
                        ->where('sku', 'like', "%{$search}%")
                        ->orWhere('supplier_sku', 'like', "%{$search}%")
                        ->orWhereHas('translations', fn (Builder $query) => $query->where('name', 'like', "%{$search}%"))))
                    ->wrap(),
                TextColumn::make('category.kaTranslation.title')
                    ->label(__('admin.common.category'))
                    ->toggleable(),
                TextColumn::make('brand.name')
                    ->label(__('admin.products.brand'))
                    ->toggleable(),
                TextColumn::make('price')
                    ->label(__('admin.products.price'))
                    ->formatStateUsing(fn ($state) => Catalog::money($state)),
                TextColumn::make('stock')
                    ->label(__('admin.products.stock'))
                    ->badge()
                    ->color('success'),
                TextInputColumn::make('priority')
                    ->label(__('admin.product_priorities.priority'))
                    ->type('number')
                    ->rules(['required', 'integer', 'min:0', 'max:'.self::MAX])
                    ->sortable()
                    ->width('8rem'),
            ])
            ->filters([
                Filter::make('prioritized')
                    ->label(__('admin.product_priorities.only_prioritized'))
                    ->toggle()
                    ->query(fn (Builder $query) => $query->where('priority', '>', 0)),
                SelectFilter::make('category_id')
                    ->label(__('admin.common.category'))
                    ->options(fn () => CategoryOptions::paths())
                    ->searchable(),
                SelectFilter::make('brand_id')
                    ->label(__('admin.products.brand'))
                    ->relationship('brand', 'name')
                    ->searchable()
                    ->preload(),
            ])
            ->recordActions([
                Action::make('toTop')
                    ->label(__('admin.product_priorities.to_top'))
                    ->icon(Heroicon::OutlinedArrowUp)
                    ->color('gray')
                    ->action(fn (Product $record) => $this->moveToTop($record)),
                Action::make('clear')
                    ->label('')
                    ->tooltip(__('admin.product_priorities.clear'))
                    ->icon(Heroicon::OutlinedXMark)
                    ->color('gray')
                    ->visible(fn (Product $record): bool => $record->priority > 0)
                    ->action(fn (Product $record) => $record->update(['priority' => 0])),
            ])
            ->toolbarActions([
                BulkAction::make('setPriority')
                    ->label(__('admin.product_priorities.set'))
                    ->icon(Heroicon::OutlinedArrowsUpDown)
                    ->schema([
                        TextInput::make('priority')
                            ->label(__('admin.product_priorities.priority'))
                            ->helperText(__('admin.product_priorities.help'))
                            ->integer()
                            ->minValue(0)
                            ->maxValue(self::MAX)
                            ->required(),
                    ])
                    ->action(fn (Collection $records, array $data) => $this->setPriority($records->modelKeys(), (int) $data['priority']))
                    ->deselectRecordsAfterCompletion(),
                BulkAction::make('clearPriority')
                    ->label(__('admin.product_priorities.clear'))
                    ->icon(Heroicon::OutlinedXMark)
                    ->color('gray')
                    ->requiresConfirmation()
                    ->action(fn (Collection $records) => $this->setPriority($records->modelKeys(), 0))
                    ->deselectRecordsAfterCompletion(),
            ])
            ->emptyStateHeading(__('admin.product_priorities.empty'));
    }

    public function moveToTop(Product $product): void
    {
        $top = (int) Product::query()->whereKeyNot($product->getKey())->max('priority');

        $product->update(['priority' => min(self::MAX, $top + 1)]);

        Notification::make()->success()->title(__('admin.product_priorities.moved'))->send();
    }

    /**
     * @param  list<int|string>  $ids
     */
    public function setPriority(array $ids, int $priority): void
    {
        Product::query()->whereKey($ids)->update(['priority' => max(0, min(self::MAX, $priority))]);
        Catalog::flush();

        Notification::make()->success()->title(__('admin.product_priorities.saved', ['count' => count($ids)]))->send();
    }
}
