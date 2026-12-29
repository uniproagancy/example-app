<?php

namespace App\Http\Controllers;

use App\Support\Referrals;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Cookie;

class ReferralLinkController extends Controller
{
    public function __invoke(string $code): RedirectResponse
    {
        $owner = Referrals::owner($code);

        if ($owner && ! auth()->user()?->is($owner)) {
            Cookie::queue(Referrals::COOKIE, $owner->referral_code, Referrals::COOKIE_MINUTES);
            session()->flash('toast', __('account.invite.welcome', ['percent' => Referrals::value('referral_friend_percent')]));
        }

        return redirect()->route('home');
    }
}
