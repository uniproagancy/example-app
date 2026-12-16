<?php

namespace App\Filament\Resources\ProductReviews;

use App\Filament\Resources\ProductReviews\Pages\ManageProductReviews;
use App\Filament\Support\HasAdminLabels;
use App\Models\ProductReview;
use App\Support\Catalog;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

class ProductReviewResource extends Resource
{
    use HasAdminLabels;

    protected static string $labelKey = 'product_reviews';

    protected static string $groupKey = 'catalog';

    protected static ?string $model = ProductReview::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedStar;

    protected static ?int $navigationSort = 7;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $pending = ProductReview::query()->where('is_approved', false)->count();

        return $pending > 0 ? (string) $pending : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with('user:id,name,email,phone'))
            ->columns([
                TextColumn::make('product_id')
                    ->label(__('admin.product_reviews.product'))
                    ->state(fn (ProductReview $record) => Catalog::find($record->product_id)['name'] ?? '#'.$record->product_id)
                    ->url(fn (ProductReview $record) => isset(Catalog::find($record->product_id)['url']) ? Catalog::find($record->product_id)['url'].'#reviews' : null, shouldOpenInNewTab: true)
                    ->wrap(),
                TextColumn::make('user.name')
                    ->label(__('admin.product_reviews.author'))
                    ->description(fn (ProductReview $record) => $record->user?->phone ?: $record->user?->email)
                    ->searchable(),
                TextColumn::make('rating')
                    ->label(__('admin.product_reviews.rating'))
                    ->formatStateUsing(fn (int $state) => str_repeat('★', $state).str_repeat('☆', 5 - $state))
                    ->color('warning')
                    ->sortable(),
                TextColumn::make('body')
                    ->label(__('admin.product_reviews.body'))
                    ->placeholder('—')
                    ->wrap()
                    ->lineClamp(4)
                    ->searchable(),
                ToggleColumn::make('is_approved')
                    ->label(__('admin.product_reviews.approved')),
                TextColumn::make('created_at')
                    ->label(__('admin.common.created_at'))
                    ->dateTime('d.m.Y H:i')
                    ->sortable(),
            ])
            ->filters([
                TernaryFilter::make('is_approved')
                    ->label(__('admin.product_reviews.approved')),
            ])
            ->recordActions([
                Action::make('approve')
                    ->label(__('admin.product_reviews.approve'))
                    ->icon(Heroicon::OutlinedCheck)
                    ->color('success')
                    ->visible(fn (ProductReview $record) => ! $record->is_approved)
                    ->action(fn (ProductReview $record) => $record->update(['is_approved' => true])),
                DeleteAction::make()->hiddenLabel(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('approve')
                        ->label(__('admin.product_reviews.approve'))
                        ->icon(Heroicon::OutlinedCheck)
                        ->color('success')
                        ->action(fn (Collection $records) => $records->each(fn (ProductReview $record) => $record->update(['is_approved' => true]))),
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageProductReviews::route('/'),
        ];
    }
}
