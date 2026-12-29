<?php

namespace Tests\Feature;

use App\Filament\Pages\ManageSettings;
use App\Filament\Resources\Referrals\Pages\ManageReferrals;
use App\Models\Order;
use App\Models\Product;
use App\Models\PromoCode;
use App\Models\Referral;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\ReferralRewardNotification;
use App\Support\Referrals;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Defer\DeferredCallbackCollection;
use Illuminate\Support\Facades\Notification;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class ReferralTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected User $referrer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->refreshApplicationWithLocale('ka');
        Notification::fake();
        Setting::put('referral_enabled', '1');
        $this->referrer = User::factory()->create(['email' => 'owner@mail.ge', 'phone' => '599 11 22 33']);
    }

    protected function checkout(string $phone = '+995 555 12 34 56', string $email = 'nino@mail.ge'): Testable
    {
        $iphone = Product::query()->where('sku', 's25')->sole();
        session(['cart' => [(string) $iphone->id => 1]]);

        return Livewire::test('pages::checkout')
            ->set('firstName', 'ნინო')
            ->set('lastName', 'ბერიძე')
            ->set('phone', $phone)
            ->set('email', $email)
            ->set('address', 'ჭავჭავაძის გამზ. 21')
            ->set('agree', true)
            ->call('choose', 'payment', 'transfer');
    }

    protected function friendOrder(): Order
    {
        $this->checkout()
            ->set('promoInput', Referrals::codeFor($this->referrer))
            ->call('applyPromo')
            ->assertSet('promoFailed', false)
            ->call('placeOrder')
            ->assertHasNoErrors();

        return Order::query()->latest('id')->first();
    }

    public function test_link_remembers_the_invitation_and_checkout_applies_it(): void
    {
        $code = Referrals::codeFor($this->referrer);

        $this->get(Referrals::link($this->referrer))
            ->assertRedirect(route('home'))
            ->assertCookie(Referrals::COOKIE, $code);

        session(['cart' => [(string) Product::query()->where('sku', 's25')->value('id') => 1]]);

        Livewire::withCookies([Referrals::COOKIE => $code])
            ->test('pages::checkout')
            ->assertSet('promoCode', $code)
            ->assertSet('totals.discount', 50.0);
    }

    public function test_friend_gets_a_capped_discount_and_the_referrer_a_single_use_code_after_completion(): void
    {
        $order = $this->friendOrder();

        $this->assertEquals(50, (float) $order->discount);
        $this->assertSame('waiting', Referral::query()->sole()->state());

        $order->update(['status' => 'confirmed']);
        $this->assertNull(Referral::query()->sole()->promo_code_id);

        $order->update(['status' => 'completed']);
        $order->update(['status' => 'confirmed']);
        $order->update(['status' => 'completed']);

        $referral = Referral::query()->sole();
        $reward = $referral->promoCode;

        $this->assertSame('earned', $referral->state());
        $this->assertSame(1, PromoCode::query()->where('code', 'like', 'BONUS-%')->count());
        $this->assertNotNull(PromoCode::findUsable($reward->code, 500));
        $this->assertNull(PromoCode::findUsable($reward->code, 100));

        $this->checkout('+995 599 11 22 33', 'owner@mail.ge')
            ->set('promoInput', $reward->code)
            ->call('applyPromo')
            ->call('placeOrder')
            ->assertHasNoErrors();

        $this->assertNull(PromoCode::findUsable($reward->code, 500));
        $this->assertSame('used', Referral::query()->sole()->state());

        Order::query()->latest('id')->first()->update(['status' => 'cancelled']);
        $this->assertNotNull(PromoCode::findUsable($reward->code, 500));
    }

    public function test_reward_is_mailed_once(): void
    {
        $order = $this->friendOrder();
        $order->update(['status' => 'completed']);
        app(DeferredCallbackCollection::class)->invoke();

        Notification::assertSentToTimes($this->referrer, ReferralRewardNotification::class, 1);
    }

    public function test_returned_order_takes_the_unused_reward_back(): void
    {
        $order = $this->friendOrder();
        $order->update(['status' => 'completed']);
        $code = Referral::query()->sole()->promoCode->code;

        $order->update(['status' => 'returned']);

        $this->assertNull(PromoCode::findUsable($code, 500));
        $this->assertSame('lost', Referral::query()->sole()->state());
    }

    public function test_code_works_only_for_someone_elses_first_order(): void
    {
        $code = Referrals::codeFor($this->referrer);

        $this->checkout('599-11-22-33', 'other@mail.ge')
            ->set('promoInput', $code)
            ->call('applyPromo')
            ->assertSet('promoCode', null)
            ->assertSet('promoMessage', __('checkout.promo_first_order'));

        $this->friendOrder();

        $this->checkout('555123456', 'fresh@mail.ge')
            ->set('promoInput', $code)
            ->call('applyPromo')
            ->assertSet('promoCode', null);

        $this->checkout('555 99 99 99', 'fresh@mail.ge')
            ->set('promoInput', $code)
            ->call('applyPromo')
            ->assertSet('promoCode', $code)
            ->set('phone', '555 12 34 56')
            ->call('placeOrder')
            ->assertHasErrors('promo')
            ->assertSet('promoCode', null);

        $this->assertSame(1, Order::query()->count());
    }

    public function test_switched_off_program_gives_nothing(): void
    {
        $code = Referrals::codeFor($this->referrer);
        $this->actingAs($this->referrer);
        $this->get(route('account', ['tab' => 'invite']))->assertOk()->assertSee(Referrals::link($this->referrer));

        Setting::put('referral_enabled', '0');

        $this->assertNull(PromoCode::findUsable($code, 5000));
        $this->get(route('account', ['tab' => 'invite']))->assertOk()->assertDontSee(__('account.invite.title'));
    }

    public function test_admin_sets_the_terms_and_sees_the_list(): void
    {
        $order = $this->friendOrder();
        $this->actingAs(User::factory()->create(['is_admin' => true]));

        Livewire::test(ManageSettings::class)
            ->fillForm(['referral_enabled' => true, 'referral_friend_percent' => 3, 'referral_max_discount' => 0])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(3, Referrals::value('referral_friend_percent'));
        $this->assertEquals(120, Referrals::promoFor(Referrals::codeFor($this->referrer), 4000)->discountFor(4000));

        Livewire::test(ManageReferrals::class)->assertCanSeeTableRecords(Referral::all())->assertSee($order->number);
    }
}
