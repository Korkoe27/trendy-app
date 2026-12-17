<?php

namespace Tests\Feature;

use App\Livewire\Pages\Settings;
use App\Models\AppSetting;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\PromoCode;
use App\Models\User;
use App\Services\FoodOrderService;
use App\Services\FoodSalesService;
use App\Services\OnlineOrderService;
use App\Services\OnlineSalesService;
use App\Services\OrderService;
use App\Services\Payments\PaystackGateway;
use App\Services\PromoCodeService;
use App\Sms\SmsSender;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\TestCase;

/** Promo codes: only the Super Admin creates them and sets the percentage; customers use them at checkout. */
class PromoCodeTest extends TestCase
{
    use RefreshDatabase;

    private const PAYSTACK = 'https://paystack.test';

    private int $beer;

    private int $jollof;

    private User $superAdmin;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-13 12:00:00');
        config([
            'paystack.base_url' => self::PAYSTACK,
            'paystack.currency' => 'GHS',
            'online_orders.email_domain' => 'customers.test',
        ]);
        $this->app->instance(PaystackGateway::class, new PaystackGateway('sk_test_123', 'whsec_test_456', self::PAYSTACK));
        $this->app->instance(SmsSender::class, new class implements SmsSender
        {
            public function send(string $to, string $message): ?string
            {
                return null;
            }
        });

        $drinks = DB::table('categories')->insertGetId(['name' => 'drinks', 'created_at' => now(), 'updated_at' => now()]);
        $food = DB::table('categories')->insertGetId(['name' => 'Food', 'created_at' => now(), 'updated_at' => now()]);
        $this->beer = $this->product($drinks, 'Club Beer', 30);
        DB::table('stocks')->insert(['product_id' => $this->beer, 'total_units' => 100, 'cost_price' => 20, 'cost_margin' => 10, 'total_cost' => 2000, 'created_at' => now()->subDay(), 'updated_at' => now()->subDay()]);
        $this->jollof = $this->product($food, 'Jollof Rice', 75);

        $this->superAdmin = $this->userWith('Super Admin', [], 'Kofi');
        $this->manager = $this->userWith('Manager', ['orders' => ['view', 'create', 'modify']], 'Boss');

