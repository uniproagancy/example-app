<?php

use App\Models\Offer;
use App\Support\Seo;
use App\Support\Site;
use Livewire\Component;

new class extends Component
{
    public function render()
    {
        $offers = Offer::listing();

        Seo::set([
            'description' => Seo::text(__('seo.offers_description', ['site' => Site::name()])),
            'canonical' => route('offers'),
            'schema' => [Seo::breadcrumbs([['name' => __('pages.offers.title'), 'url' => route('offers')]])],
        ]);

        return $this->view([
            'offers' => $offers,
            'tabs' => array_filter([
                'all' => $offers->count(),
                'current' => $offers->where('isEnded', false)->count(),
                'ended' => $offers->where('isEnded', true)->count(),
            ]),
        ])->title(__('pages.offers.title'));
    }
};
?>

<main x-data="{ tab: 'all' }" class="mx-auto flex max-w-[1480px] flex-col gap-6 px-4 pt-6 pb-16 sm:px-6 lg:px-8">
    <nav aria-label="breadcrumb" class="flex items-center gap-2 text-[13px] text-muted">
        <a href="{{ route('home') }}" wire:navigate class="text-muted hover:text-brand">{{ __('account.home') }}</a>
        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="m9 6 6 6-6 6"/></svg>
        <span class="font-semibold text-navy">{{ __('pages.offers.title') }}</span>
    </nav>

    <h1 class="m-0 text-[26px] leading-tight font-extrabold tracking-[0.3px] sm:text-[32px]">{{ __('pages.offers.title') }}</h1>

    @if ($offers->isEmpty())
        <section class="flex flex-col items-center gap-3 rounded-[28px] border border-line-soft bg-white px-6 py-16 text-center">
            <h2 class="m-0 text-xl font-extrabold">{{ __('pages.offers.empty') }}</h2>
            <p class="m-0 max-w-[420px] text-sm text-muted">{{ __('pages.offers.empty_text') }}</p>
            <a href="{{ route('catalog') }}" wire:navigate class="mt-2 flex h-12 items-center rounded-full bg-brand px-6 text-sm font-bold text-white hover:bg-brand-dark hover:text-white">{{ __('pages.promotions.catalog') }}</a>
        </section>
    @else
        <div class="flex flex-wrap gap-2">
            @foreach ($tabs as $key => $count)
                <button
                    type="button"
                    x-on:click="tab = '{{ $key }}'"
                    x-bind:aria-pressed="tab === '{{ $key }}'"
                    aria-pressed="{{ $key === 'all' ? 'true' : 'false' }}"
                    class="h-11 rounded-full border border-line bg-white px-5 text-sm font-bold text-navy transition-colors hover:border-navy aria-pressed:border-navy aria-pressed:bg-navy aria-pressed:text-white"
                >{{ __("pages.offers.$key") }} ({{ $count }})</button>
            @endforeach
        </div>

        <div class="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
            @foreach ($offers as $offer)
                <div wire:key="offer-{{ $offer['id'] }}" x-show="tab === 'all' || tab === '{{ $offer['isEnded'] ? 'ended' : 'current' }}'">
                    @include('partials.offer-card', ['offer' => $offer])
                </div>
            @endforeach
        </div>
    @endif
</main>
