@php($company = App\Support\Company::details())

<section class="flex flex-col gap-3 rounded-2xl border border-line bg-soft p-5 text-navy sm:p-6">
    <h2 class="m-0 text-lg font-extrabold">{{ __('shop.company.title') }}</h2>
    <dl class="m-0 grid grid-cols-1 gap-x-8 gap-y-2.5 text-sm sm:grid-cols-2">
        <div class="flex flex-col gap-0.5">
            <dt class="text-subtle">{{ __('shop.company.name') }}</dt>
            <dd class="m-0 font-bold">{{ $company['name'] }}</dd>
        </div>
        @if ($company['code'])
            <div class="flex flex-col gap-0.5">
                <dt class="text-subtle">{{ __('shop.company.code') }}</dt>
                <dd class="m-0 font-bold">{{ $company['code'] }}</dd>
            </div>
        @endif
        @if ($company['address'])
            <div class="flex flex-col gap-0.5">
                <dt class="text-subtle">{{ __('shop.company.address') }}</dt>
                <dd class="m-0 font-bold">{{ $company['address'] }}</dd>
            </div>
        @endif
        @if ($company['phone'])
            <div class="flex flex-col gap-0.5">
                <dt class="text-subtle">{{ __('shop.company.phone') }}</dt>
                <dd class="m-0 font-bold"><a href="{{ App\Support\Site::phoneHref() }}" class="text-navy hover:text-brand">{{ $company['phone'] }}</a></dd>
            </div>
        @endif
        @if ($company['email'])
            <div class="flex flex-col gap-0.5">
                <dt class="text-subtle">{{ __('shop.company.email') }}</dt>
                <dd class="m-0 font-bold break-all"><a href="mailto:{{ $company['email'] }}" class="text-navy hover:text-brand">{{ $company['email'] }}</a></dd>
            </div>
        @endif
    </dl>
</section>
