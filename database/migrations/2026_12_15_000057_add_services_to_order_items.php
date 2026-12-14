<?php

use App\Models\ProductService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->json('services')->nullable()->after('options');
        });

        $names = ProductService::query()
            ->pluck('name')
            ->flatMap(fn ($name) => array_values(array_filter((array) $name)))
            ->unique()
            ->values()
            ->all();

        if ($names === []) {
            return;
        }

        DB::table('order_items')
            ->whereNotNull('options')
            ->orderBy('id')
            ->each(function (object $item) use ($names): void {
                $options = json_decode((string) $item->options, true);

                if (! is_array($options)) {
                    return;
                }

                $kept = [];
                $services = [];

                foreach ($options as $option) {
                    if (is_string($option)
                        && preg_match('/^(.+) \(\+([\d\s.,]+) ₾\)$/u', $option, $match)
                        && in_array($match[1], $names, true)) {
                        $services[] = ['name' => $match[1], 'price' => (float) str_replace([' ', ','], ['', '.'], $match[2])];

                        continue;
                    }

                    $kept[] = $option;
                }

                if ($services === []) {
                    return;
                }

                DB::table('order_items')->where('id', $item->id)->update([
                    'options' => $kept === [] ? null : json_encode($kept, JSON_UNESCAPED_UNICODE),
                    'services' => json_encode($services, JSON_UNESCAPED_UNICODE),
                ]);
            });
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropColumn('services');
        });
    }
};
