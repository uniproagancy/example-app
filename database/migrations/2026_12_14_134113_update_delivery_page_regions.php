<?php

use App\Models\Faq;
use App\Models\Page;
use App\Models\Perk;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const CHANGES = [
        'ka' => [
            'intro' => 'შეკვეთას კურიერი მოგიტანს საქართველოს ნებისმიერ ქალაქსა და სოფელში. 100 ₾-ზე მეტ შეკვეთაზე მიწოდება უფასოა.',
            'body' => [
                '<tr><td>რეგიონები</td><td>3–7 სამუშაო დღე</td><td>5 ₾</td></tr>' => '<tr><td>რეგიონები</td><td colspan="2">რეგიონში მიწოდება დამოკიდებულია ნივთზე და მდებარეობაზე</td></tr>',
            ],
            'meta_description' => [
                'რეგიონებში 3–7 დღე,' => 'რეგიონებში ნივთსა და მდებარეობაზეა დამოკიდებული,',
            ],
        ],
        'en' => [
            'intro' => 'Our courier delivers anywhere in Georgia. Delivery is free on orders over 100 ₾.',
            'body' => [
                '<tr><td>Regions</td><td>3–7 working days</td><td>5 ₾</td></tr>' => '<tr><td>Regions</td><td colspan="2">Delivery to the regions depends on the item and the location</td></tr>',
            ],
            'meta_description' => [
                '3–7 days in the regions,' => 'regions depend on the item and location,',
            ],
        ],
    ];

    private const SHORT_TEXTS = [
        'ka' => [
            'რეგიონებში — 3–7 სამუშაო დღეში.' => 'რეგიონებში მიწოდება დამოკიდებულია ნივთზე და მდებარეობაზე.',
            '3–7 სამუშაო დღეში' => 'დამოკიდებულია ნივთზე და მდებარეობაზე',
        ],
        'en' => [
            'the regions within 3–7 business days.' => 'delivery to the regions depends on the item and the location.',
            'Within 3–7 business days' => 'Depends on the item and the location',
        ],
    ];

    public function up(): void
    {
        $this->updateDeliveryPage();
        $this->replaceShortTexts(Perk::withTrashed()->get(), 'text');
        $this->replaceShortTexts(Faq::withTrashed()->get(), 'answer');
    }

    private function replaceShortTexts(iterable $records, string $field): void
    {
        foreach ($records as $record) {
            $values = $record->{$field} ?? [];

            foreach (self::SHORT_TEXTS as $locale => $changes) {
                if (is_string($values[$locale] ?? null)) {
                    $values[$locale] = strtr($values[$locale], $changes);
                }
            }

            if ($values !== $record->{$field}) {
                $record->{$field} = $values;
                $record->save();
            }
        }
    }

    private function updateDeliveryPage(): void
    {
        $page = Page::withoutGlobalScopes()->where('slug', 'delivery')->first();

        if (! $page) {
            return;
        }

        foreach (self::CHANGES as $locale => $changes) {
            $translation = DB::table('page_translations')->where('page_id', $page->id)->where('locale', $locale)->first();

            if (! $translation) {
                continue;
            }

            DB::table('page_translations')->where('id', $translation->id)->update([
                'intro' => trim((string) $translation->intro) === $changes['intro'] ? null : $translation->intro,
                'body' => strtr((string) $translation->body, $changes['body']),
                'meta_description' => $translation->meta_description === null ? null : strtr($translation->meta_description, $changes['meta_description']),
            ]);
        }

        $page->touch();
    }

    public function down(): void {}
};
