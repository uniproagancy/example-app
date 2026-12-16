<?php

use App\Models\ProductReview;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component
{
    #[Locked]
    public int $productId = 0;

    public int $rating = 0;

    public string $body = '';

    public bool $open = false;

    public int $shown = 5;

    public function mount(int $productId): void
    {
        $this->productId = $productId;
    }

    #[Computed]
    public function summary(): array
    {
        return ProductReview::summaryFor($this->productId);
    }

    #[Computed]
    public function reviews()
    {
        return ProductReview::query()
            ->approved()
            ->where('product_id', $this->productId)
            ->with('user:id,name')
            ->latest('approved_at')
            ->latest('id')
            ->limit($this->shown)
            ->get();
    }

    #[Computed]
    public function own(): ?ProductReview
    {
        $userId = auth()->id();

        return $userId ? ProductReview::query()->where('product_id', $this->productId)->where('user_id', $userId)->first() : null;
    }

    #[Computed]
    public function canReview(): bool
    {
        return $this->own === null && ProductReview::canReview(auth()->user(), $this->productId);
    }

    public function more(): void
    {
        $this->shown += 10;
    }

    public function submit(): void
    {
        abort_unless($this->canReview, 403);

        $this->validate([
            'rating' => ['required', 'integer', 'between:1,5'],
            'body' => ['nullable', 'string', 'max:'.ProductReview::MAX_BODY],
        ], [
            'rating.between' => __('product.reviews.rating_required'),
            'rating.required' => __('product.reviews.rating_required'),
        ]);

        $throttleKey = 'review:'.auth()->id();

        if (RateLimiter::tooManyAttempts($throttleKey, 10)) {
            throw ValidationException::withMessages(['body' => __('auth.throttle', ['seconds' => RateLimiter::availableIn($throttleKey)])]);
        }

        RateLimiter::hit($throttleKey, 3600);

        ProductReview::query()->create([
            'product_id' => $this->productId,
            'user_id' => auth()->id(),
            'rating' => $this->rating,
            'body' => trim($this->body) ?: null,
        ]);

        $this->reset('rating', 'body', 'open');
        unset($this->own, $this->canReview);
    }
};
?>

