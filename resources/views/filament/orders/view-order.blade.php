@php
    use App\Filament\Resources\Orders\OrderResource;
    use App\Models\Order;
    use App\Support\Catalog;

    $order = $this->order();
    $editable = $order->isEditable();
    $totals = $this->totals;
    $statuses = OrderResource::statusOptions();
    $label = 'text-sm font-medium leading-6 text-gray-950 dark:text-white';
    $error = 'mt-1 text-sm text-danger-600 dark:text-danger-400';
    $initials = collect(preg_split('/\s+/', trim($order->first_name.' '.$order->last_name)))
        ->filter()
        ->take(2)
        ->map(fn (string $word) => mb_strtoupper(mb_substr($word, 0, 1)))
        ->implode('') ?: '?';
@endphp

<x-filament-panels::page>
    <div class="flex flex-wrap items-center gap-2">
        <x-filament::badge :color="OrderResource::statusColor($order->status)" size="lg">
            {{ $statuses[$order->status] ?? $order->status }}
        </x-filament::badge>
        <x-filament::badge :color="OrderResource::paymentStatusColor($order->payment_status)" icon="heroicon-o-banknotes" size="lg">
            {{ OrderResource::paymentStatusOptions()[$order->payment_status] ?? $order->payment_status }} · {{ OrderResource::paymentLabel($order->payment_method) }}
        </x-filament::badge>
        @if ($order->isQuick())
            <x-filament::badge color="info" icon="heroicon-o-bolt" size="lg">
                {{ OrderResource::sourceOptions()['quick'] }}
            </x-filament::badge>
        @endif
        @if ($order->promo_code)
            <x-filament::badge color="success" icon="heroicon-o-ticket" size="lg">{{ $order->promo_code }}</x-filament::badge>
        @endif
    </div>

    @unless ($editable)
        <x-filament::callout icon="heroicon-o-lock-closed" color="gray" :heading="__('admin.orders.closed')" :description="__('admin.orders.closed_help')" />
    @endunless

    @if ($order->isQuick() && $editable)
        <x-filament::callout icon="heroicon-o-phone" color="info" :description="__('admin.orders.quick_note')" />
    @endif

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="flex flex-col gap-6 lg:col-span-2">
            <x-filament::section icon="heroicon-o-shopping-bag" :heading="__('admin.orders.items')">
                <x-slot name="afterHeader">
                    <x-filament::badge color="gray">{{ collect($lines)->sum('quantity') }}</x-filament::badge>
                </x-slot>

                @if ($editable)
                    <div class="relative mb-4">
                        <x-filament::input.wrapper prefix-icon="heroicon-o-magnifying-glass">
                            <x-filament::input
                                type="search"
                                wire:model.live.debounce.350ms="productSearch"
                                :placeholder="__('admin.orders.find_product')"
                                autocomplete="off"
                            />
                        </x-filament::input.wrapper>

                        @if ($this->foundProducts->isNotEmpty())
                            <div class="absolute inset-x-0 top-full z-20 mt-1 overflow-hidden rounded-xl bg-white shadow-lg ring-1 ring-gray-950/10 dark:bg-gray-900 dark:ring-white/10">
                                @foreach ($this->foundProducts as $product)
                                    <button
                                        type="button"
                                        wire:key="found-{{ $product->id }}"
                                        wire:click="add({{ $product->id }})"
                                        class="flex w-full items-center gap-3 px-3 py-2 text-start hover:bg-gray-50 dark:hover:bg-white/5"
                                    >
                                        @if ($image = $this->imageOf($product))
                                            <img src="{{ $image }}" alt="" class="size-9 shrink-0 rounded-lg object-contain bg-white" loading="lazy">
                                        @else
                                            <span class="grid size-9 shrink-0 place-items-center rounded-lg bg-gray-100 text-gray-400 dark:bg-white/5">
                                                <x-filament::icon icon="heroicon-o-cube" class="size-5" />
                                            </span>
                                        @endif
                                        <span class="min-w-0 flex-1">
                                            <span class="block truncate text-sm font-semibold text-gray-950 dark:text-white">{{ $product->kaTranslation?->name ?? $product->sku }}</span>
                                            <span class="block text-xs text-gray-500 dark:text-gray-400">{{ $product->sku }}@unless ($product->is_active) · {{ __('admin.orders.product_hidden') }}@endunless</span>
                                        </span>
                                        <span class="shrink-0 text-sm font-semibold text-gray-950 dark:text-white">{{ Catalog::money($this->priceOf($product)) }}</span>
                                        <x-filament::badge :color="$product->stock > 0 ? 'success' : 'danger'" size="sm">
                                            {{ $product->stock > 0 ? __('admin.orders.in_stock', ['count' => $product->stock]) : __('admin.orders.no_stock') }}
                                        </x-filament::badge>
                                    </button>
                                @endforeach
                            </div>
                        @elseif (mb_strlen(trim($productSearch)) >= 2)
                            <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">{{ __('admin.orders.nothing_found') }}</p>
                        @endif
                    </div>
                @endif

                <div class="-mx-6 divide-y divide-gray-100 border-y border-gray-100 dark:divide-white/5 dark:border-white/5">
                    @forelse ($lines as $key => $line)
                        @php($product = $this->lineProducts->get($line['product_id']))
                        @php($lineServices = $line['services'] ?? [])
                        @php($productPrice = (float) $line['price'] - collect($lineServices)->sum('price'))
                        <div wire:key="line-{{ $key }}">
                        <div class="flex flex-wrap items-center gap-x-4 gap-y-2 px-6 py-3">
                            @if ($image = $this->imageOf($product))
                                <img src="{{ $image }}" alt="" class="size-12 shrink-0 rounded-lg bg-white object-contain ring-1 ring-gray-950/5" loading="lazy">
                            @else
                                <span class="grid size-12 shrink-0 place-items-center rounded-lg bg-gray-100 text-gray-400 dark:bg-white/5">
                                    <x-filament::icon icon="heroicon-o-cube" class="size-6" />
                                </span>
                            @endif

                            <div class="min-w-0 flex-1">
                                @if ($url = $this->siteUrlOf($product))
                                    <a href="{{ $url }}" target="_blank" rel="noopener" class="block truncate text-sm font-semibold text-gray-950 hover:text-primary-600 dark:text-white">{{ $line['name'] }}</a>
                                @else
                                    <span class="block truncate text-sm font-semibold text-gray-950 dark:text-white">{{ $line['name'] }}</span>
                                @endif
                                <span class="block text-xs text-gray-500 dark:text-gray-400">
                                    {{ $product?->sku ?? __('admin.orders.product_deleted') }}
                                    @if ($line['options'])
                                        · {{ implode(' · ', (array) $line['options']) }}
                                    @endif
                                </span>
                                @if ($order->warrantyIssued() && ($lineWarranty = $line['item_id'] ? $this->warrantyItems->get($line['item_id']) : null))
                                    <span class="mt-0.5 inline-flex items-center gap-1 text-xs text-gray-500 dark:text-gray-400">
                                        <x-filament::icon icon="heroicon-o-shield-check" class="size-3.5 text-success-600 dark:text-success-400" />
                                        {{ __('admin.warranty.title') }}: {{ $lineWarranty->warrantyLabel('ka') }}@if ($lineWarranty->serial_number) · {{ $lineWarranty->serial_number }}@endif
                                        @if ($lineEnd = $lineWarranty->warrantyEndsAt()) · {{ __('admin.warranty.until', ['date' => $lineEnd->format('d.m.Y')]) }}@endif
                                    </span>
                                @endif
                                @if ($line['item_id'] && ($photoItem = $this->warrantyItems->get($line['item_id'])) && $photoItem->serial_photo)
                                    <a href="{{ route('serial-photo', $photoItem) }}" target="_blank" class="mt-0.5 inline-flex w-fit items-center gap-1 text-xs font-medium text-primary-600 hover:underline dark:text-primary-400">
                                        <x-filament::icon icon="heroicon-o-camera" class="size-3.5" />
                                        {{ __('courier.deliveries.photo') }}@if ($photoItem->serial_number) · {{ $photoItem->serial_number }}@endif
                                    </a>
                                @endif
                            </div>

                            <span class="w-24 text-end text-sm text-gray-600 dark:text-gray-300">{{ Catalog::money($productPrice) }}</span>

                            <div class="flex items-center gap-1">
                                @if ($editable)
                                    <x-filament::icon-button icon="heroicon-m-minus" color="gray" size="sm" :label="__('admin.orders.less')" wire:click="decrement('{{ $key }}')" :disabled="$line['quantity'] <= 1" />
                                @endif
                                <span class="min-w-8 text-center text-sm font-semibold text-gray-950 dark:text-white">{{ $line['quantity'] }}</span>
                                @if ($editable)
                                    <x-filament::icon-button icon="heroicon-m-plus" color="gray" size="sm" :label="__('admin.orders.more')" wire:click="increment('{{ $key }}')" />
                                @endif
                            </div>

                            <span class="w-24 text-end text-sm font-bold text-gray-950 dark:text-white">{{ Catalog::money($productPrice * $line['quantity']) }}</span>

                            @if ($editable)
                                <x-filament::icon-button icon="heroicon-o-trash" color="danger" size="sm" :label="__('admin.orders.remove')" wire:click="remove('{{ $key }}')" />
                            @endif
                        </div>
                        @foreach ($lineServices as $service)
                            <div wire:key="line-{{ $key }}-service-{{ $loop->index }}" class="flex flex-wrap items-center gap-x-4 gap-y-2 border-t border-dashed border-gray-100 px-6 py-2.5 dark:border-white/5">
                                <span class="grid size-12 shrink-0 place-items-center rounded-lg bg-primary-50 text-primary-600 dark:bg-primary-500/10 dark:text-primary-400">
                                    <x-filament::icon icon="heroicon-o-wrench-screwdriver" class="size-5" />
                                </span>
                                <div class="min-w-0 flex-1">
                                    <span class="block truncate text-sm font-semibold text-gray-950 dark:text-white">{{ $service['name'] }}</span>
                                    <span @class(['block text-xs', 'text-gray-500 dark:text-gray-400' => $service['price'] !== null, 'font-semibold text-warning-600 dark:text-warning-400' => $service['price'] === null])>{{ $service['price'] === null ? __('admin.orders.service_pending') : __('admin.orders.service') }}</span>
                                </div>
                                @if ($editable)
                                    <label class="flex w-24 items-center gap-1 rounded-lg px-2 py-1 ring-1 ring-gray-950/10 focus-within:ring-2 focus-within:ring-primary-600 dark:ring-white/20">
                                        <input type="number" min="0" step="1" inputmode="decimal" value="{{ $service['price'] === null ? '' : (float) $service['price'] }}" placeholder="—" aria-label="{{ __('admin.orders.service_price') }}" wire:change="setServicePrice('{{ $key }}', {{ $loop->index }}, $event.target.value)" class="w-full min-w-0 border-0 bg-transparent p-0 text-end text-sm text-gray-950 focus:ring-0 dark:text-white">
                                        <span class="text-sm text-gray-500">₾</span>
                                    </label>
                                @else
                                    <span class="w-24 text-end text-sm text-gray-600 dark:text-gray-300">{{ $service['price'] === null ? '—' : Catalog::money($service['price']) }}</span>
                                @endif
                                <span class="min-w-8 text-center text-sm font-semibold text-gray-950 dark:text-white @if ($editable) mx-9 @endif">{{ $line['quantity'] }}</span>
                                <span class="w-24 text-end text-sm font-bold text-gray-950 dark:text-white">{{ $service['price'] === null ? '—' : Catalog::money($service['price'] * $line['quantity']) }}</span>
                                @if ($editable)
                                    <x-filament::icon-button icon="heroicon-o-trash" color="danger" size="sm" :label="__('admin.orders.remove_service')" wire:click="removeService('{{ $key }}', {{ $loop->index }})" />
                                @endif
                            </div>
                        @endforeach
                        </div>
                    @empty
                        <p class="px-6 py-6 text-center text-sm text-gray-500 dark:text-gray-400">{{ __('admin.orders.needs_item') }}</p>
                    @endforelse
                </div>
                @error('lines') <p class="{{ $error }}">{{ $message }}</p> @enderror

                <dl class="ms-auto mt-4 flex max-w-xs flex-col gap-2 text-sm">
                    <div class="flex justify-between gap-4">
                        <dt class="text-gray-500 dark:text-gray-400">{{ __('admin.orders.subtotal') }}</dt>
                        <dd class="text-gray-950 dark:text-white">{{ Catalog::money($totals['subtotal']) }}</dd>
                    </div>
                    @if ($totals['discount'] > 0)
                        <div class="flex justify-between gap-4">
                            <dt class="text-gray-500 dark:text-gray-400">{{ __('admin.orders.discount') }}@if ($order->promo_code) ({{ $order->promo_code }})@endif</dt>
                            <dd class="text-success-600 dark:text-success-400">−{{ Catalog::money($totals['discount']) }}</dd>
                        </div>
                    @endif
                    <div class="flex justify-between gap-4">
                        <dt class="text-gray-500 dark:text-gray-400">{{ __('admin.orders.shipping') }}</dt>
                        <dd class="text-gray-950 dark:text-white">{{ $totals['shipping'] > 0 ? Catalog::money($totals['shipping']) : __('admin.orders.free') }}</dd>
                    </div>
                    <div class="flex justify-between gap-4 border-t border-gray-100 pt-2 dark:border-white/5">
                        <dt class="font-bold text-gray-950 dark:text-white">{{ __('admin.orders.total') }}</dt>
                        <dd class="text-lg font-bold text-gray-950 dark:text-white">{{ Catalog::money($totals['total']) }}</dd>
                    </div>
                </dl>
            </x-filament::section>

            <x-filament::section icon="heroicon-o-clock" :heading="__('admin.orders.history')">
                <ol class="relative flex flex-col gap-5 border-s border-gray-200 ps-6 dark:border-white/10">
                    @foreach ($this->events as $event)
                        <li wire:key="event-{{ $event->id }}" class="relative">
                            <span @class([
                                'absolute -start-[1.95rem] top-1 size-3 rounded-full ring-4 ring-white dark:ring-gray-900',
                                'bg-primary-500' => $event->type === 'status',
                                'bg-warning-500' => $event->type === 'edit',
                                'bg-success-500' => $event->type === 'payment',
                                'bg-gray-400' => $event->type === 'note',
                                'bg-info-500' => $event->type === 'opened',
                                'bg-danger-500' => $event->type === 'deleted',
                                'bg-success-600' => $event->type === 'restored',
                            ])></span>
                            <div class="flex flex-wrap items-baseline justify-between gap-2">
                                <p class="text-sm font-semibold text-gray-950 dark:text-white">
                                    @if ($event->type === 'status')
                                        {{ $statuses[$event->from] ?? $event->from }} → {{ $statuses[$event->to] ?? $event->to }}
                                    @elseif ($event->type === 'payment' && $event->to)
                                        {{ __('admin.orders.event_payment') }}: {{ __("payments.statuses.{$event->from}") }} → {{ __("payments.statuses.{$event->to}") }}
                                    @elseif ($event->type === 'payment')
                                        {{ __('admin.orders.event_payment') }}
                                    @elseif ($event->type === 'edit')
                                        {{ __('admin.orders.event_edit') }}
                                    @elseif (in_array($event->type, ['opened', 'deleted', 'restored'], true))
                                        {{ __("admin.orders.event_{$event->type}") }}
                                    @else
                                        {{ __('admin.orders.event_note') }}
                                    @endif
                                </p>
                                <time class="text-xs text-gray-500 dark:text-gray-400">{{ $event->created_at->format('d.m.Y H:i') }}</time>
                            </div>
                            @if ($event->note)
                                <p class="mt-1 whitespace-pre-line text-sm text-gray-600 dark:text-gray-300">{{ $event->note }}</p>
                            @endif
                            @if ($event->user)
                                <p class="mt-1 flex items-center gap-1 text-xs text-gray-500 dark:text-gray-400">
                                    <x-filament::icon icon="heroicon-m-user" class="size-3.5" />{{ $event->user->name }}
                                </p>
                            @endif
                        </li>
                    @endforeach
                    <li class="relative">
                        <span class="absolute -start-[1.95rem] top-1 size-3 rounded-full bg-success-500 ring-4 ring-white dark:ring-gray-900"></span>
                        <div class="flex flex-wrap items-baseline justify-between gap-2">
                            <p class="text-sm font-semibold text-gray-950 dark:text-white">{{ __('admin.orders.event_created', ['source' => OrderResource::sourceOptions()[$order->source] ?? $order->source]) }}</p>
                            <time class="text-xs text-gray-500 dark:text-gray-400">{{ $order->created_at->format('d.m.Y H:i') }}</time>
                        </div>
                    </li>
                </ol>

                <form wire:submit="addNote" class="mt-6 flex items-start gap-3">
                    <div class="flex-1">
                        <x-filament::input.wrapper :valid="! $errors->has('comment')">
                            <textarea wire:model="comment" rows="2" placeholder="{{ __('admin.orders.history_note') }}" class="block w-full resize-y border-none bg-transparent px-3 py-1.5 text-sm text-gray-950 outline-none placeholder:text-gray-400 focus:ring-0 dark:text-white"></textarea>
                        </x-filament::input.wrapper>
                        @error('comment') <p class="{{ $error }}">{{ $message }}</p> @enderror
                    </div>
                    <x-filament::button type="submit" color="gray" icon="heroicon-o-chat-bubble-left">{{ __('admin.orders.add_note') }}</x-filament::button>
                </form>
            </x-filament::section>
        </div>

        <div class="flex flex-col gap-6">
            <x-filament::section icon="heroicon-o-flag" :heading="__('admin.common.status')">
                <div class="flex flex-col gap-3">
                    <x-filament::input.wrapper>
                        <x-filament::input.select wire:model.live="status">
                            @foreach ($statuses as $value => $name)
                                <option value="{{ $value }}">{{ $name }}</option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                    <x-filament::button wire:click="changeStatus" :disabled="$status === $order->status" class="w-full">
                        {{ __('admin.orders.change_status') }}
                    </x-filament::button>
                </div>
            </x-filament::section>

            <x-filament::section icon="heroicon-o-credit-card" :heading="__('admin.orders.payment')">
                <x-slot name="afterHeader">
                    <x-filament::badge :color="OrderResource::paymentStatusColor($order->payment_status)">
                        {{ OrderResource::paymentStatusOptions()[$order->payment_status] ?? $order->payment_status }}
                    </x-filament::badge>
                </x-slot>

                <div class="flex flex-col gap-3">
                    @if ($order->paid_at && $order->isPaid())
                        <p class="text-sm text-success-600 dark:text-success-400">{{ __('admin.orders.paid_at', ['when' => $order->paid_at->format('d.m.Y H:i')]) }}@if ($order->installment_months) · {{ __('checkout.months', ['count' => $order->installment_months]) }}@endif</p>
                    @endif

                    <label class="flex flex-col gap-1">
                        <span class="{{ $label }}">{{ __('admin.orders.payment_status') }}</span>
                        <div class="flex gap-2">
                            <x-filament::input.wrapper class="flex-1">
                                <x-filament::input.select wire:model.live="paymentStatus">
                                    @foreach (OrderResource::paymentStatusOptions() as $value => $name)
                                        <option value="{{ $value }}">{{ $name }}</option>
                                    @endforeach
                                </x-filament::input.select>
                            </x-filament::input.wrapper>
                            <x-filament::button color="gray" wire:click="changePaymentStatus" :disabled="$paymentStatus === $order->payment_status">
                                {{ __('admin.orders.set') }}
                            </x-filament::button>
                        </div>
                    </label>

                    <label class="flex flex-col gap-1">
                        <span class="{{ $label }}">{{ __('admin.orders.payment_method') }}</span>
                        <x-filament::input.wrapper :disabled="! $editable" :valid="! $errors->has('payment.payment_method')">
                            <x-filament::input.select wire:model.live="payment.payment_method" :disabled="! $editable">
                                @foreach ($this->paymentMethods as $method)
                                    <option value="{{ $method->code }}">{{ $method->name ?? $method->code }}@unless ($method->is_active) ({{ __('admin.common.inactive') }})@endunless</option>
                                @endforeach
                            </x-filament::input.select>
                        </x-filament::input.wrapper>
                        @error('payment.payment_method') <span class="{{ $error }}">{{ $message }}</span> @enderror
                    </label>

                    @if ($order->bank || $order->term_months)
                        <p class="text-xs text-gray-500 dark:text-gray-400">
                            {{ collect([$order->bank ? __("checkout.banks.{$order->bank}") : null, $order->term_months ? __('checkout.months', ['count' => $order->term_months]) : null])->filter()->implode(' · ') }}
                        </p>
                    @endif

                    @if (! $order->isPaid() && $order->status !== 'cancelled')
                        <div class="flex flex-col gap-2 rounded-xl border border-gray-200 p-3 dark:border-white/10" x-data="{ copied: false }">
                            <span class="{{ $label }}">{{ __('admin.orders.pay_link') }}</span>

                            @if ($this->linkMethods->isEmpty())
                                <span class="text-xs text-gray-500 dark:text-gray-400">{{ __('admin.orders.pay_link_no_methods') }}</span>
                            @else
                                <div class="grid grid-cols-1 gap-2 sm:grid-cols-[1fr_auto]">
                                    <x-filament::input.wrapper :valid="! $errors->has('linkMethod')">
                                        <x-filament::input.select wire:model.live="linkMethod" aria-label="{{ __('admin.orders.pay_link_method') }}">
                                            @foreach ($this->linkMethods as $method)
                                                <option value="{{ $method->code }}">{{ $method->name ?? $method->code }}</option>
                                            @endforeach
                                        </x-filament::input.select>
                                    </x-filament::input.wrapper>
                                    <x-filament::input.wrapper>
                                        <x-filament::input.select wire:model.live="linkDays" aria-label="{{ __('admin.orders.pay_link_days') }}">
                                            @foreach (\App\Filament\Resources\Orders\Pages\ViewOrder::LINK_DAYS as $days)
                                                <option value="{{ $days }}">{{ trans_choice('admin.orders.pay_link_valid', $days, ['count' => $days]) }}</option>
                                            @endforeach
                                        </x-filament::input.select>
                                    </x-filament::input.wrapper>
                                </div>
                                @error('linkMethod') <span class="{{ $error }}">{{ $message }}</span> @enderror

                                <x-filament::button icon="heroicon-o-link" wire:click="generateLink" wire:target="generateLink" class="w-full">
                                    {{ __('admin.orders.pay_link_generate') }}
                                </x-filament::button>

                                @if ($generatedLink)
                                    <x-filament::input.wrapper>
                                        <x-filament::input type="text" readonly :value="$generatedLink" x-ref="link" x-on:focus="$el.select()" />
                                        <x-slot name="suffix">
                                            <button type="button" class="text-sm font-medium text-primary-600 dark:text-primary-400" x-on:click="navigator.clipboard?.writeText($refs.link.value); copied = true; setTimeout(() => copied = false, 1500)">
                                                <span x-show="! copied">{{ __('admin.orders.copy') }}</span>
                                                <span x-show="copied" x-cloak>{{ __('admin.orders.copied') }}</span>
                                            </button>
                                        </x-slot>
                                    </x-filament::input.wrapper>
                                    <div class="grid grid-cols-2 gap-2">
                                        <x-filament::button color="gray" icon="heroicon-o-chat-bubble-left-ellipsis" wire:click="sendLinkSms" wire:target="sendLinkSms" :disabled="! $this->canSendLinkSms()">
                                            {{ __('admin.orders.pay_link_sms') }}
                                        </x-filament::button>
                                        <x-filament::button color="gray" icon="heroicon-o-paper-airplane" tag="a" :href="'https://wa.me/?text='.rawurlencode($this->linkMessage())" target="_blank">
                                            WhatsApp
                                        </x-filament::button>
                                    </div>
                                @endif

                                <span class="text-xs text-gray-500 dark:text-gray-400">{{ __('admin.orders.pay_link_help') }}</span>
                            @endif
                        </div>
                    @endif

                    @if ($this->transactions->isNotEmpty())
                        <div class="flex flex-col gap-2">
                            <span class="{{ $label }}">{{ __('admin.orders.transactions') }}</span>
                            @foreach ($this->transactions as $transaction)
                                <div wire:key="transaction-{{ $transaction->id }}" class="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-gray-50 px-3 py-2 text-xs dark:bg-white/5">
                                    <span class="font-medium text-gray-950 dark:text-white">{{ __("payments.drivers.{$transaction->driver}") }}</span>
                                    <span class="text-gray-600 dark:text-gray-300">{{ Catalog::money($transaction->amount) }}@if ($transaction->months) · {{ __('checkout.months', ['count' => $transaction->months]) }}@endif</span>
                                    <x-filament::badge size="sm" :color="match ($transaction->status) { 'success' => 'success', 'pending' => 'warning', default => 'danger' }">
                                        {{ __("admin.orders.transaction_statuses.{$transaction->status}") }}
                                    </x-filament::badge>
                                    <span class="w-full text-gray-500 dark:text-gray-400">{{ $transaction->created_at->format('d.m.Y H:i') }}@if ($transaction->checked_at) · {{ __('admin.orders.checked', ['when' => $transaction->checked_at->diffForHumans()]) }}@endif</span>
                                </div>
                            @endforeach
                            @unless ($order->isPaid())
                                <x-filament::button color="gray" icon="heroicon-o-arrow-path" wire:click="askBank" wire:target="askBank" class="w-full">
                                    {{ __('admin.orders.ask_bank') }}
                                </x-filament::button>
                            @endunless
                        </div>
                    @endif
                </div>
            </x-filament::section>

            @if ($order->status !== 'cancelled' && $this->warrantyItems->isNotEmpty())
                <x-filament::section icon="heroicon-o-shield-check" :heading="__('admin.warranty.link')">
                    <x-slot name="afterHeader">
                        <x-filament::badge :color="$order->warrantyIssued() ? 'success' : 'warning'">
                            {{ $order->warrantyIssued() ? __('admin.warranty.state_issued') : __('admin.warranty.state_draft') }}
                        </x-filament::badge>
                    </x-slot>

                    <form wire:submit="issueWarranty" class="flex flex-col gap-3">
                        @unless ($order->warrantyIssued())
                            <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('admin.warranty.draft_help') }}</p>
                        @endunless

                        <label class="flex flex-col gap-1">
                            <span class="{{ $label }}">{{ __('admin.warranty.starts_at') }}</span>
                            <x-filament::input.wrapper :valid="! $errors->has('warranty.starts_at')">
                                <x-filament::input type="date" wire:model="warranty.starts_at" />
                            </x-filament::input.wrapper>
                            @error('warranty.starts_at') <span class="{{ $error }}">{{ $message }}</span> @enderror
                        </label>

                        @foreach ($this->warrantyItems as $warrantyItem)
                            @php($warrantyKey = 'i'.$warrantyItem->id)
                            <div wire:key="warranty-{{ $warrantyItem->id }}" class="flex flex-col gap-2 rounded-xl border border-gray-200 p-3 dark:border-white/10">
                                <span class="text-sm font-semibold text-gray-950 dark:text-white">{{ $warrantyItem->name }}@if ($warrantyItem->quantity > 1) <span class="font-normal text-gray-500">× {{ $warrantyItem->quantity }}</span>@endif</span>
                                <div class="grid grid-cols-[110px_1fr] gap-2">
                                    <x-filament::input.wrapper :valid="! $errors->has('warranty.items.'.$warrantyKey.'.months')" :suffix="__('admin.warranty.suffix')">
                                        <x-filament::input type="number" min="1" max="120" wire:model="warranty.items.{{ $warrantyKey }}.months" :aria-label="__('admin.warranty.months')" />
                                    </x-filament::input.wrapper>
                                    <x-filament::input.wrapper :valid="! $errors->has('warranty.items.'.$warrantyKey.'.serial')">
                                        <x-filament::input type="text" maxlength="100" wire:model="warranty.items.{{ $warrantyKey }}.serial" :placeholder="__('admin.warranty.serial')" :aria-label="__('admin.warranty.serial')" />
                                    </x-filament::input.wrapper>
                                </div>
                                @error('warranty.items.'.$warrantyKey.'.months') <span class="{{ $error }}">{{ $message }}</span> @enderror
                                @if ($order->warrantyIssued() && ($warrantyEnd = $warrantyItem->warrantyEndsAt()))
                                    <span class="text-xs text-gray-500 dark:text-gray-400">{{ __('admin.warranty.until', ['date' => $warrantyEnd->format('d.m.Y')]) }}</span>
                                @endif
                            </div>
                        @endforeach

                        <div class="flex gap-2">
                            <x-filament::button type="submit" icon="heroicon-o-check-badge" wire:target="issueWarranty" class="flex-1">
                                {{ $order->warrantyIssued() ? __('admin.warranty.save') : __('admin.warranty.issue') }}
                            </x-filament::button>
                            @if ($order->warrantyIssued())
                                <x-filament::button color="danger" outlined wire:click="revokeWarranty" wire:confirm="{{ __('admin.warranty.revoke_confirm') }}" wire:target="revokeWarranty">
                                    {{ __('admin.warranty.revoke') }}
                                </x-filament::button>
                            @endif
                        </div>
                    </form>

                    @if ($order->warrantyIssued())
                        <div class="mt-4 flex flex-col gap-3 border-t border-gray-100 pt-4 dark:border-white/5" x-data="{ copied: false }">
                            <x-filament::input.wrapper>
                                <x-filament::input type="text" readonly :value="$order->warrantyLink()" x-ref="warrantyLink" x-on:focus="$el.select()" />
                                <x-slot name="suffix">
                                    <button type="button" class="text-sm font-medium text-primary-600 dark:text-primary-400" x-on:click="navigator.clipboard?.writeText($refs.warrantyLink.value); copied = true; setTimeout(() => copied = false, 1500)">
                                        <span x-show="! copied">{{ __('admin.orders.copy') }}</span>
                                        <span x-show="copied" x-cloak>{{ __('admin.orders.copied') }}</span>
                                    </button>
                                </x-slot>
                            </x-filament::input.wrapper>
                            <div class="grid grid-cols-3 gap-2">
                                <x-filament::button color="gray" icon="heroicon-o-chat-bubble-left-ellipsis" wire:click="sendWarrantySms" wire:target="sendWarrantySms" :disabled="! $this->canSendLinkSms()">
                                    SMS
                                </x-filament::button>
                                <x-filament::button color="gray" icon="heroicon-o-paper-airplane" tag="a" :href="'https://wa.me/?text='.rawurlencode($this->warrantyMessage())" target="_blank">
                                    WhatsApp
                                </x-filament::button>
                                <x-filament::button color="gray" icon="heroicon-o-arrow-top-right-on-square" tag="a" :href="$order->warrantyUrl()" target="_blank">
                                    {{ __('admin.warranty.open') }}
                                </x-filament::button>
                            </div>
                            <span class="text-xs text-gray-500 dark:text-gray-400">{{ __('admin.warranty.link_help') }}</span>
                        </div>
                    @else
                        <div class="mt-3">
                            <x-filament::link :href="$order->warrantyUrl()" target="_blank" icon="heroicon-o-eye" size="sm">{{ __('admin.warranty.preview') }}</x-filament::link>
                        </div>
                    @endif
                </x-filament::section>
            @endif

            <x-filament::section icon="heroicon-o-user" :heading="__('admin.orders.customer')">
                <div class="mb-4 flex items-center gap-3">
                    <span class="grid size-11 shrink-0 place-items-center rounded-full bg-primary-50 text-sm font-bold text-primary-600 dark:bg-primary-500/15 dark:text-primary-400">{{ $initials }}</span>
                    <div class="min-w-0">
                        <p class="truncate text-sm font-semibold text-gray-950 dark:text-white">{{ trim($order->first_name.' '.$order->last_name) }}</p>
                        <p class="text-xs text-gray-500 dark:text-gray-400">{{ $order->user ? __('admin.orders.registered', ['email' => $order->user->email]) : __('admin.orders.guest') }}</p>
                    </div>
                </div>

                <div class="flex flex-col gap-3">
                    @foreach (['first_name' => 'text', 'last_name' => 'text', 'phone' => 'tel', 'email' => 'email'] as $field => $type)
                        <label class="flex flex-col gap-1">
                            <span class="{{ $label }}">{{ __("admin.orders.$field") }}</span>
                            <x-filament::input.wrapper :valid="! $errors->has('customer.'.$field)" :disabled="! $editable">
                                <x-filament::input :type="$type" wire:model="customer.{{ $field }}" :disabled="! $editable" />
                            </x-filament::input.wrapper>
                            @error('customer.'.$field) <span class="{{ $error }}">{{ $message }}</span> @enderror
                        </label>
                    @endforeach
                </div>
            </x-filament::section>

            <x-filament::section icon="heroicon-o-truck" :heading="__('admin.orders.delivery')">
                <div class="flex flex-col gap-3">
                    <label class="flex flex-col gap-1">
                        <span class="{{ $label }}">{{ __('admin.orders.shipping_method') }}</span>
                        <x-filament::input.wrapper :disabled="! $editable">
                            <x-filament::input.select wire:model.live="delivery.shipping_method" :disabled="! $editable">
                                <option value="">{{ __('admin.orders.not_set') }}</option>
                                @foreach (Order::SHIPPING_METHODS as $method)
                                    <option value="{{ $method }}">{{ __("checkout.methods.$method.title") }}</option>
                                @endforeach
                            </x-filament::input.select>
                        </x-filament::input.wrapper>
                    </label>

                    <label class="flex items-center gap-2 self-end pb-2.5">
                        <x-filament::input.checkbox wire:model="delivery.is_region" :disabled="! $editable" />
                        <span class="{{ $label }}">{{ __('checkout.region') }}</span>
                    </label>

                    @foreach (['address', 'apartment'] as $field)
                        <label class="flex flex-col gap-1">
                            <span class="{{ $label }}">{{ __("admin.orders.$field") }}</span>
                            <x-filament::input.wrapper :valid="! $errors->has('delivery.'.$field)" :disabled="! $editable">
                                <x-filament::input type="text" wire:model="delivery.{{ $field }}" :disabled="! $editable" />
                            </x-filament::input.wrapper>
                        </label>
                    @endforeach

                    @if ($mapLinks = $order->mapLinks())
                        <div class="flex flex-col gap-2">
                            <span class="{{ $label }}">{{ __('admin.orders.map') }}</span>
                            @if ($mapLinks['embed'])
                                <iframe src="{{ $mapLinks['embed'] }}" title="{{ __('admin.orders.map') }}" loading="lazy" class="h-56 w-full rounded-lg ring-1 ring-gray-950/10 dark:ring-white/10"></iframe>
                            @else
                                <span class="text-xs text-gray-500 dark:text-gray-400">{{ __('admin.orders.no_pin') }}</span>
                            @endif
                            <div class="flex flex-wrap gap-2">
                                <x-filament::button tag="a" :href="$mapLinks['google']" target="_blank" rel="noopener" color="gray" size="sm" icon="heroicon-o-map-pin">{{ __('courier.deliveries.google_maps') }}</x-filament::button>
                                <x-filament::button tag="a" :href="$mapLinks['waze']" target="_blank" rel="noopener" color="gray" size="sm" icon="heroicon-o-paper-airplane">{{ __('courier.deliveries.waze') }}</x-filament::button>
                            </div>
                        </div>
                    @endif

                    <label class="flex flex-col gap-1">
                        <span class="flex items-center justify-between {{ $label }}">
                            {{ __('admin.orders.shipping_fee') }}
                            @if ($editable)
                                <button type="button" wire:click="recalculateShipping" class="flex items-center gap-1 text-xs font-medium text-primary-600 hover:underline dark:text-primary-400">
                                    <x-filament::icon icon="heroicon-m-arrow-path" class="size-3.5" />{{ __('admin.orders.recalculate_shipping') }}
                                </button>
                            @endif
                        </span>
                        <x-filament::input.wrapper suffix="₾" :valid="! $errors->has('shippingFee')" :disabled="! $editable">
                            <x-filament::input type="number" step="0.01" min="0" wire:model.live.debounce.500ms="shippingFee" :disabled="! $editable" />
                        </x-filament::input.wrapper>
                        @error('shippingFee') <span class="{{ $error }}">{{ $message }}</span> @enderror
                    </label>

                    <label class="flex flex-col gap-1">
                        <span class="{{ $label }}">{{ __('admin.orders.note') }}</span>
                        <x-filament::input.wrapper :disabled="! $editable">
                            <textarea wire:model="delivery.note" rows="2" @disabled(! $editable) class="block w-full resize-y border-none bg-transparent px-3 py-1.5 text-sm text-gray-950 outline-none focus:ring-0 dark:text-white"></textarea>
                        </x-filament::input.wrapper>
                    </label>
                </div>
            </x-filament::section>

            @if ($editable)
                <x-filament::button wire:click="save" icon="heroicon-o-check" size="lg" class="w-full">
                    {{ __('admin.orders.save') }}
                </x-filament::button>
            @endif
        </div>
    </div>
</x-filament-panels::page>
