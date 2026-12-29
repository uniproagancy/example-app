<?php

namespace App\Filament\Resources\Referrals\Pages;

use App\Filament\Resources\Referrals\ReferralResource;
use Filament\Resources\Pages\ManageRecords;

class ManageReferrals extends ManageRecords
{
    protected static string $resource = ReferralResource::class;

    public function getSubheading(): ?string
    {
        return __('admin.referrals.help');
    }
}