        AppSetting::putFlag(OnlineOrderService::SETTING_ENABLED, true);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function product(int $categoryId, string $name, float $price): int
    {
        return DB::table('products')->insertGetId(['name' => $name, 'category_id' => $categoryId, 'selling_price' => $price, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** @param array<string, list<string>> $grants */
    private function userWith(string $roleName, array $grants, string $name): User
    {
        $roleId = DB::table('roles')->insertGetId(['name' => $roleName, 'created_at' => now(), 'updated_at' => now()]);

        foreach ($grants as $module => $actions) {
            $moduleId = DB::table('modules')->where('name', $module)->value('id')
                ?? DB::table('modules')->insertGetId(['name' => $module, 'created_at' => now(), 'updated_at' => now()]);

            DB::table('permissions')->insert([
                'role_id' => $roleId, 'module_id' => $moduleId,
                'can_view' => in_array('view', $actions), 'can_create' => in_array('create', $actions),
                'can_modify' => in_array('modify', $actions), 'can_delete' => in_array('delete', $actions),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return User::forceCreate([
            'name' => $name, 'username' => strtolower($name).uniqid(), 'phone' => '+23324'.random_int(1000000, 9999999),
            'role_id' => $roleId, 'password' => '482913', 'must_change_password' => false,
        ]);
    }

    private function promo(array $overrides = []): PromoCode
    {
        return PromoCode::create(array_merge([
            'code' => 'SAVE10', 'percent' => 10, 'is_active' => true, 'created_by' => $this->superAdmin->id,
        ], $overrides));
    }

    private function checkout(array $overrides = []): TestResponse
    {
        Http::fake([self::PAYSTACK.'/transaction/initialize' => Http::response(['status' => true, 'data' => ['authorization_url' => 'https://checkout.paystack.test/x', 'reference' => 'x']])]);

        return $this->withSession(['online_form_started' => now()->subSeconds(10)->timestamp])->post('/order', array_merge([
            'name' => 'Efua', 'phone' => '0241234567', 'fulfilment' => 'pickup', 'website' => '',
            'items' => [$this->beer => 2, $this->jollof => 1],
        ], $overrides));
    }

    public function test_only_the_super_admin_can_create_a_promo_code(): void
    {
        $this->actingAs($this->manager);

        // Livewire turns the 403 from the component into an error response, so nothing is created.
        Livewire::test(Settings::class)
            ->set('promoCode', 'SAVE10')
            ->set('promoPercent', '10')
            ->call('createPromoCode');

        $this->assertDatabaseMissing('promo_codes', ['code' => 'SAVE10']);
    }

    public function test_a_manager_cannot_create_a_code_through_the_service_either(): void
    {
        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('Only the Super Admin can manage promo codes.');

        app(PromoCodeService::class)->create($this->manager, ['code' => 'SAVE10', 'percent' => 10]);
    }

    public function test_the_super_admin_creates_a_code_with_its_percentage_from_settings(): void
    {
        $this->actingAs($this->superAdmin);

        Livewire::test(Settings::class)
            ->set('promoCode', 'save10')
            ->set('promoPercent', '12.5')
            ->set('promoDescription', 'Christmas')
            ->set('promoMaxUses', '50')
            ->call('createPromoCode')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('promo_codes', ['code' => 'SAVE10', 'percent' => 12.5, 'description' => 'Christmas', 'max_uses' => 50, 'created_by' => $this->superAdmin->id]);
    }

    public function test_the_percentage_must_be_more_than_zero_and_at_most_a_hundred(): void
    {
        foreach (['0', '-5', '101', 'ten'] as $percent) {
            try {
                app(PromoCodeService::class)->create($this->superAdmin, ['code' => 'BAD'.random_int(1, 999), 'percent' => $percent]);
                $this->fail("{$percent}% was accepted");
            } catch (\DomainException $e) {
                $this->assertSame('The discount must be more than 0% and at most 100%.', $e->getMessage());
            }
        }

        app(PromoCodeService::class)->create($this->superAdmin, ['code' => 'FULL', 'percent' => 100]);
        $this->assertDatabaseHas('promo_codes', ['code' => 'FULL', 'percent' => 100]);
    }

    public function test_codes_must_be_well_formed_unique_and_have_a_sensible_date_range(): void
    {
        $service = app(PromoCodeService::class);

        $this->promo();

        $cases = [
            ['code' => 'ab', 'percent' => 5, 'message' => 'A promo code uses 3 to 20 letters or numbers (dashes are allowed), for example SAVE10.'],
            ['code' => 'NO SPACES', 'percent' => 5, 'message' => 'A promo code uses 3 to 20 letters or numbers (dashes are allowed), for example SAVE10.'],
            ['code' => 'save10', 'percent' => 5, 'message' => 'The code SAVE10 already exists. Choose another.'],
            ['code' => 'LATE', 'percent' => 5, 'starts_on' => '2026-12-20', 'ends_on' => '2026-12-10', 'message' => 'The end date must be on or after the start date.'],
            ['code' => 'ZERO', 'percent' => 5, 'max_uses' => '0', 'message' => 'The number of uses must be a whole number of at least 1, or left empty for no limit.'],
        ];

        foreach ($cases as $case) {
            $message = $case['message'];
            unset($case['message']);

            try {
                $service->create($this->superAdmin, $case);
                $this->fail('A bad code was accepted: '.$case['code']);
            } catch (\DomainException $e) {
                $this->assertSame($message, $e->getMessage());
            }
        }
    }

    public function test_a_discount_comes_off_the_online_order_and_is_what_paystack_charges(): void
    {
        $this->promo();

        $this->checkout(['promo_code' => 'save10'])->assertRedirect('https://checkout.paystack.test/x');

        $order = Order::where('channel', Order::CHANNEL_ONLINE)->firstOrFail();

        $this->assertSame('SAVE10', $order->promo_code);
        $this->assertSame(135.0, (float) $order->subtotal);       // 2 x 30 + 1 x 75
        $this->assertSame(13.5, (float) $order->discount_amount);
        $this->assertSame(121.5, (float) $order->total);
        $this->assertSame(10.0, (float) $order->discount_percent);

        Http::assertSent(fn ($request) => $request->url() === self::PAYSTACK.'/transaction/initialize' && $request['amount'] === 12150);
    }

    public function test_a_100_percent_code_skips_paystack_and_records_the_order_as_paid(): void
    {
        $this->promo(['code' => 'FREEDAY', 'percent' => 100]);

        $response = $this->checkout(['promo_code' => 'freeday']);

        $order = Order::where('channel', Order::CHANNEL_ONLINE)->firstOrFail();

        $response->assertRedirect(route('online.track', ['code' => $order->code, 't' => $order->tracking_token]));
        Http::assertNothingSent();

        $this->assertSame(0.0, (float) $order->total);
        $this->assertSame(Order::STATUS_PENDING, $order->status);
        $this->assertSame(Order::PAYMENT_PAID, $order->payment_status);
        $this->assertSame('promo', $order->payment_method);
        $this->assertNotNull($order->paid_at);
        $this->assertSame(75.0 + 60.0, (float) $order->discount_amount);
        $this->assertSame('paid', $order->payments()->firstOrFail()->status);
    }

    public function test_food_sales_stay_at_full_price_and_the_discount_is_on_the_house(): void
    {
        $this->promo();

        $order = app(OrderService::class)->placeOnline('Efua', '0241234567', 'pickup', null, [$this->jollof => 1], null, 'token-'.uniqid(), 'SAVE10');
        app(FoodOrderService::class)->sync($order);

        $this->assertSame(67.5, (float) $order->fresh()->total);                                  // what the customer pays
        $this->assertSame(75.0, app(FoodSalesService::class)->forDate('2026-12-13')['revenue']);   // the menu price
        $this->assertSame(75.0, app(FoodSalesService::class)->forDate('2026-12-13')['breakdown'][0]['amount']);
    }

    public function test_the_on_the_house_amount_is_the_discounts_on_the_days_paid_online_orders(): void
    {
        $this->promo(['code' => 'FREEDAY', 'percent' => 100]);
        $this->promo(['code' => 'SAVE10']);

        $paid = app(OrderService::class)->placeOnline('Efua', '0241234567', 'pickup', null, [$this->jollof => 1], null, 'token-'.uniqid(), 'SAVE10');
        $free = app(OrderService::class)->placeOnline('Kofi', '0249876543', 'pickup', null, [$this->beer => 1], null, 'token-'.uniqid(), 'FREEDAY');

        $this->assertSame(0.0, app(OnlineSalesService::class)->forDate('2026-12-13')['discounts'], 'Unpaid orders are not counted yet.');

        $this->assertTrue(app(OrderService::class)->confirmOnlinePayment($paid->fresh(), OrderPayment::create([
            'order_id' => $paid->id, 'client_reference' => 'T-'.$paid->code, 'phone' => $paid->customer_phone,
            'channel' => 'paystack', 'amount' => $paid->total, 'status' => OrderPayment::STATUS_PENDING,
        ])));

        $this->assertTrue(app(OrderService::class)->confirmOnlinePayment($free->fresh(), OrderPayment::create([
            'order_id' => $free->id, 'client_reference' => 'T-'.$free->code, 'phone' => $free->customer_phone,
            'channel' => 'promo', 'amount' => 0, 'status' => OrderPayment::STATUS_PENDING,
        ]), 'promo'));

        // SAVE10 on 75 = 7.50 off; FREEDAY on 30 = 30.00 off.
        $this->assertSame(37.5, app(OnlineSalesService::class)->forDate('2026-12-13')['discounts']);
    }

    public function test_an_order_without_a_code_is_not_discounted(): void
    {
        $this->checkout()->assertRedirect();

        $order = Order::where('channel', Order::CHANNEL_ONLINE)->firstOrFail();

        $this->assertNull($order->promo_code_id);
        $this->assertSame(135.0, (float) $order->total);
        $this->assertSame(0.0, (float) $order->discount_amount);
    }

    public function test_the_checkout_says_why_a_code_does_not_work(): void
    {
        $this->promo(['code' => 'OFF', 'is_active' => false]);
        $this->promo(['code' => 'SOON', 'starts_at' => '2026-12-20 00:00:00']);
        $this->promo(['code' => 'OLD', 'ends_at' => '2026-12-01 23:59:59']);

        $cases = [
            'NOPE' => 'That promo code does not exist. Check it and try again.',
            'OFF' => 'That promo code is no longer active.',
            'SOON' => 'That promo code is not valid yet.',
            'OLD' => 'That promo code has expired.',
        ];

        foreach ($cases as $code => $message) {
            $this->assertSame(['valid' => false, 'percent' => null, 'message' => $message], app(PromoCodeService::class)->preview($code));

            $this->checkout(['promo_code' => $code])->assertSessionHasErrors(['order' => $message]);
        }

        $this->assertSame(0, Order::where('channel', Order::CHANNEL_ONLINE)->count());
    }

    public function test_the_checkout_preview_gives_the_percentage_for_a_working_code(): void
    {
        $this->promo();

        $this->postJson(route('online.promo'), ['code' => 'save10'])
            ->assertOk()
            ->assertJson(['valid' => true, 'percent' => 10.0, 'message' => '10% off applied to your order.']);

        $this->postJson(route('online.promo'), ['code' => ''])
            ->assertOk()
            ->assertJson(['valid' => false, 'percent' => null, 'message' => '']);
    }

    public function test_a_code_with_a_maximum_number_of_uses_stops_at_the_limit_and_a_cancelled_order_gives_its_use_back(): void
    {
        $promo = $this->promo(['max_uses' => 1]);

        $this->checkout(['promo_code' => 'SAVE10'])->assertRedirect();
        $first = Order::where('channel', Order::CHANNEL_ONLINE)->firstOrFail();
        $this->assertSame(1, app(PromoCodeService::class)->uses($promo));
        $this->assertSame('Used up', app(PromoCodeService::class)->status($promo));

        // A second customer is turned away while the first order holds the only use.
        $this->checkout(['promo_code' => 'SAVE10', 'phone' => '0244000111'])->assertSessionHasErrors(['order' => 'That promo code has been used up.']);

        // The first order is cancelled (never paid): the use comes back.
        $first->update(['status' => Order::STATUS_CANCELLED]);

        $this->checkout(['promo_code' => 'SAVE10', 'phone' => '0244000111'])->assertRedirect();
        $this->assertSame(1, app(PromoCodeService::class)->uses($promo));
    }

    public function test_switching_a_code_off_stops_it_working_and_is_recorded(): void
    {
        $promo = $this->promo();

        $this->actingAs($this->superAdmin);
        Livewire::test(Settings::class)->call('togglePromoCode', $promo->id);

        $this->assertFalse($promo->fresh()->is_active);
        $this->assertSame('That promo code is no longer active.', app(PromoCodeService::class)->preview('SAVE10')['message']);
        $this->assertDatabaseHas('activity_logs', ['action_type' => 'promo_code_off']);
    }

    public function test_the_ordering_page_has_the_promo_field_and_the_tracking_page_shows_the_discount(): void
    {
        $this->promo();

        $this->get(route('online.menu'))
            ->assertOk()
            ->assertSee('name="promo_code"', false)
            ->assertSee('data-promo-discount-row', false);

        $order = app(OrderService::class)->placeOnline('Efua', '0241234567', 'pickup', null, [$this->jollof => 1], null, 'secret-token', 'SAVE10');

        $this->get(route('online.track', ['code' => $order->code, 't' => 'secret-token']))
            ->assertOk()
            ->assertSee('Promo SAVE10 (10% off)', false)
            ->assertSee('− GH₵ 7.50', false);
    }
}
