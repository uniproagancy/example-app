            <section
                id="sec-{{ $section['id'] }}"
                wire:key="section-{{ $section['id'] }}"
                data-rise
                class="mt-11 scroll-mt-[140px] sm:mt-16"
            >
                <div class="mb-4 flex flex-wrap items-center justify-between gap-4">
                    <div class="flex flex-col gap-1.5">
                        <div class="flex items-center gap-3">
                            <h2 class="m-0 text-xl leading-[1.3] font-extrabold tracking-[0.3px] sm:text-2xl">
                                <a href="{{ $section['url'] }}" wire:navigate class="text-navy hover:text-brand">{{ $section['name'] }}</a>
                            </h2>
                            @if ($section['count'])
                                <span class="rounded-full bg-soft px-2.5 py-1 font-display text-xs font-bold text-muted">{{ $section['count'] }}</span>
                            @endif
                        </div>
                    </div>
                    <div class="flex items-center gap-3">
                        <a href="{{ $section['url'] }}" wire:navigate class="flex h-[38px] items-center gap-1.5 rounded-full bg-tint px-[18px] font-caps text-[13px] font-bold tracking-[0.3px] text-brand uppercase hover:bg-brand hover:text-white">{{ __('shop.all_in_category') }} →</a>
                    </div>
                </div>

                @if ($section['chips'])
                    <div class="mb-[22px] hidden max-w-full flex-wrap gap-0.5 rounded-full bg-soft p-1 sm:inline-flex">
                        <span class="flex h-[34px] shrink-0 items-center rounded-full bg-white px-4 text-[13px] font-bold whitespace-nowrap text-navy shadow-[0_1px_4px_rgba(10,22,51,.12)]">{{ __('shop.all') }}</span>
                        @foreach ($section['chips'] as $chip)
                            <a href="{{ $chip['url'] }}" wire:navigate class="flex h-[34px] shrink-0 items-center rounded-full px-4 text-[13px] font-bold whitespace-nowrap text-muted transition hover:bg-white hover:text-navy">{{ $chip['name'] }}</a>
                        @endforeach
                    </div>
                @endif

                <div class="-mt-1 grid snap-x snap-mandatory auto-cols-[44%] grid-flow-col gap-2.5 overflow-x-auto pt-1 pb-2 [scrollbar-width:none] sm:auto-cols-[31%] sm:gap-3 md:auto-cols-[23.5%] lg:grid-flow-row lg:grid-cols-6 lg:overflow-visible [&>*]:snap-start">
                    @foreach ($section['products'] as $product)
                        @include('partials.product-card', ['product' => $product])
                    @endforeach
                </div>
            </section>
