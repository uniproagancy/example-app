<a href="{{ $offer['url'] }}" wire:navigate class="group flex h-full flex-col overflow-hidden rounded-3xl border border-line-soft bg-white text-navy transition duration-200 hover:-translate-y-1 hover:text-navy hover:shadow-[0_24px_48px_-20px_rgba(10,22,51,.3)]">
    <div class="relative aspect-square overflow-hidden bg-tint">
        @if ($offer['image'])
            <img src="{{ $offer['image'] }}" alt="{{ $offer['title'] }}" loading="lazy" @class(['size-full object-cover transition duration-500 group-hover:scale-[1.03]', 'grayscale' => $offer['isEnded']])>
        @else
            <span class="grid size-full place-items-center font-display text-[120px] leading-none font-extrabold text-brand/15 select-none">%</span>
        @endif
        <span @class(['absolute top-3 right-3 inline-flex h-7 items-center rounded-full px-3 text-xs font-bold text-white', 'bg-[#12813F]' => ! $offer['isEnded'], 'bg-[#C4202C]' => $offer['isEnded']])>{{ __($offer['isEnded'] ? 'pages.offers.ended' : 'pages.offers.current') }}</span>
    </div>
    <div class="flex flex-1 flex-col gap-2 p-5">
        @if ($offer['dates'])
            <span class="text-[13px] text-muted">{{ $offer['dates'] }}</span>
        @endif
        <h2 class="m-0 text-base leading-snug font-extrabold">{{ $offer['title'] }}</h2>
        @if ($offer['text'])
            <p class="m-0 line-clamp-2 text-sm leading-relaxed text-muted">{{ $offer['text'] }}</p>
        @endif
        <span class="mt-auto pt-3 text-sm font-bold text-brand group-hover:underline">{{ __('pages.offers.more') }}</span>
    </div>
</a>
