<?php

namespace App\Filament\Resources\Referrals;

use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Referrals\Pages\ManageReferrals;
use App\Filament\Support\AdminOnly;
use App\Filament\Support\HasAdminLabels;
use App\Models\Referral;
use App\Support\Catalog;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ReferralResource extends Resource
{
    use AdminOnly;
    use HasAdminLabels;

    protected static string $labelKey = 'referrals';

    protected static string $groupKey = 'sales';

    protected static ?string $model = Referral::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGift;

    protected static ?int $navigationSort = 5;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['referrer', 'order', 'promoCode']))
            ->columns([
                TextColumn::make('referrer.name')
                    ->label(__('admin.referrals.referrer'))
                    ->description(fn (Referral $record) => $record->referrer?->email)
                    ->searchable(),
                TextColumn::make('order.number')
                    ->label(__('admin.referrals.order'))
                    ->description(fn (Referral $record) => trim($record->order?->first_name.' '.$record->order?->last_name))
                    ->url(fn (Referral $record) => $record->order && ! $record->order->trashed() ? OrderResource::getUrl('view', ['record' => $record->order]) : null)
                    ->searchable(),
                TextColumn::make('order.discount')
                    ->label(__('admin.referrals.discount'))
                    ->formatStateUsing(fn ($state) => Catalog::money($state)),
                TextColumn::make('state')
                    ->label(__('admin.referrals.state'))
                    ->state(fn (Referral $record) => $record->state())
                    ->badge()
                    ->color(fn (string $state) => ['waiting' => 'warning', 'earned' => 'success', 'used' => 'primary', 'lost' => 'gray'][$state])
                    ->formatStateUsing(fn (string $state) => __("admin.referrals.states.$state")),
                TextColumn::make('promoCode.code')
                    ->label(__('admin.referrals.reward'))
                    ->placeholder('—')
                    ->copyable(),
                TextColumn::make('created_at')
                    ->label(__('admin.common.created_at'))
                    ->dateTime('d.m.Y H:i')
                    ->sortable(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageReferrals::route('/'),
        ];
    }
}
