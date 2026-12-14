<?php

namespace App\Filament\Resources\ProductServices;

use App\Filament\Resources\ProductServices\Pages\ManageProductServices;
use App\Filament\Support\AdminOnly;
use App\Filament\Support\CategoryOptions;
use App\Filament\Support\HasAdminLabels;
use App\Filament\Support\Localized;
use App\Models\ProductService;
use App\Support\Catalog;
use App\Support\ProductServices;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;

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
            ]),
            TextInput::make('price')
                ->label(__('admin.product_services.price'))
                ->helperText(__('admin.product_services.price_help'))
                ->numeric()
                ->minValue(0)
                ->maxValue(99999)
                ->suffix('₾')
                ->required(),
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
            Toggle::make('is_active')
                ->label(__('admin.common.is_active'))
                ->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('position')
            ->reorderable('position')
            ->modifyQueryUsing(fn ($query) => $query->with('categories:id'))
            ->columns([
                TextColumn::make('name')
                    ->label(__('admin.product_services.name'))
                    ->state(fn (ProductService $record) => Localized::value($record->name))
                    ->description(fn (ProductService $record) => Localized::value($record->description)),
                TextColumn::make('price')
                    ->label(__('admin.product_services.price'))
                    ->formatStateUsing(fn ($state) => Catalog::money((float) $state)),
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
