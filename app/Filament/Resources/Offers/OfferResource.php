<?php

namespace App\Filament\Resources\Offers;

use App\Filament\Resources\Offers\Pages\ManageOffers;
use App\Filament\Support\AdminOnly;
use App\Filament\Support\HasAdminLabels;
use App\Filament\Support\HasTrash;
use App\Filament\Support\Localized;
use App\Filament\Support\Schedule;
use App\Filament\Support\TrashActions;
use App\Models\Offer;
use App\Support\WebpImage;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;

class OfferResource extends Resource
{
    use AdminOnly;
    use HasAdminLabels;
    use HasTrash;

    protected static string $labelKey = 'offers';

    protected static string $groupKey = 'sales';

    protected static ?string $model = Offer::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMegaphone;

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                FileUpload::make('image')
                    ->label(__('admin.common.image'))
                    ->helperText(__('admin.offers.image_help'))
                    ->image()
                    ->required()
                    ->disk('public')
                    ->directory('offers')
                    ->visibility('public')
                    ->saveUploadedFileUsing(WebpImage::uploader())
                    ->maxSize(5120)
                    ->columnSpanFull(),
                Localized::tabs('offer-content', fn (string $locale, bool $isPrimary) => [
                    TextInput::make("title.$locale")
                        ->label(__('admin.common.title'))
                        ->required($isPrimary)
                        ->maxLength(150)
                        ->live(onBlur: true)
                        ->afterStateUpdated(function (?string $state, Get $get, Set $set, string $operation) use ($isPrimary): void {
                            if ($isPrimary && $operation === 'create' && blank($get('slug'))) {
                                $set('slug', trim(Str::limit(Str::slug((string) $state), 100, ''), '-'));
                            }
                        }),
                    Textarea::make("text.$locale")
                        ->label(__('admin.offers.text'))
                        ->helperText(__('admin.offers.text_help'))
                        ->rows(2)
                        ->maxLength(300),
                    RichEditor::make("body.$locale")
                        ->label(__('admin.offers.body'))
                        ->helperText(__('admin.offers.body_help'))
                        ->toolbarButtons([
                            ['bold', 'italic', 'underline', 'link'],
                            ['h2', 'h3'],
                            ['bulletList', 'orderedList', 'blockquote'],
                            ['table'],
                            ['undo', 'redo'],
                        ]),
                    TextInput::make("button_label.$locale")
                        ->label(__('admin.offers.button_label'))
                        ->placeholder(__('pages.offers.button'))
                        ->maxLength(40),
                ]),
                TextInput::make('button_url')
                    ->label(__('admin.offers.button_url'))
                    ->helperText(__('admin.offers.button_url_help'))
                    ->maxLength(255)
                    ->regex('~^(https?://|/(?!/))~i'),
                TextInput::make('slug')
                    ->label(__('admin.campaigns.slug'))
                    ->helperText(__('admin.offers.slug_help'))
                    ->required()
                    ->maxLength(120)
                    ->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')
                    ->unique(ignoreRecord: true),
                Schedule::fields(),
                Toggle::make('is_active')
                    ->label(__('admin.common.is_active'))
                    ->default(true),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->description(__('admin.offers.help'))
            ->defaultSort('position')
            ->reorderable('position')
            ->columns([
                ImageColumn::make('image')
                    ->label(__('admin.common.image'))
                    ->disk('public')
                    ->imageSize(56)
                    ->toggleable(),
                TextColumn::make('title')
                    ->label(__('admin.common.title'))
                    ->state(fn (Offer $record) => Localized::value($record->title))
                    ->description(fn (Offer $record) => '/offers/'.$record->slug)
                    ->weight('bold')
                    ->wrap(),
                Schedule::column(),
                ToggleColumn::make('is_active')
                    ->label(__('admin.common.is_active')),
            ])
            ->filters([
                TrashActions::filter(),
            ])
            ->recordActions([
                Action::make('open')
                    ->label(__('admin.campaigns.open'))
                    ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                    ->color('gray')
                    ->url(fn (Offer $record) => route('offers.show', ['offer' => $record->slug]))
                    ->openUrlInNewTab()
                    ->visible(fn (Offer $record) => ! $record->trashed() && in_array(Schedule::state($record), ['live', 'expired'], true)),
                EditAction::make()->slideOver(),
                ...TrashActions::record(),
            ])
            ->toolbarActions([
                BulkActionGroup::make(TrashActions::bulk()),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageOffers::route('/'),
        ];
    }
}
