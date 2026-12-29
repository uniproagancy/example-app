<?php

use App\Models\Product;
use App\Models\ProductSpec;
use App\Support\Warranty;
use App\Services\Facebook\Pixel;
use App\Support\Catalog;
use App\Support\CategoryTree;
use App\Support\Companions;
use App\Support\Locales;
use App\Support\ProductServices;
use App\Support\RecentlyViewed;
use App\Support\Seo;
use App\Support\Site;
use Illuminate\Support\Collection;
use Livewire\Component;
use Mcamara\LaravelLocalization\Facades\LaravelLocalization;

new class extends Component
{
    public int $productId = 0;

    public function mount(string $slug): void
    {
        $product = Catalog::findBySlug($slug);

        if (! $product) {
            $product = Catalog::findBySlugInAnyLocale($slug) ?? $this->mergedProduct($slug);

            if (! $product) {
                $soldOut = Catalog::soldOutBySlug($slug);

                abort_unless($soldOut, 404);

                $this->productId = $soldOut['id'];

                return;
            }

            $this->redirect($product['url'], navigate: true);

            return;
        }

        $this->productId = $product['id'];
        RecentlyViewed::push($product['id']);

        $this->dispatch('pixel', app(Pixel::class)->viewContent([
            'id' => $product['id'],
            'brand' => $product['brand'],
            'name' => $product['name'],
            'price' => (float) $product['price'],
        ]));
    }

    protected function mergedProduct(string $slug): ?array
    {
        $mainId = Product::query()
            ->whereNotNull('merged_into_id')
            ->whereHas('translations', fn ($query) => $query->where('slug', $slug))
            ->value('merged_into_id');

        return $mainId ? Catalog::find($mainId) : null;
    }

    public function render()
    {
        $product = Catalog::find($this->productId) ?? Catalog::soldOut($this->productId);

        abort_unless($product, 404);

        $product['description'] = Catalog::description($product['id']);
        $product['images'] = Catalog::images($product['id']);

        $category = $product ? CategoryTree::find($product['categoryId']) : null;

        view()->share('alternateUrls', collect($product['slugs'] ?? [])
                ->only(Locales::codes())
            ->mapWithKeys(fn (string $slug, string $locale) => [
                $locale => LaravelLocalization::getLocalizedURL($locale, '/product/'.$slug),
            ])
            ->filter()
            ->all());

        $trail = $category ? CategoryTree::ancestors($category['id'])->push($category) : collect();

        $specs = ProductSpec::query()->where('product_id', $product['id'])->with(['translations', 'attribute.translations'])->orderBy('position')->get()
            ->map(fn (ProductSpec $spec) => ['name' => (string) $spec->attribute?->name, 'value' => (string) $spec->value])
            ->filter(fn (array $spec) => $spec['name'] !== '' && $spec['value'] !== '' && ! Warranty::isWarrantySpec($spec['name']))
            ->values();

        if (blank(trim(strip_tags((string) $product['description'])))) {
            $product['description'] = $this->generatedDescription($product, $specs, $category);
        }

        if ($product) {
            $fullName = Catalog::productTitle($product['brand'], $product['name']);
            $details = Seo::text($product['subtitle'], $product['description']);

            Seo::set([
                'title' => __('seo.product_title', ['name' => $fullName, 'site' => Site::name()]),
                'description' => Seo::text($details
                    ? __('seo.product_description', ['name' => $fullName, 'price' => $product['priceLabel'], 'details' => $details])
                    : __('seo.product_fallback', ['name' => $fullName, 'price' => $product['priceLabel'], 'site' => Site::name()])),
                'image' => $product['image'],
                'type' => 'product',
                'price' => number_format((float) $product['price'], 2, '.', ''),
                'canonical' => $product['url'],
                'schema' => [
                    Seo::product($product),
                    Seo::breadcrumbs([
                        ...$trail->map(fn (array $node) => ['name' => $node['title'], 'url' => CategoryTree::url($node)])->all(),
                        ['name' => $product['name']],
                    ]),
                ],
            ]);
        }

        return $this->view([
            'product' => $product,
            'breadcrumbs' => $trail,
            'specs' => $specs,
            'companions' => $product['inStock'] ? Companions::forProduct($product) : collect(),
            'similar' => $product ? Catalog::similar($product) : collect(),
            'recentProducts' => RecentlyViewed::products($product['id'] ?? null),
            'variants' => $product ? Catalog::variantSwitchers($product) : [],
            'services' => $product ? ProductServices::forProduct($product) : [],
        ])->title($product['name'] ?? '');
    }

    protected function generatedDescription(array $product, Collection $specs, ?array $category): string
    {
        $replace = [
            'name' => e(Catalog::productTitle($product['brand'], $product['name'])),
            'category' => e($category['title'] ?? ''),
            'price' => e($product['priceLabel']),
        ];
        $intro = __($category ? 'product.generated.intro' : 'product.generated.intro_plain', $replace);
        $lines = $specs->take(6)->map(fn (array $spec) => '<li>'.e($spec['name']).': '.e($spec['value']).'</li>')->implode('');

        return '<p>'.$intro.'</p>'
            .($lines !== '' ? '<p>'.e(__('product.generated.specs')).'</p><ul>'.$lines.'</ul>' : '')
            .'<p>'.e(__('product.generated.service')).'</p>';
    }
};
?>

