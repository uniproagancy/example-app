<?php

use App\Models\Offer;
use App\Support\Seo;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component
{
    #[Locked]
    public string $slug = '';

    public function mount(string $offer): void
    {
        abort_unless(Offer::findVisible($offer), 404);

        $this->slug = $offer;
    }

    public function render()
    {
        $offer = Offer::findVisible($this->slug);

        abort_unless($offer, 404);

        Seo::set([
            'description' => Seo::text($offer['text'], $offer['body'], $offer['title']),
            'canonical' => $offer['url'],
            'image' => $offer['image'],
            'schema' => [Seo::breadcrumbs([
                ['name' => __('pages.offers.title'), 'url' => route('offers')],
                ['name' => $offer['title'], 'url' => $offer['url']],
            ])],
        ]);

        return $this->view([
            'offer' => $offer,
            'others' => Offer::listing()->where('isEnded', false)->where('slug', '!=', $this->slug)->take(4)->values(),
        ])->title($offer['title']);
    }
};
?>

<main class="mx-auto flex max-w-[1480px] flex-col gap-6 px-4 pt-6 pb-16 sm:px-6 lg:px-8">
    <nav aria-label="breadcrumb" class="flex flex-wrap items-center gap-2 text-[13px] text-muted">
        <a href="{{ route('home') }}" wire:navigate class="text-muted hover:text-brand">{{ __('account.home') }}</a>
        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="m9 6 6 6-6 6"/></svg>
        <a href="{{ route('offers') }}" wire:navigate class="text-muted hover:text-brand">{{ __('pages.offers.title') }}</a>
        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="m9 6 6 6-6 6"/></svg>
        <span class="font-semibold text-navy">{{ $offer['title'] }}</span>
    </nav>

    <article class="grid grid-cols-1 items-start gap-6 lg:grid-cols-2 lg:gap-10">
        @if ($offer['image'])
            <img src="{{ $offer['image'] }}" alt="{{ $offer['title'] }}" class="w-full rounded-3xl border border-line-soft">
        @endif
        <div class="flex flex-col gap-4">
            <div class="flex flex-wrap items-center gap-3">
                <span @class(['inline-flex h-7 items-center rounded-full px-3 text-xs font-bold text-white', 'bg-[#12813F]' => ! $offer['isEnded'], 'bg-[#C4202C]' => $offer['isEnded']])>{{ __($offer['isEnded'] ? 'pages.offers.ended' : 'pages.offers.current') }}</span>
                @if ($offer['dates'])
                    <span class="text-sm text-muted">{{ $offer['dates'] }}</span>
                @endif
            </div>
            <h1 class="m-0 text-[26px] leading-tight font-extrabold tracking-[0.3px] sm:text-[32px]">{{ $offer['title'] }}</h1>
            @if ($offer['text'])
                <p class="m-0 text-base leading-relaxed font-semibold text-navy">{{ $offer['text'] }}</p>
            @endif
            @if ($offer['body'])
                <div class="text-base leading-[1.75] text-navy [&_a]:font-bold [&_a]:text-brand [&_a]:underline [&_blockquote]:border-l-4 [&_blockquote]:border-line [&_blockquote]:pl-4 [&_blockquote]:text-muted [&_h2]:mt-6 [&_h2]:mb-2 [&_h2]:text-xl [&_h2]:font-extrabold [&_h3]:mt-5 [&_h3]:mb-2 [&_h3]:text-lg [&_h3]:font-extrabold [&_li]:mb-1.5 [&_ol]:mb-4 [&_ol]:list-decimal [&_ol]:pl-6 [&_p]:mb-4 [&_strong]:font-extrabold [&_table]:mb-4 [&_table]:w-full [&_table]:text-sm [&_td]:border-b [&_td]:border-line [&_td]:py-2 [&_td]:pr-3 [&_th]:border-b [&_th]:border-line [&_th]:py-2 [&_th]:pr-3 [&_th]:text-left [&_ul]:mb-4 [&_ul]:list-disc [&_ul]:pl-6">
                    {!! $offer['body'] !!}
                </div>
            @endif
            @if ($offer['buttonUrl'] && ! $offer['isEnded'])
                <a href="{{ $offer['buttonUrl'] }}" class="flex min-h-12 items-center self-start rounded-full bg-brand px-7 py-3 text-sm font-bold text-white hover:bg-brand-dark hover:text-white">{{ $offer['buttonLabel'] }}</a>
            @endif
        </div>
    </article>

    @if ($others->isNotEmpty())
        <section class="mt-8 flex flex-col gap-5">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="m-0 text-xl font-extrabold tracking-[0.3px] sm:text-2xl">{{ __('pages.offers.others') }}</h2>
                <a href="{{ route('offers') }}" wire:navigate class="text-sm font-bold text-brand">{{ __('pages.offers.back') }}</a>
            </div>
            <div class="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                @foreach ($others as $other)
                    <div wire:key="other-offer-{{ $other['id'] }}">
                        @include('partials.offer-card', ['offer' => $other])
                    </div>
                @endforeach
            </div>
        </section>
    @endif
</main>
