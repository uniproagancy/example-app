<?php

use App\Support\Conditioner;
use App\Support\ProductServices;
use App\Support\Seo;
use App\Support\Site;
use Livewire\Component;

new class extends Component
{
    public const MIN_AREA = 8;

    public const MAX_AREA = 200;

    public const DEFAULT_AREA = 25;

    public const HEIGHTS = ['2.5', '2.7', '3', '3.5', '4'];

    public const PEOPLE = [1, 2, 3, 4, 5, 6];

    public string $area = '25';

    public string $height = '2.7';

    public string $people = '2';

    public string $sun = 'normal';

    public bool $topFloor = false;

    public function render()
    {
        $area = (float) str_replace(',', '.', $this->area) ?: self::DEFAULT_AREA;
        $need = Conditioner::need(
            min(self::MAX_AREA, max(self::MIN_AREA, $area)),
            in_array($this->height, self::HEIGHTS, true) ? (float) $this->height : 2.7,
            $this->sun,
            min(max(self::PEOPLE), max(1, (int) $this->people)),
            $this->topFloor,
        );
        $result = Conditioner::recommend($need);

        Seo::set([
            'description' => Seo::text(__('seo.conditioner_description', ['site' => Site::name()])),
            'canonical' => route('conditioner'),
            'schema' => [Seo::breadcrumbs([['name' => __('pages.conditioner.title'), 'url' => route('conditioner')]])],
        ]);

        return $this->view([
            'need' => $need,
            'size' => $result['size'],
            'products' => $result['products'],
            'services' => $result['products']->mapWithKeys(fn (array $product) => [$product['id'] => ProductServices::forProduct($product)])->all(),
        ])->title(__('pages.conditioner.title'));
    }
};
?>

@php
    $select = 'h-12 w-full rounded-[14px] border-[1.5px] border-line bg-white px-3.5 text-[15px] font-semibold text-navy outline-0 focus:border-brand';
    $btu = fn (int $value) => number_format($value, 0, '.', ' ');
@endphp