@php
    $perkIcons = [
        'delivery' => '<path d="M3 7h11v9H3zM14 10h4l3 3v3h-7"/><circle cx="7" cy="18" r="1.8"/><circle cx="17" cy="18" r="1.8"/>',
        'regions' => '<path d="M12 21s-7-6.2-7-11.5a7 7 0 0 1 14 0C19 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/>',
        'warranty' => '<path d="M12 3 4 6v6c0 4.5 3.4 8 8 9 4.6-1 8-4.5 8-9V6z"/><path d="m9 12 2 2 4-4"/>',
    ];

    $imageCount = max(count($product['images']), 1);

    $alpineConfig = [
        'id' => $product['id'],
        'basePrice' => $product['price'],
        'baseOld' => $product['old'],
        'colors' => $product['colors'],
        'storages' => $product['storages'],
        'color' => $product['defaultColor'],
        'storage' => $product['defaultStorage'],
        'services' => collect($services)->map(fn (array $service) => ['id' => $service['id'], 'price' => (float) ($service['price'] ?? 0)])->all(),
        'images' => $imageCount,
        'selectedLabel' => __('product.selected'),
    ];

    $iconSvg = fn (string $paths, int $size = 18, float $stroke = 2) => '<svg width="'.$size.'" height="'.$size.'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="'.$stroke.'" stroke-linecap="round" stroke-linejoin="round">'.$paths.'</svg>';
@endphp

