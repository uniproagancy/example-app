<?php

namespace App\Services\Payments\Drivers;

class FlittInstallment extends Flitt
{
    public const NAME = 'flitt-installment';

    public const BANKS = ['tbc', 'x'];

    public function isConfigured(): bool
    {
        return parent::isConfigured() && in_array(config('services.flitt.installment_bank'), self::BANKS, true);
    }

    protected function checkoutOptions(): array
    {
        return [
            'payment_systems' => 'installments',
            'payment_method' => (string) config('services.flitt.installment_bank'),
        ];
    }
}