<main class="mx-auto flex max-w-[1480px] flex-col gap-6 px-4 pt-6 pb-16 sm:px-6 lg:px-8">
    <nav aria-label="breadcrumb" class="flex items-center gap-2 text-[13px] text-muted">
        <a href="{{ route('home') }}" wire:navigate class="text-muted hover:text-brand">{{ __('account.home') }}</a>
        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="m9 6 6 6-6 6"/></svg>
        <span class="font-semibold text-navy">{{ __('pages.conditioner.title') }}</span>
    </nav>

    <div class="flex flex-col gap-2">
        <h1 class="m-0 text-[26px] leading-tight font-extrabold tracking-[0.3px] sm:text-[32px]">{{ __('pages.conditioner.title') }}</h1>
        <p class="m-0 max-w-[640px] text-sm leading-relaxed text-muted">{{ __('pages.conditioner.text') }}</p>
    </div>

    <section class="grid gap-4 lg:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)]">
        <div class="flex flex-col gap-6 rounded-[28px] border border-line-mid bg-white p-5 sm:p-7">
            <div class="flex flex-col gap-3">
                <div class="flex items-center justify-between gap-4">
                    <label for="area" class="text-sm font-extrabold text-navy">{{ __('pages.conditioner.area') }}</label>
                    <span class="flex items-center gap-2 text-sm font-bold text-muted">
                        <input id="area" type="number" inputmode="numeric" min="{{ $this::MIN_AREA }}" max="{{ $this::MAX_AREA }}" wire:model.live.debounce.400ms="area" class="h-12 w-[92px] rounded-[14px] border-[1.5px] border-line bg-white px-3 text-center font-display text-lg font-extrabold text-navy outline-0 focus:border-brand">
                        მ²
                    </span>
                </div>
                <input type="range" min="{{ $this::MIN_AREA }}" max="120" wire:model.live.debounce.250ms="area" aria-label="{{ __('pages.conditioner.area') }}" class="h-8 w-full cursor-pointer accent-brand">
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <label class="flex flex-col gap-2 text-sm font-extrabold text-navy">
                    {{ __('pages.conditioner.height') }}
                    <select wire:model.live="height" class="{{ $select }}">
                        @foreach ($this::HEIGHTS as $option)
                            <option value="{{ $option }}">{{ $option }} მ</option>
                        @endforeach
                    </select>
                </label>
                <label class="flex flex-col gap-2 text-sm font-extrabold text-navy">
                    {{ __('pages.conditioner.people') }}
                    <select wire:model.live="people" class="{{ $select }}">
                        @foreach ($this::PEOPLE as $option)
                            <option value="{{ $option }}">{{ $option }}{{ $loop->last ? '+' : '' }}</option>
                        @endforeach
                    </select>
                </label>
            </div>

            <fieldset class="m-0 flex flex-col gap-2 border-0 p-0">
                <legend class="mb-2 p-0 text-sm font-extrabold text-navy">{{ __('pages.conditioner.sun') }}</legend>
                <div class="grid grid-cols-3 gap-2">
                    @foreach (__('pages.conditioner.suns') as $key => $label)
                        <label class="grid min-h-12 cursor-pointer place-items-center rounded-[14px] border-[1.5px] border-line px-2 text-center text-[13px] font-bold text-navy has-checked:border-brand has-checked:bg-tint has-checked:text-brand has-focus-visible:outline-2 has-focus-visible:outline-brand sm:text-sm">
                            <input type="radio" value="{{ $key }}" wire:model.live="sun" class="sr-only">
                            {{ $label }}
                        </label>
                    @endforeach
                </div>
            </fieldset>

            <label class="flex min-h-11 cursor-pointer items-center gap-3 text-sm font-bold text-navy">
                <input type="checkbox" wire:model.live="topFloor" class="m-0 size-5 accent-brand">
                {{ __('pages.conditioner.top_floor') }}
            </label>
        </div>

        <div aria-live="polite" class="flex flex-col justify-center gap-3 rounded-[28px] bg-navy p-6 text-white sm:p-8">
            <span class="text-sm text-faint">{{ __('pages.conditioner.need') }}</span>
            <span class="font-display text-[clamp(34px,4vw,52px)] leading-none font-extrabold tracking-[-1px]">{{ $btu($need) }} BTU</span>
            <span class="text-base font-bold">{{ $size ? __('pages.conditioner.size', ['size' => $btu($size)]) : __('pages.conditioner.too_big') }}</span>
            <span class="mt-2 text-xs leading-relaxed text-faint">{{ __('pages.conditioner.note') }}</span>
        </div>
    </section>

    @if ($products->isNotEmpty())
        <section class="mt-4 flex flex-col gap-5">
            <h2 class="m-0 text-2xl font-extrabold tracking-[0.3px]">{{ __('pages.conditioner.models') }}</h2>
            <div class="grid grid-cols-2 gap-2.5 sm:grid-cols-3 sm:gap-5 lg:grid-cols-4 xl:grid-cols-5">
                @foreach ($products as $product)
                    <div wire:key="conditioner-{{ $product['id'] }}" class="flex flex-col gap-2">
                        @include('partials.product-card', ['product' => $product])
                        @foreach ($services[$product['id']] as $service)
                            <span class="px-2 text-xs leading-snug text-muted">{{ $service['name'] }}: <strong class="text-navy">{{ $service['priceLabel'] }}</strong></span>
                        @endforeach
                    </div>
                @endforeach
            </div>
        </section>
    @else
        <section class="flex flex-col items-center gap-4 rounded-[28px] border border-line-soft bg-white px-6 py-12 text-center">
            <p class="m-0 max-w-[460px] text-sm leading-relaxed text-muted">{{ $size ? __('pages.conditioner.none') : __('pages.conditioner.too_big') }}</p>
            @if (filled(Site::phone()))
                <a href="{{ Site::phoneHref() }}" class="flex h-12 items-center rounded-full bg-brand px-6 text-sm font-bold text-white hover:bg-brand-dark hover:text-white">{{ __('pages.conditioner.call') }} {{ Site::phone() }}</a>
            @endif
        </section>
    @endif
</main>
