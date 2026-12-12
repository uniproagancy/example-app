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

                <div class="grid grid-cols-2 gap-2.5 sm:grid-cols-3 sm:gap-3 lg:grid-cols-6">
                    @foreach ($section['products'] as $product)
                        @include('partials.product-card', ['product' => $product])
                    @endforeach
                </div>
            </section>
