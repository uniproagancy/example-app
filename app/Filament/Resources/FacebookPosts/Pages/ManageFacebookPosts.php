<?php

namespace App\Filament\Resources\FacebookPosts\Pages;

use App\Filament\Resources\FacebookPosts\FacebookPostResource;
use App\Models\FacebookPost;
use App\Models\Setting;
use App\Services\Facebook\PagePublisher;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Icons\Heroicon;

class ManageFacebookPosts extends ManageRecords
{
    protected static string $resource = FacebookPostResource::class;

    public function getSubheading(): ?string
    {
        $publisher = app(PagePublisher::class);

        return match (true) {
            ! $publisher->configured() => __('admin.facebook_posts.not_configured'),
            ! FacebookPost::isEnabled() => __('admin.facebook_posts.disabled'),
            default => __('admin.facebook_posts.schedule', [
                'count' => FacebookPost::perDay(),
                'next' => $publisher->isDue() ? __('admin.facebook_posts.soon') : $publisher->nextPostAt()->format('d.m.Y H:i'),
            ]),
        };
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('add')
                ->label(__('admin.facebook_posts.add'))
                ->icon(Heroicon::OutlinedPlus)
                ->schema([
                    Select::make('product_ids')
                        ->label(__('admin.facebook_posts.products'))
                        ->multiple()
                        ->searchable()
                        ->getSearchResultsUsing(fn (string $search) => FacebookPostResource::productOptions($search))
                        ->getOptionLabelsUsing(fn (array $values) => array_intersect_key(FacebookPostResource::productOptions(), array_flip($values)))
                        ->options(fn () => FacebookPostResource::productOptions())
                        ->required(),
                ])
                ->action(function (array $data): void {
                    $position = (int) FacebookPost::query()->max('position');

                    foreach (array_unique(array_map('intval', $data['product_ids'])) as $productId) {
                        FacebookPost::query()->firstOrCreate(['product_id' => $productId], ['position' => ++$position]);
                    }

                    Notification::make()->title(__('admin.facebook_posts.added'))->success()->send();
                }),
            Action::make('settings')
                ->label(__('admin.facebook_posts.settings'))
                ->icon(Heroicon::OutlinedCog6Tooth)
                ->color('gray')
                ->fillForm(fn () => [
                    'enabled' => FacebookPost::isEnabled(),
                    'per_day' => FacebookPost::perDay(),
                    'time' => FacebookPost::postingTime(),
                ])
                ->schema([
                    Toggle::make('enabled')
                        ->label(__('admin.facebook_posts.enabled')),
                    TextInput::make('per_day')
                        ->label(__('admin.facebook_posts.per_day'))
                        ->numeric()
                        ->integer()
                        ->minValue(1)
                        ->maxValue(FacebookPost::MAX_PER_DAY)
                        ->required(),
                    TimePicker::make('time')
                        ->label(__('admin.facebook_posts.time'))
                        ->seconds(false)
                        ->required(),
                ])
                ->action(function (array $data): void {
                    Setting::put(FacebookPost::ENABLED, $data['enabled'] ? '1' : '0');
                    Setting::put(FacebookPost::PER_DAY, (string) (int) $data['per_day']);
                    Setting::put(FacebookPost::TIME, substr((string) $data['time'], 0, 5));

                    Notification::make()->title(__('admin.facebook_posts.saved'))->success()->send();
                }),
        ];
    }
}