<main class="mx-auto max-w-[1480px] px-4 pt-[22px] pb-16 sm:px-6 lg:px-8" x-data="productPage(@js($alpineConfig))">
    <nav aria-label="breadcrumb" class="flex flex-wrap items-center gap-2 text-xs text-subtle">
        <a href="{{ route('home') }}" wire:navigate class="text-muted hover:text-brand">{{ __('account.home') }}</a>
        @foreach ($breadcrumbs as $crumb)
            <span class="size-1 rounded-full bg-[#C9D3E3]"></span>
            <a href="{{ App\Support\CategoryTree::url($crumb) }}" wire:navigate class="text-muted hover:text-brand">{{ $crumb['title'] }}</a>
        @endforeach
        <span class="size-1 rounded-full bg-[#C9D3E3]"></span>
        <span class="font-semibold text-navy">{{ $product['name'] }}</span>
    </nav>

    <section class="mt-[22px] grid items-start gap-6 lg:grid-cols-[minmax(0,1.2fr)_minmax(0,1fr)] lg:gap-10">
        <div class="flex flex-col gap-3.5 lg:sticky lg:top-24">
            <div class="relative aspect-square overflow-hidden rounded-[24px] bg-[radial-gradient(120%_90%_at_50%_35%,#FFFFFF_0%,#F1F5FB_55%,#E6EDF8_100%)] sm:rounded-[32px]">
                <div class="pointer-events-none absolute inset-x-[18%] bottom-[9%] h-[7%] rounded-[50%] bg-[radial-gradient(closest-side,rgba(10,22,51,.16),transparent)]"></div>

                @forelse ($product['images'] as $index => $image)
                    <img
                        x-show="image === {{ $index }}"
                        @if ($index > 0) x-cloak loading="lazy" @endif
                        src="{{ $image }}"
                        alt="{{ $product['name'] }} — {{ __('product.photo', ['number' => $index + 1]) }}"
                        x-on:click="zoom = true"
                        class="absolute top-[7%] left-[9%] h-[80%] w-[82%] animate-fade cursor-zoom-in object-contain"
                    >
                @empty
                    <div class="absolute inset-[7%_9%_13%] grid place-items-center">
                        <span class="font-display text-[clamp(120px,22vw,260px)] leading-none font-extrabold text-brand/10 select-none">{{ mb_substr($product['brand'], 0, 1) }}</span>
                    </div>
                @endforelse

                <div class="pointer-events-none absolute top-[22px] left-6 flex items-center gap-2.5">
                    @if ($imageCount > 1)
                        <span class="font-display text-[13px] font-extrabold tracking-[0.5px] text-navy" x-text="`${image + 1} / ${images}`">1 / {{ $imageCount }}</span>
                    @endif
                    @if ($product['badge'])
                        <span @class(['h-[26px] rounded-full px-2.5 font-display text-xs leading-[26px] font-extrabold text-white', 'bg-brand' => $product['isNew'], 'bg-sale' => ! $product['isNew']])
                            @if ($product['old']) x-text="unitOld ? '−' + Math.round((unitOld - unitPrice) / unitOld * 100) + '%' : ''" @endif
                        >{{ $product['badge'] }}</span>
                    @endif
                </div>

                <div class="absolute top-4 right-4 flex gap-2">
                    @if ($product['images'])
                        <button
                            type="button"
                            x-on:click="zoom = true"
                            aria-label="{{ __('product.zoom') }}"
                            class="grid size-11 place-items-center rounded-full border border-white/80 bg-white/70 text-navy backdrop-blur-md hover:bg-white hover:text-brand"
                        >
                            {!! $iconSvg('<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5M11 8v6M8 11h6"/>', 17) !!}
                        </button>
                    @endif
                    <button
                        type="button"
                        x-on:click="$store.favorites.toggle(id, @js(__('shop.favorites_added')), @js(__('shop.favorites_removed')))"
                        aria-label="{{ __('shop.to_favorites') }}"
                        class="grid size-11 place-items-center rounded-full border border-white/80 bg-white/70 backdrop-blur-md hover:bg-white"
                        :class="$store.favorites.has(id) ? 'text-sale' : 'text-navy'"
                    >
                        <svg width="18" height="18" viewBox="0 0 24 24" :fill="$store.favorites.has(id) ? 'currentColor' : 'none'" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.7l-1-1.1a5.5 5.5 0 0 0-7.8 7.8L12 21l8.8-8.6a5.5 5.5 0 0 0 0-7.8z"/></svg>
                    </button>
                    <button
                        type="button"
                        x-on:click="navigator.clipboard && navigator.clipboard.writeText(window.location.href); $store.toast.show(@js(__('product.link_copied')), false, 2000)"
                        aria-label="{{ __('product.share') }}"
                        class="grid size-11 place-items-center rounded-full border border-white/80 bg-white/70 text-navy backdrop-blur-md hover:bg-white hover:text-brand"
                    >
                        {!! $iconSvg('<circle cx="18" cy="5" r="2.5"/><circle cx="6" cy="12" r="2.5"/><circle cx="18" cy="19" r="2.5"/><path d="m8.2 10.8 7.6-4.4M8.2 13.2l7.6 4.4"/>', 17) !!}
                    </button>
                </div>

                @if ($imageCount > 1)
                <div class="absolute inset-x-0 bottom-[22px] flex items-center justify-center gap-3.5">
                    <button type="button" x-on:click="stepImage(-1)" aria-label="{{ __('shop.prev') }}" class="grid size-10 place-items-center rounded-full bg-navy text-white hover:bg-brand">
                        {!! $iconSvg('<path d="m15 6-6 6 6 6"/>', 15, 2.4) !!}
                    </button>
                    <div class="flex gap-1.5 px-1">
                        @for ($index = 0; $index < $imageCount; $index++)
                            <button type="button" x-on:click="image = {{ $index }}" aria-label="{{ __('product.photo', ['number' => $index + 1]) }}" class="h-1.5 rounded-[3px] transition-all duration-300" :class="image === {{ $index }} ? 'w-[26px] bg-navy' : 'w-1.5 bg-navy/20'"></button>
                        @endfor
                    </div>
                    <button type="button" x-on:click="stepImage(1)" aria-label="{{ __('shop.next') }}" class="grid size-10 place-items-center rounded-full bg-navy text-white hover:bg-brand">
                        {!! $iconSvg('<path d="m9 6 6 6-6 6"/>', 15, 2.4) !!}
                    </button>
                </div>
                @endif
            </div>

            @if ($product['images'])
                <template x-teleport="body">
                    <div
                        x-show="zoom"
                        x-cloak
                        x-transition.opacity
                        x-effect="document.documentElement.classList.toggle('overflow-hidden', zoom)"
                        x-on:keydown.escape.window="zoom = false"
                        x-on:keydown.arrow-left.window="zoom && stepImage(-1)"
                        x-on:keydown.arrow-right.window="zoom && stepImage(1)"
                        role="dialog"
                        aria-modal="true"
                        aria-label="{{ __('product.zoom') }}"
                        class="fixed inset-0 z-[80] flex flex-col bg-navy/95 backdrop-blur-sm"
                    >
                        <div class="flex items-center justify-between px-4 py-4 text-white sm:px-6">
                            <span class="font-display text-sm font-extrabold tracking-[0.5px]" x-text="`${image + 1} / ${images}`"></span>
                            <button type="button" x-on:click="zoom = false" aria-label="{{ __('shop.close') }}" class="grid size-11 place-items-center rounded-full bg-white/10 text-2xl hover:bg-white/20">×</button>
                        </div>
                        <div class="relative flex min-h-0 flex-1 items-center justify-center px-4 pb-6 sm:px-20" x-on:click.self="zoom = false">
                            @foreach ($product['images'] as $index => $image)
                                <img x-show="image === {{ $index }}" x-cloak src="{{ $image }}" alt="{{ $product['name'] }} — {{ __('product.photo', ['number' => $index + 1]) }}" loading="lazy" class="max-h-full max-w-full animate-fade rounded-2xl bg-white object-contain p-4 sm:p-8">
                            @endforeach
                            @if ($imageCount > 1)
                                <button type="button" x-on:click="stepImage(-1)" aria-label="{{ __('shop.prev') }}" class="absolute left-3 grid size-12 place-items-center rounded-full bg-white/10 text-white hover:bg-white/20 sm:left-6">
                                    {!! $iconSvg('<path d="m15 6-6 6 6 6"/>', 18, 2.4) !!}
                                </button>
                                <button type="button" x-on:click="stepImage(1)" aria-label="{{ __('shop.next') }}" class="absolute right-3 grid size-12 place-items-center rounded-full bg-white/10 text-white hover:bg-white/20 sm:right-6">
                                    {!! $iconSvg('<path d="m9 6 6 6-6 6"/>', 18, 2.4) !!}
                                </button>
                            @endif
                        </div>
                    </div>
                </template>
            @endif

            @if (count($product['images']) > 1)
                <div class="hidden gap-2.5 overflow-x-auto pb-1 sm:flex">
                    @foreach ($product['images'] as $index => $image)
                        <button
                            type="button"
                            x-on:click="image = {{ $index }}"
                            aria-label="{{ __('product.photo', ['number' => $index + 1]) }}"
                            class="grid size-[76px] shrink-0 place-items-center overflow-hidden rounded-2xl border-[1.5px] bg-card transition hover:border-brand"
                            :class="image === {{ $index }} ? 'border-brand' : 'border-transparent'"
                        >
                            <img src="{{ $image }}" alt="" loading="lazy" class="size-full object-contain p-1.5">
                        </button>
                    @endforeach
                </div>
            @endif
        </div>

        <div class="flex flex-col gap-4">
            <div class="flex flex-col gap-6 rounded-[28px] border border-line-mid bg-white p-5 shadow-[0_30px_60px_-40px_rgba(10,22,51,.25)] sm:p-7">
                <div class="flex flex-col gap-3">
                    <div class="flex flex-wrap items-center justify-between gap-2.5">
                        <span class="font-display text-[15px] font-extrabold tracking-[-0.2px]">{{ $product['brand'] }}</span>
                        <span class="flex flex-wrap items-center gap-3.5 text-xs text-subtle">
                            @if ($product['inStock'])
                                <span class="flex items-center gap-1.5 font-bold text-ok"><span class="size-2 rounded-full bg-[#1FB866] shadow-[0_0_0_4px_rgba(31,184,102,.15)]"></span>{{ __('product.in_stock') }}</span>
                            @else
                                <span class="flex items-center gap-1.5 font-bold text-sale"><span class="size-2 rounded-full bg-sale"></span>{{ __('product.out_of_stock') }}</span>
                            @endif
                            <span>{{ __('product.id', ['id' => $product['id']]) }}</span>
                            @if (auth()->user()?->is_admin)
                                <a href="{{ App\Filament\Resources\Products\ProductResource::getUrl('edit', ['record' => $product['id']], panel: 'admin') }}" title="{{ __('product.admin_only') }}" class="flex items-center gap-1 rounded-md bg-[#FFF6E5] px-2 py-0.5 font-semibold text-[#B36B00] hover:text-navy">
                                    <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>
                                    {{ __('product.sku', ['sku' => strtoupper($product['sku'])]) }}@if ($product['supplierSku']) · {{ __('product.supplier_sku', ['sku' => $product['supplierSku']]) }}@endif
                                </a>
                            @endif
                        </span>
                    </div>
                    <h1 class="m-0 text-[clamp(26px,2.4vw,34px)] leading-[1.18] font-extrabold tracking-[-0.2px] text-balance">{{ $product['name'] }}</h1>
                    @if ($product['colors'] || $product['storages'])
                        <span class="text-sm text-muted" x-text="variantLabel"></span>
                    @elseif ($product['subtitle'])
                        <span class="text-sm text-muted">{{ $product['subtitle'] }}</span>
                    @endif
                </div>

                <div class="flex flex-col gap-1.5 border-y border-line-soft py-[18px]">
                    <div class="flex flex-wrap items-baseline gap-3">
                        <span class="font-display text-[clamp(34px,3.4vw,42px)] leading-none font-extrabold tracking-[-1.4px]" data-flow="{{ $product['price'] }}" :data-flow="total">{{ $product['priceLabel'] }}</span>
                        <span x-show="unitOld" @if (! $product['old']) x-cloak @endif class="flex items-baseline gap-3">
                            <span class="text-[15px] text-subtle line-through" x-text="unitOld ? money((unitOld + servicesPrice) * qty) : ''">{{ $product['oldLabel'] }}</span>
                            <span class="h-6 rounded-full bg-[#FDECEC] px-2.5 text-xs leading-6 font-bold text-sale" x-text="unitOld ? '−' + money((unitOld - unitPrice) * qty) : ''">@if ($product['saveLabel'])−{{ $product['saveLabel'] }}@endif</span>
                        </span>
                    </div>
                    <span class="text-[13px] text-muted" x-html="@js(__('product.installment', ['amount' => '__A__'])).replace('__A__', '<span class=&quot;font-display font-extrabold text-brand&quot;>' + money(Math.ceil(total / 24)) + '</span>')">{{ __('product.installment', ['amount' => $product['monthlyLabel']]) }}</span>
                </div>

                @foreach ($variants as $switcher)
                    @php($chosen = collect($switcher['options'])->firstWhere('current', true))
                    <div wire:key="variant-{{ $switcher['code'] }}" class="flex flex-col gap-3">
                        <span class="text-xs font-bold tracking-[0.4px] text-subtle uppercase">
                            {{ $switcher['name'] }}@if ($chosen): <span class="tracking-normal text-navy normal-case">{{ $chosen['label'] }}</span>@endif
                        </span>
                        <div class="flex flex-wrap gap-2">
                            @foreach ($switcher['options'] as $option)
                                @php($optionClass = 'flex min-h-[46px] items-center gap-2.5 rounded-[14px] border-[1.5px] px-3.5 text-left font-ui text-[13px] font-bold text-navy transition')
                                @if ($option['current'])
                                    <span aria-current="true" class="{{ $optionClass }} border-brand bg-[#F2F7FF]">
                                        @if ($switcher['colour'])
                                            <span class="size-6 shrink-0 rounded-full shadow-[inset_0_0_0_1px_rgba(10,22,51,.14),0_2px_6px_rgba(10,22,51,.12)]" style="background: {{ $option['hex'] ?? '#E3E9F3' }}"></span>
                                        @endif
                                        {{ $option['label'] }}
                                    </span>
                                @else
                                    <a href="{{ $option['url'] }}" wire:navigate @class([$optionClass, 'border-line-mid bg-white hover:border-brand hover:text-navy', 'opacity-55' => ! $option['inStock']]) title="{{ $option['inStock'] ? $option['label'] : __('product.out_of_stock') }}">
                                        @if ($switcher['colour'])
                                            <span class="size-6 shrink-0 rounded-full shadow-[inset_0_0_0_1px_rgba(10,22,51,.14),0_2px_6px_rgba(10,22,51,.12)]" style="background: {{ $option['hex'] ?? '#E3E9F3' }}"></span>
                                        @endif
                                        <span @class(['line-through decoration-1' => ! $option['inStock']])>{{ $option['label'] }}</span>
                                    </a>
                                @endif
                            @endforeach
                        </div>
                    </div>
                @endforeach

                @if ($product['colors'])
                    <div class="flex flex-col gap-3">
                        <span class="text-xs font-bold tracking-[0.4px] text-subtle uppercase">{{ __('product.color') }}</span>
                        <div class="grid grid-cols-2 gap-2">
                            @foreach ($product['colors'] as $index => $color)
                                <button
                                    type="button"
                                    x-on:click="color = {{ $index }}"
                                    class="flex h-[50px] items-center gap-2.5 rounded-[14px] border-[1.5px] px-3 text-left transition hover:border-brand"
                                    :class="color === {{ $index }} ? 'border-brand bg-[#F2F7FF]' : 'border-line-mid bg-white'"
                                    :aria-pressed="color === {{ $index }}"
                                >
                                    <span class="size-6 shrink-0 rounded-full shadow-[inset_0_0_0_1px_rgba(10,22,51,.14),0_2px_6px_rgba(10,22,51,.12)]" style="background: {{ $color['hex'] ?? '#E3E9F3' }}"></span>
                                    <span class="truncate font-ui text-[13px] font-bold text-navy">{{ str_replace(' Titanium', '', $color['label']) }}</span>
                                </button>
                            @endforeach
                        </div>
                    </div>
                @endif

                @if ($product['storages'])
                    <div class="flex flex-col gap-3">
                        <span class="text-xs font-bold tracking-[0.4px] text-subtle uppercase">{{ __('product.storage') }}</span>
                        <div class="grid gap-1 rounded-2xl bg-soft p-1" style="grid-template-columns: repeat({{ min(count($product['storages']), 4) }}, minmax(0, 1fr))">
                            @foreach ($product['storages'] as $index => $storageOption)
                                <button
                                    type="button"
                                    x-on:click="storage = {{ $index }}"
                                    class="flex flex-col items-center gap-0.5 rounded-xl px-1 py-2.5 transition"
                                    :class="storage === {{ $index }} ? 'bg-white shadow-[0_2px_8px_rgba(10,22,51,.12)]' : 'bg-transparent'"
                                    :aria-pressed="storage === {{ $index }}"
                                >
                                    <span class="font-display text-sm font-extrabold text-navy">{{ $storageOption['label'] }}</span>
                                    <span class="font-ui text-[11px] font-bold" :class="storage === {{ $index }} ? 'text-brand' : 'text-subtle'" x-text="storageDiff(storages[{{ $index }}])"></span>
                                </button>
                            @endforeach
                        </div>
                    </div>
                @endif

                @if ($product['inStock'] && $services)
                    <div class="flex flex-col gap-3">
                        <span class="text-xs font-bold tracking-[0.4px] text-subtle uppercase">{{ __('product.services') }}</span>
                        <div class="flex flex-col gap-2">
                            @foreach ($services as $service)
                                <label wire:key="service-{{ $service['id'] }}" class="flex cursor-pointer items-center gap-3 rounded-[14px] border-[1.5px] px-3.5 py-3 transition hover:border-brand" :class="picked.includes({{ $service['id'] }}) ? 'border-brand bg-[#F2F7FF]' : 'border-line-mid bg-white'">
                                    <input type="checkbox" value="{{ $service['id'] }}" x-model.number="picked" class="size-[18px] shrink-0 rounded accent-brand">
                                    <span class="flex min-w-0 flex-1 flex-col gap-0.5">
                                        <span class="font-ui text-sm font-bold text-navy">{{ $service['name'] }}@if ($service['tier']) <span class="font-semibold text-muted">· {{ $service['tier'] }}</span>@endif</span>
                                        @if ($service['description'])
                                            <span class="text-xs text-muted">{{ $service['description'] }}</span>
                                        @endif
                                    </span>
                                    @if ($service['price'] === null)
                                        <span class="max-w-[45%] shrink-0 text-end text-xs font-semibold text-muted">{{ $service['priceLabel'] }}</span>
                                    @else
                                        <span class="shrink-0 font-display text-sm font-extrabold text-brand">{{ $service['priceLabel'] }}</span>
                                    @endif
                                </label>
                            @endforeach
                        </div>
                    </div>
                @endif

                @if ($product['inStock'])
                    <div class="flex gap-2.5" x-ref="mainBuy">
                        <div class="flex h-[58px] items-center rounded-2xl bg-soft">
                            <button type="button" x-on:click="qty = Math.max(1, qty - 1)" aria-label="{{ __('product.less') }}" class="h-full w-9 text-xl text-navy sm:w-11">−</button>
                            <span class="min-w-6 text-center font-display text-base font-extrabold" x-text="qty">1</span>
                            <button type="button" x-on:click="qty = Math.min({{ min($product['stock'], 10) }}, qty + 1)" aria-label="{{ __('product.more') }}" class="h-full w-9 text-xl text-navy sm:w-11">+</button>
                        </div>
                        <button
                            type="button"
                            data-cart-origin
                            x-on:click="add()"
                            class="flex h-[58px] min-w-0 flex-1 items-center justify-center gap-2.5 rounded-2xl bg-brand px-3 text-sm font-extrabold whitespace-nowrap text-white shadow-[0_18px_36px_-16px_rgba(11,99,246,.8)] hover:bg-brand-dark sm:text-[15px]"
                        >
                            <span class="hidden shrink-0 min-[400px]:block">{!! $iconSvg('<path d="M6 7h12l-1 13H7z"/><path d="M9 7a3 3 0 0 1 6 0"/>', 19) !!}</span>
                            <span class="truncate" x-text="$store.cart.qty(id) ? @js(__('product.add_more', ['count' => '__N__'])).replace('__N__', $store.cart.qty(id)) : @js(__('product.add_to_cart'))">{{ __('product.add_to_cart') }}</span>
                        </button>
                    </div>
                @else
                    <button type="button" disabled class="h-[58px] rounded-2xl bg-soft text-[15px] font-extrabold text-subtle">{{ __('product.unavailable') }}</button>
                @endif
            </div>

            @if ($product['inStock'])
                <livewire:quick-order :product-id="$product['id']" :wire:key="'quick-order-'.$product['id']" />
            @endif

            <livewire:price-alert :product-id="$product['id']" :wire:key="'price-alert-'.$product['id']" />
        </div>
    </section>

    <section class="mt-9 grid grid-cols-1 overflow-hidden rounded-3xl border border-line-mid sm:grid-cols-3">
        @foreach ($perkIcons as $perk => $icon)
            <div class="flex items-center gap-3.5 border-line-mid px-6 py-5 not-last:border-b sm:not-last:border-r sm:not-last:border-b-0">
                <span class="grid size-11 shrink-0 place-items-center rounded-full border-[1.5px] border-[#D5E2F7] text-brand">{!! $iconSvg($icon, 19, 1.8) !!}</span>
                <span class="flex min-w-0 flex-col gap-[3px]">
                    <span class="text-sm font-bold">{{ __("product.perks.$perk.title") }}</span>
                    <span class="text-xs leading-[1.45] text-muted">{{ $perk === 'warranty' ? __('warranty.perk', ['period' => \App\Support\Warranty::label(\App\Support\Warranty::monthsFor($product['id']))]) : __("product.perks.$perk.text") }}</span>
                </span>
            </div>
        @endforeach
    </section>

    @if ($companions->isNotEmpty())
        <section id="companions" x-data="carousel" class="mt-12">
            <div class="mb-5 flex items-center justify-between gap-4">
                <h2 class="m-0 text-2xl font-extrabold tracking-[0.3px]">{{ __('product.companions') }}</h2>
                <div class="flex gap-1.5">
                    <button type="button" x-on:click="scroll(-1)" aria-label="{{ __('shop.prev') }}" class="grid size-10 place-items-center rounded-full bg-soft text-navy hover:bg-brand hover:text-white">{!! $iconSvg('<path d="m15 6-6 6 6 6"/>', 15, 2.4) !!}</button>
                    <button type="button" x-on:click="scroll(1)" aria-label="{{ __('shop.next') }}" class="grid size-10 place-items-center rounded-full bg-soft text-navy hover:bg-brand hover:text-white">{!! $iconSvg('<path d="m9 6 6 6-6 6"/>', 15, 2.4) !!}</button>
                </div>
            </div>
            <div x-ref="track" class="carousel auto-cols-[calc((100%-10px)/2)] gap-2.5 sm:auto-cols-[calc((100%-40px)/3)] sm:gap-5 lg:auto-cols-[calc((100%-60px)/4)] xl:auto-cols-[calc((100%-80px)/5)]">
                @foreach ($companions as $item)
                    <div wire:key="companion-{{ $item['id'] }}">
                        @include('partials.product-card', ['product' => $item])
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    @php($hasSpecs = $specs->isNotEmpty() || $product['colors'] || $product['storages'])
    @php($hasDescription = filled($product['description']))
    @php($firstTab = $hasSpecs ? 'specs' : 'desc')
    @php($tabClass = 'flex h-10 items-center gap-2 rounded-full px-5 text-sm font-bold transition')
    @php($specRowClass = 'flex items-baseline justify-between gap-6 border-b border-line-soft py-3.5 text-[13.5px] sm:text-sm')

    @if ($hasSpecs || $hasDescription)
        <div x-data="{ tab: '{{ $firstTab }}', show(name) { this.tab = name; if (this.$refs.panels.getBoundingClientRect().top < 0) { this.$refs.panels.scrollIntoView({ behavior: 'smooth', block: 'start' }) } } }" class="mt-14 rounded-[28px] border border-line-mid bg-white">
            <div class="sticky top-[calc(var(--header-h)+12px)] z-[14] flex items-center justify-between gap-4 rounded-t-[28px] border-b border-line-soft bg-white/95 px-4 py-3 backdrop-blur-md sm:px-7 sm:py-4">
                @if ($hasSpecs && $hasDescription)
                    <div role="tablist" class="flex gap-1 rounded-full bg-soft p-1">
                        <button type="button" role="tab" id="tab-specs" aria-controls="specs" x-on:click="show('specs')" :aria-selected="tab === 'specs'" class="{{ $tabClass }}" :class="tab === 'specs' ? 'bg-navy text-white shadow-[0_4px_12px_-4px_rgba(10,22,51,.4)]' : 'text-muted hover:text-navy'">{{ __('product.tabs.specs') }}</button>
                        <button type="button" role="tab" id="tab-desc" aria-controls="desc" x-on:click="show('desc')" :aria-selected="tab === 'desc'" class="{{ $tabClass }}" :class="tab === 'desc' ? 'bg-navy text-white shadow-[0_4px_12px_-4px_rgba(10,22,51,.4)]' : 'text-muted hover:text-navy'">{{ __('product.tabs.description') }}</button>
                    </div>
                @else
                    <h2 class="m-0 text-xl font-extrabold tracking-[0.3px]">{{ $hasSpecs ? __('product.tabs.specs') : __('product.tabs.description') }}</h2>
                @endif
                @if ($hasSpecs)
                    <span x-show="tab === 'specs'" class="hidden text-[13px] text-muted md:block">{{ __('product.specs_text') }}</span>
                @endif
            </div>

            <div x-ref="panels" class="scroll-mt-[150px] px-4 pt-3 pb-6 sm:px-7 sm:pt-4 sm:pb-8">
                @if ($hasSpecs)
                    <section id="specs" role="tabpanel" aria-labelledby="tab-specs" x-show="tab === 'specs'" @if ($firstTab !== 'specs') x-cloak @endif>
                        <dl class="m-0 grid md:grid-cols-2 md:gap-x-12">
                            @if ($product['storages'])
                                <div class="{{ $specRowClass }}">
                                    <dt class="text-subtle">{{ __('product.storage') }}</dt>
                                    <dd class="m-0 text-right font-bold text-navy" x-text="storageOption?.label"></dd>
                                </div>
                            @endif
                            @foreach ($specs as $spec)
                                <div class="{{ $specRowClass }}">
                                    <dt class="text-subtle">{{ $spec['name'] }}</dt>
                                    <dd class="m-0 text-right font-bold text-navy">{{ $spec['value'] }}</dd>
                                </div>
                            @endforeach
                            @if ($product['colors'])
                                <div class="{{ $specRowClass }}">
                                    <dt class="text-subtle">{{ __('product.color') }}</dt>
                                    <dd class="m-0 text-right font-bold text-navy" x-text="colorOption?.label"></dd>
                                </div>
                            @endif
                        </dl>
                    </section>
                @endif

                @if ($hasDescription)
                    <section id="desc" role="tabpanel" aria-labelledby="tab-desc" x-show="tab === 'desc'" @if ($firstTab !== 'desc') x-cloak @endif class="pt-3 sm:pt-4">
                        <div class="max-w-[820px] text-[15px] leading-[1.8] text-pretty text-navy/85 sm:text-base [&_a]:font-bold [&_a]:text-brand [&_a]:underline-offset-2 hover:[&_a]:underline [&_h2]:mt-7 [&_h2]:mb-2.5 [&_h2]:text-xl [&_h2]:font-extrabold [&_h2]:text-navy [&_h3]:mt-6 [&_h3]:mb-2 [&_h3]:text-lg [&_h3]:font-extrabold [&_h3]:text-navy [&_h4]:mt-5 [&_h4]:mb-1.5 [&_h4]:font-extrabold [&_h4]:text-navy [&_li]:relative [&_li]:mb-1.5 [&_li]:pl-5 [&_ol]:mb-5 [&_ol]:list-decimal [&_ol]:pl-5 [&_ol_li]:pl-1 [&_p]:mb-4 [&_strong]:font-extrabold [&_strong]:text-navy [&_table]:mb-5 [&_table]:w-full [&_table]:text-sm [&_td]:border-b [&_td]:border-line-soft [&_td]:py-2.5 [&_td]:pr-3 [&_th]:border-b [&_th]:border-line [&_th]:py-2.5 [&_th]:pr-3 [&_th]:text-left [&_ul]:mb-5 [&_ul]:rounded-2xl [&_ul]:bg-soft [&_ul]:px-5 [&_ul]:py-4 [&_ul>li]:before:absolute [&_ul>li]:before:top-[0.72em] [&_ul>li]:before:left-0 [&_ul>li]:before:size-1.5 [&_ul>li]:before:rounded-full [&_ul>li]:before:bg-brand [&_ul>li]:before:content-[''] [&>*:first-child]:mt-0 [&>*:last-child]:mb-0">{!! App\Support\Html::clean($product['description']) !!}</div>
                    </section>
                @endif
            </div>
        </div>
    @endif

    <livewire:product-reviews :product-id="$product['id']" :wire:key="'reviews-'.$product['id']" />

    @if ($similar->isNotEmpty())
        <section x-data="carousel" class="mt-14 lg:mt-[72px]">
            <div class="mb-5 flex items-center justify-between gap-4">
                <h2 class="m-0 text-2xl font-extrabold tracking-[0.3px]">{{ __('product.similar') }}</h2>
                <div class="flex gap-1.5">
                    <button type="button" x-on:click="scroll(-1)" aria-label="{{ __('shop.prev') }}" class="grid size-10 place-items-center rounded-full bg-soft text-navy hover:bg-brand hover:text-white">{!! $iconSvg('<path d="m15 6-6 6 6 6"/>', 15, 2.4) !!}</button>
                    <button type="button" x-on:click="scroll(1)" aria-label="{{ __('shop.next') }}" class="grid size-10 place-items-center rounded-full bg-soft text-navy hover:bg-brand hover:text-white">{!! $iconSvg('<path d="m9 6 6 6-6 6"/>', 15, 2.4) !!}</button>
                </div>
            </div>
            <div x-ref="track" class="carousel auto-cols-[calc((100%-10px)/2)] gap-2.5 sm:auto-cols-[calc((100%-40px)/3)] sm:gap-5 lg:auto-cols-[calc((100%-60px)/4)] xl:auto-cols-[calc((100%-80px)/5)]">
                @foreach ($similar as $item)
                    <div wire:key="similar-{{ $item['id'] }}">
                        @include('partials.product-card', ['product' => $item])
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    @include('partials.recently-viewed')

    @if ($product['inStock'])
        <div
            x-show="showBar"
            x-cloak
            x-transition.opacity
            class="fixed bottom-[calc(84px+env(safe-area-inset-bottom))] left-1/2 z-[44] flex w-[min(880px,calc(100vw-32px))] -translate-x-1/2 items-center gap-3.5 rounded-[20px] bg-navy py-2.5 pr-2.5 pl-3.5 text-white shadow-[0_24px_50px_-16px_rgba(10,22,51,.6)] transform-gpu sm:bottom-5"
        >
            <span class="hidden size-[46px] shrink-0 place-items-center overflow-hidden rounded-xl bg-white sm:grid">
                @if ($product['images'])
                    <img src="{{ $product['images'][0] }}" alt="{{ $product['name'] }}" loading="lazy" class="size-full object-contain p-1">
                @else
                    <span class="font-display text-lg font-extrabold text-brand/40">{{ mb_substr($product['brand'], 0, 1) }}</span>
                @endif
            </span>
            <span class="flex min-w-0 flex-1 flex-col gap-0.5">
                <span class="truncate text-sm font-bold">{{ $product['name'] }}</span>
                <span class="truncate text-xs text-faint" x-text="variantLabel"></span>
            </span>
            <span class="font-display text-lg font-extrabold whitespace-nowrap sm:text-xl" data-flow="{{ $product['price'] }}" :data-flow="total">{{ $product['priceLabel'] }}</span>
            <button type="button" data-cart-origin x-on:click="add()" class="h-[46px] rounded-[14px] bg-brand px-4 text-sm font-bold whitespace-nowrap text-white hover:bg-brand-bright sm:px-[22px]">{{ __('product.to_cart') }}</button>
        </div>
    @endif
</main>
