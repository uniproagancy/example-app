<?php

use App\Models\Page;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const ROWS = [
        'ka' => ['label' => 'რეგიონ', 'row' => '<tr><td>რეგიონები</td><td colspan="2">რეგიონში მიწოდება დამოკიდებულია ნივთზე და მდებარეობაზე</td></tr>'],
        'en' => ['label' => 'Region', 'row' => '<tr><td>Regions</td><td colspan="2">Delivery to the regions depends on the item and the location</td></tr>'],
    ];

    private const DAYS = '3\s*(?:–|—|-|&ndash;|&mdash;|&#8211;|&#x2013;)\s*7';

    public function up(): void
    {
        $page = Page::withoutGlobalScopes()->where('slug', 'delivery')->first();

        if (! $page) {
            return;
        }

        foreach (self::ROWS as $locale => $change) {
            $translation = DB::table('page_translations')->where('page_id', $page->id)->where('locale', $locale)->first();

            if (! $translation || ! $translation->body) {
                continue;
            }

            $body = preg_replace_callback(
                '~<tr\b[^>]*>(?:(?!</tr>).)*</tr>~isu',
                fn (array $row): string => str_contains($row[0], $change['label']) && preg_match('~'.self::DAYS.'~u', $row[0]) ? $change['row'] : $row[0],
                $translation->body,
            );

            if ($body !== null && $body !== $translation->body) {
                DB::table('page_translations')->where('id', $translation->id)->update(['body' => $body]);
            }
        }

        $page->touch();
    }

    public function down(): void {}
};
