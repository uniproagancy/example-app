<?php

namespace App\Filament\Resources\ProductServices;

use App\Filament\Resources\ProductServices\Pages\ManageProductServices;
use App\Filament\Support\AdminOnly;
use App\Filament\Support\CategoryOptions;
use App\Filament\Support\HasAdminLabels;
use App\Filament\Support\Localized;
use App\Models\Product;
use App\Models\ProductService;
use App\Support\Catalog;
use App\Support\ProductServices;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ProductServiceResource extends Resource
{
    use AdminOnly;
    use HasAdminLabels;

    protected static string $labelKey = 'product_services';

    protected static string $groupKey = 'catalog';

    protected static ?string $model = ProductService::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedWrenchScrewdriver;

    protected static ?int $navigationSort = 6;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Localized::tabs('product-service-content', fn (string $locale, bool $isPrimary) => [
                TextInput::make("name.$locale")
                    ->label(__('admin.product_services.name'))
                    ->placeholder(__('admin.product_services.name_placeholder'))
                    ->required($isPrimary)
                    ->maxLength(120),
                TextInput::make("description.$locale")
                    ->label(__('admin.product_services.description'))
                    ->helperText(__('admin.product_services.description_help'))
                    ->maxLength(255),
                TextInput::make("price_note.$locale")
                    ->label(__('admin.product_services.price_note'))
                    ->placeholder(__('admin.product_services.price_note_placeholder'))
                    ->helperText(__('admin.product_services.price_note_help'))
                    ->maxLength(160),
            ]),
            TextInput::make('price')
                ->label(__('admin.product_services.price'))
                ->helperText(__('admin.product_services.price_help'))
                ->numeric()
                ->minValue(0)
                ->maxValue(99999)
                ->suffix('₾'),
            Select::make('categories')
                ->label(__('admin.product_services.categories'))
                ->helperText(__('admin.product_services.categories_help'))
                ->multiple()
                ->searchable()
                ->required()
                ->options(fn () => CategoryOptions::paths())
                ->afterStateHydrated(fn (Select $component, ?ProductService $record) => $component->state($record?->categories()->pluck('categories.id')->all() ?? []))
                ->saveRelationshipsUsing(function (ProductService $record, ?array $state): void {
                    $record->categories()->sync($state ?? []);
                    ProductServices::flush();
                })
                ->dehydrated(false),
            Repeater::make('prices')
                ->label(__('admin.product_services.prices'))
                ->helperText(__('admin.product_services.prices_help'))
                ->relationship('prices')
                ->orderColumn('position')
                ->addActionLabel(__('admin.product_services.add_price'))
                ->defaultItems(0)
                ->collapsible()
                ->columnSpanFull()
                ->itemLabel(fn (array $state) => filled($state['label'] ?? null) ? $state['label'].' — '.(filled($state['price'] ?? null) ? Catalog::money((float) $state['price']) : __('admin.product_services.no_price')) : null)
                ->columns(2)
                ->schema([
                    TextInput::make('label')
                        ->label(__('admin.product_services.price_label'))
                        ->placeholder(__('admin.product_services.price_label_placeholder'))
                        ->required()
                        ->maxLength(80),
                    TextInput::make('price')
                        ->label(__('admin.product_services.price'))
                        ->numeric()
                        ->minValue(0)
                        ->maxValue(99999)
                        ->suffix('₾')
                        ->placeholder(__('admin.product_services.no_price')),
                    Select::make('product_ids')
                        ->label(__('admin.product_services.products'))
                        ->helperText(__('admin.product_services.products_help'))
                        ->multiple()
                        ->searchable()
                        ->options(fn (Get $get) => static::productOptions($get('../../categories')))
                        ->getSearchResultsUsing(fn (string $search, Get $get) => static::productOptions($get('../../categories'), $search))
                        ->getOptionLabelsUsing(fn (array $values) => static::productLabels($values))
                        ->columnSpanFull(),
                ]),
            Toggle::make('is_active')
                ->label(__('admin.common.is_active'))
                ->default(true),
        ]);
    }

    /**
     * @param  array<int, int|string>|null  $categoryIds
     * @return array<int, string>
     */
    public static function productOptions(?array $categoryIds, ?string $search = null): array
    {
        $scope = ProductServices::categoryScope($categoryIds);

        if ($scope === []) {
            return [];
        }

        $search = trim((string) $search);

        return Product::query()
            ->with('kaTranslation')
            ->whereIn('category_id', $scope)
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->where('sku', 'like', "%{$search}%")
                ->orWhereHas('translations', fn (Builder $query) => $query->where('name', 'like', "%{$search}%"))))
            ->orderByDesc('is_active')
            ->orderBy('id')
            ->limit(200)
            ->get()
            ->mapWithKeys(fn (Product $product) => [$product->id => static::productLabel($product)])
            ->all();
    }

    /**
     * @param  array<int, int|string>  $ids
     * @return array<int, string>
     */
    public static function productLabels(array $ids): array
    {
        return Product::query()
            ->with('kaTranslation')
            ->whereKey($ids)
            ->get()
            ->mapWithKeys(fn (Product $product) => [$product->id => static::productLabel($product)])
            ->all();
    }

    protected static function productLabel(Product $product): string
    {
        return ($product->kaTranslation?->name ?? $product->sku).' · '.Catalog::money($product->price);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('position')
            ->reorderable('position')
            ->modifyQueryUsing(fn ($query) => $query->with(['categories:id', 'prices']))
            ->columns([
                TextColumn::make('name')
                    ->label(__('admin.product_services.name'))
                    ->state(fn (ProductService $record) => Localized::value($record->name))
                    ->description(fn (ProductService $record) => Localized::value($record->description)),
                TextColumn::make('price')
                    ->label(__('admin.product_services.price'))
                    ->state(fn (ProductService $record) => collect([
                        $record->price === null ? __('admin.product_services.no_price') : Catalog::money((float) $record->price),
                        ...$record->prices->map(fn ($tier) => $tier->label.': '.($tier->price === null ? __('admin.product_services.no_price') : Catalog::money((float) $tier->price))),
                    ])->filter()->values()->all())
                    ->listWithLineBreaks(),
                TextColumn::make('categories')
                    ->label(__('admin.product_services.categories'))
                    ->state(fn (ProductService $record) => $record->categories->map(fn ($category) => CategoryOptions::paths()[$category->id] ?? null)->filter()->values()->all())
                    ->badge()
                    ->wrap(),
                ToggleColumn::make('is_active')
                    ->label(__('admin.common.is_active')),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageProductServices::route('/'),
        ];
    }
}