@php($star = 'M12 2.8l2.83 5.73 6.32.92-4.57 4.46 1.08 6.3L12 17.24l-5.66 2.97 1.08-6.3L2.85 9.45l6.32-.92z')
<section id="reviews" class="mt-14 flex flex-col gap-5 lg:mt-[72px]">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div class="flex flex-col gap-2">
            <h2 class="m-0 text-2xl font-extrabold tracking-[0.3px]">{{ __('product.reviews.title') }}</h2>
            @if ($this->summary['count'] > 0)
                <div class="flex items-center gap-2.5">
                    <span class="font-display text-[28px] leading-none font-extrabold">{{ number_format($this->summary['average'], 1) }}</span>
                    <span class="flex gap-0.5 text-[#F5A623]" aria-label="{{ __('product.reviews.average', ['rating' => number_format($this->summary['average'], 1)]) }}">
                        @for ($i = 1; $i <= 5; $i++)
                            <svg width="18" height="18" viewBox="0 0 24 24" @class(['fill-current' => $i <= round($this->summary['average']), 'fill-[#E3E9F3]' => $i > round($this->summary['average'])])><path d="{{ $star }}"/></svg>
                        @endfor
                    </span>
                    <span class="text-sm text-muted">{{ trans_choice('product.reviews.count', $this->summary['count'], ['count' => $this->summary['count']]) }}</span>
                </div>
            @endif
        </div>
        @if ($this->canReview && ! $open)
            <button type="button" wire:click="$set('open', true)" class="flex h-11 items-center gap-2 rounded-full bg-navy px-5 text-sm font-extrabold text-white hover:bg-brand">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/></svg>
                {{ __('product.reviews.write') }}
            </button>
        @endif
    </div>

    @if ($this->own && ! $this->own->is_approved)
        <p role="status" class="m-0 flex items-center gap-2.5 rounded-2xl bg-[#EAF7EF] px-4 py-3 text-sm font-semibold text-[#14804A]">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12 5 5 9-10"/></svg>
            {{ __('product.reviews.pending') }}
        </p>
    @endif

    @if ($this->canReview && $open)
        <form wire:submit="submit" x-data="{ hover: 0 }" class="flex flex-col gap-3.5 rounded-3xl border border-line-mid bg-white p-5 sm:p-6">
            <div class="flex flex-col gap-2">
                <span class="text-sm font-extrabold text-navy">{{ __('product.reviews.your_rating') }}</span>
                <div class="flex gap-1" @mouseleave="hover = 0">
                    @for ($i = 1; $i <= 5; $i++)
                        <button type="button" wire:click="$set('rating', {{ $i }})" @mouseenter="hover = {{ $i }}" aria-label="{{ trans_choice('product.reviews.stars', $i, ['count' => $i]) }}" class="p-0.5" :class="(hover || $wire.rating) >= {{ $i }} ? 'text-[#F5A623]' : 'text-[#D5DDEA]'">
                            <svg width="30" height="30" viewBox="0 0 24 24" class="fill-current"><path d="{{ $star }}"/></svg>
                        </button>
                    @endfor
                </div>
                @error('rating') <span class="text-xs font-semibold text-sale">{{ $message }}</span> @enderror
            </div>
            <label class="flex flex-col gap-1.5 text-sm font-extrabold text-navy">
                {{ __('product.reviews.body') }}
                <textarea wire:model="body" rows="4" maxlength="{{ App\Models\ProductReview::MAX_BODY }}" placeholder="{{ __('product.reviews.body_placeholder') }}" @class(['rounded-xl border-[1.5px] bg-white px-3.5 py-3 text-sm font-normal text-navy outline-0 focus:border-brand', 'border-sale' => $errors->has('body'), 'border-[#E3E9F3]' => ! $errors->has('body')])></textarea>
                @error('body') <span class="text-xs font-semibold text-sale">{{ $message }}</span> @enderror
            </label>
            <div class="flex flex-wrap items-center gap-3">
                <button type="submit" wire:loading.attr="disabled" class="h-11 rounded-full bg-brand px-6 text-sm font-extrabold text-white hover:bg-brand-dark disabled:opacity-60">{{ __('product.reviews.submit') }}</button>
                <button type="button" wire:click="$set('open', false)" class="h-11 rounded-full px-4 text-sm font-bold text-muted hover:text-navy">{{ __('product.reviews.cancel') }}</button>
                <span class="text-xs text-muted">{{ __('product.reviews.moderation') }}</span>
            </div>
        </form>
    @endif

    @if ($this->reviews->isNotEmpty())
        <div class="grid grid-cols-1 gap-3 md:grid-cols-2">
            @foreach ($this->reviews as $review)
                <article wire:key="review-{{ $review->id }}" class="flex flex-col gap-2.5 rounded-3xl border border-line-mid bg-white p-5">
                    <div class="flex items-center justify-between gap-3">
                        <span class="flex items-center gap-2.5">
                            <span class="grid size-9 place-items-center rounded-full bg-tint font-display text-sm font-extrabold text-brand">{{ mb_strtoupper(mb_substr($review->authorName(), 0, 1)) }}</span>
                            <span class="flex flex-col">
                                <span class="text-sm font-bold text-navy">{{ $review->authorName() }}</span>
                                <span class="flex items-center gap-1 text-[11px] font-semibold text-[#14804A]">
                                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12 5 5 9-10"/></svg>
                                    {{ __('product.reviews.verified') }}
                                </span>
                            </span>
                        </span>
                        <span class="text-xs text-subtle">{{ ($review->approved_at ?? $review->created_at)->format('d.m.Y') }}</span>
                    </div>
                    <span class="flex gap-0.5 text-[#F5A623]" aria-label="{{ trans_choice('product.reviews.stars', $review->rating, ['count' => $review->rating]) }}">
                        @for ($i = 1; $i <= 5; $i++)
                            <svg width="15" height="15" viewBox="0 0 24 24" @class(['fill-current' => $i <= $review->rating, 'fill-[#E3E9F3]' => $i > $review->rating])><path d="{{ $star }}"/></svg>
                        @endfor
                    </span>
                    @if ($review->body)
                        <p class="m-0 text-sm leading-relaxed whitespace-pre-line text-navy/85">{{ $review->body }}</p>
                    @endif
                </article>
            @endforeach
        </div>
        @if ($this->summary['count'] > $shown)
            <button type="button" wire:click="more" class="mx-auto h-11 rounded-full border-[1.5px] border-line-mid px-6 text-sm font-bold text-navy hover:border-brand hover:text-brand">{{ __('product.reviews.more') }}</button>
        @endif
    @else
        <p class="m-0 rounded-3xl border border-dashed border-line-mid px-6 py-8 text-center text-sm text-muted">{{ __('product.reviews.empty') }}</p>
    @endif
</section>
