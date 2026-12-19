<?php

namespace App\Filament\Resources\FacebookPosts;

use App\Filament\Resources\Deals\DealResource;
use App\Filament\Resources\FacebookPosts\Pages\ManageFacebookPosts;
use App\Filament\Support\HasAdminLabels;
use App\Models\FacebookPost;
use App\Services\Facebook\PagePublisher;
use App\Support\Catalog;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class FacebookPostResource extends Resource
{
    use HasAdminLabels;

    protected static string $labelKey = 'facebook_posts';

    protected static string $groupKey = 'sales';

    protected static ?string $model = FacebookPost::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMegaphone;

    protected static ?int $navigationSort = 8;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function productOptions(?string $search = null): array
    {
        return DealResource::productOptions($search);
    }

    public static function status(FacebookPost $record): string
    {
        $product = Catalog::find($record->product_id);

        return match (true) {
            ! $product => 'unavailable',
            ! $product['inStock'] => 'out_of_stock',
            default => 'ready',
        };
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('position')
            ->reorderable('position')
            ->columns([
                ImageColumn::make('image')
                    ->label(__('admin.common.image'))
                    ->state(fn (FacebookPost $record) => Catalog::find($record->product_id)['image'] ?? null)
                    ->imageHeight(44),
                TextColumn::make('product_id')
                    ->label(__('admin.facebook_posts.product'))
                    ->state(fn (FacebookPost $record) => Catalog::find($record->product_id)['name'] ?? '#'.$record->product_id)
                    ->description(fn (FacebookPost $record) => Catalog::find($record->product_id)['priceLabel'] ?? null)
                    ->url(fn (FacebookPost $record) => Catalog::find($record->product_id)['url'] ?? null, shouldOpenInNewTab: true)
                    ->weight('bold')
                    ->wrap(),
                TextColumn::make('status')
                    ->label(__('admin.facebook_posts.status'))
                    ->state(fn (FacebookPost $record) => static::status($record))
                    ->formatStateUsing(fn (string $state) => __('admin.facebook_posts.statuses.'.$state))
                    ->badge()
                    ->color(fn (string $state) => $state === 'ready' ? 'success' : 'gray'),
                TextColumn::make('last_posted_at')
                    ->label(__('admin.facebook_posts.last_posted_at'))
                    ->dateTime('d.m.Y H:i')
                    ->placeholder(__('admin.facebook_posts.never'))
                    ->sortable(),
                TextColumn::make('posts_count')
                    ->label(__('admin.facebook_posts.posts_count'))
                    ->sortable(),
                TextColumn::make('last_error')
                    ->label(__('admin.facebook_posts.last_error'))
                    ->placeholder('—')
                    ->color('danger')
                    ->wrap()
                    ->lineClamp(3),
            ])
            ->recordActions([
                Action::make('post_now')
                    ->label(__('admin.facebook_posts.post_now'))
                    ->icon(Heroicon::OutlinedPaperAirplane)
                    ->color('primary')
                    ->requiresConfirmation()
                    ->modalDescription(__('admin.facebook_posts.post_now_confirm'))
                    ->visible(fn (FacebookPost $record) => static::status($record) === 'ready')
                    ->action(function (FacebookPost $record): void {
                        $posted = app(PagePublisher::class)->post($record);

                        Notification::make()
                            ->title($posted ? __('admin.facebook_posts.posted') : __('admin.facebook_posts.failed'))
                            ->body($posted ? null : $record->fresh()?->last_error)
                            ->status($posted ? 'success' : 'danger')
                            ->send();
                    }),
                DeleteAction::make()->hiddenLabel(),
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
            'index' => ManageFacebookPosts::route('/'),
        ];
    }
}
