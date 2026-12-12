<?php

namespace Tests\Feature;

use App\Livewire\Pages\Orders;
use App\Models\AppSetting;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\Product;
use App\Models\User;
use App\Services\OnlineOrderService;
use App\Services\OrderService;
use App\Services\Payments\PaystackGateway;
use App\Sms\SmsSender;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Online ordering from home: the public menu, placing and paying an order (Paystack), confirmation by
 * webhook, the texts to the customer, rate limits, and the hand-over by the bar.
 */
class OnlineOrderingTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'sk_test_123';

    private const WEBHOOK = 'whsec_test_456';

    private const PAYSTACK = 'https://paystack.test';

    private int $beer;

    private int $jollof;

    private FakeSms $sms;

    private User $bartender;

    private User $waiter;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-08 16:00:00');

        config([
            'paystack.base_url' => self::PAYSTACK,
            'paystack.currency' => 'GHS',
            'online_orders.email_domain' => 'customers.test',
            'online_orders.limits.phone_per_hour' => 3,
            'online_orders.limits.phone_open' => 2,
            'online_orders.limits.device_per_hour' => 6,
            'online_orders.limits.ip_per_hour' => 10,
        ]);

        $this->app->instance(PaystackGateway::class, new PaystackGateway(self::SECRET, self::WEBHOOK, self::PAYSTACK));
        $this->sms = new FakeSms;
        $this->app->instance(SmsSender::class, $this->sms);

        $drinks = DB::table('categories')->insertGetId(['name' => 'drinks', 'created_at' => now(), 'updated_at' => now()]);
        $food = DB::table('categories')->insertGetId(['name' => 'Food', 'created_at' => now(), 'updated_at' => now()]);

        $this->beer = $this->product($drinks, 'Club Beer', 30);
        DB::table('stocks')->insert(['product_id' => $this->beer, 'total_units' => 100, 'cost_price' => 20, 'cost_margin' => 10, 'total_cost' => 2000, 'created_at' => now()->subDay(), 'updated_at' => now()->subDay()]);
        $this->jollof = $this->product($food, 'Jollof Rice', 75);

        $this->bartender = $this->userWith(['orders' => ['view', 'modify'], 'kitchen' => ['view']], 'Akua');
        $this->waiter = $this->userWith(['orders' => ['view', 'create'], 'drink_orders' => ['view', 'create'], 'food_orders' => ['view', 'create']], 'Garnet');
        $this->manager = $this->userWith(['orders' => ['view', 'create', 'modify'], 'order_debts' => ['view', 'modify'], 'kitchen' => ['view', 'create', 'modify']], 'Boss');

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
    private function userWith(array $grants, string $name): User
    {
        $roleId = DB::table('roles')->insertGetId(['name' => 'Role '.uniqid(), 'created_at' => now(), 'updated_at' => now()]);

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

    /** A valid checkout form, submitted after the minimum wait. */
    private function form(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Kwame Mensah',
            'phone' => '0241234567',
            'fulfilment' => 'pickup',
            'items' => [$this->beer => 2, $this->jollof => 1],
        ], $overrides);
    }

    private function submit(array $form = [], ?int $startedSecondsAgo = 10)
    {
        $session = $startedSecondsAgo === null ? [] : ['online_form_started' => now()->subSeconds($startedSecondsAgo)->timestamp];

        return $this->withSession($session)->post('/order', $this->form($form));
    }

    private function paystackInitializes(string $url = 'https://checkout.paystack.test/abc'): void
    {
        Http::fake([
            self::PAYSTACK.'/transaction/initialize' => Http::response(['status' => true, 'data' => ['authorization_url' => $url, 'reference' => 'x']]),
        ]);
    }

    private function signedWebhook(array $payload, bool $legacy = true): array
    {
        $raw = json_encode($payload);

        $server = $legacy
            ? ['HTTP_X_PAYSTACK_SIGNATURE' => hash_hmac('sha512', $raw, self::SECRET)]
            : ['HTTP_PAYSTACK_SIGNATURE' => 't='.time().',v1='.hash_hmac('sha512', time().'.'.$raw, self::WEBHOOK)];

        return [$raw, $server];
    }

    private function postWebhook(array $payload, bool $legacy = true)
    {
        [$raw, $server] = $this->signedWebhook($payload, $legacy);

        return $this->call('POST', '/webhooks/paystack', [], [], [], $server + ['CONTENT_TYPE' => 'application/json'], $raw);
    }

    /** Paystack says the payment for this reference succeeded for the given amount. */
    private function paystackSaysPaid(?int $amountPesewas = null, string $currency = 'GHS'): void
    {
        Http::fake([
            self::PAYSTACK.'/transaction/verify/*' => function ($request) use ($amountPesewas, $currency) {
                return Http::response([
                    'status' => true,
                    'data' => ['status' => 'success', 'amount' => $amountPesewas, 'currency' => $currency, 'gateway_response' => 'Successful'],
                ]);
            },
        ]);
    }

    private function paystackWebhookFor(Order $order, string $event = 'charge.success'): array
    {
        $reference = OrderPayment::where('order_id', $order->id)->latest('id')->value('client_reference');

        return ['event' => $event, 'data' => ['reference' => $reference, 'amount' => (int) round((float) $order->total * 100), 'currency' => 'GHS']];
    }

    private function onlineOrder(array $items = [], string $fulfilment = 'pickup'): Order
    {
        $this->paystackInitializes();
        $this->submit(['items' => $items ?: [$this->beer => 1], 'fulfilment' => $fulfilment, 'address' => 'Plot 4, Adum']);

        return Order::where('channel', Order::CHANNEL_ONLINE)->latest('id')->firstOrFail();
    }

    private function confirm(Order $order): void
    {
        $this->paystackSaysPaid((int) round((float) $order->total * 100));
        $this->postWebhook($this->paystackWebhookFor($order))->assertOk();
    }

    // ------------------------------------------------------------------ the public menu

    public function test_the_menu_is_public_and_lists_food_and_drinks_with_sold_out_marked(): void
    {
        Product::where('id', $this->jollof)->update(['sold_out_at' => now()]);

        $this->get('/order')
            ->assertOk()
            ->assertSee('Club Beer')
            ->assertSee('Jollof Rice')
            ->assertSee('Sold out')
            ->assertSeeHtml('id="pay-button"');
    }

    public function test_games_like_snooker_are_not_on_the_online_menu_and_cannot_be_ordered(): void
    {
        $games = DB::table('categories')->insertGetId(['name' => 'games', 'created_at' => now(), 'updated_at' => now()]);
        $snooker = $this->product($games, 'Snooker Table Coins', 5);

        $this->get('/order')->assertOk()->assertDontSee('Snooker Table Coins');

        $this->submit(['items' => [$snooker => 1]])->assertSessionHasErrors('order');
        $this->assertSame(0, Order::where('channel', Order::CHANNEL_ONLINE)->count());
    }

    public function test_the_menu_says_ordering_is_closed_when_staff_have_switched_it_off(): void
    {
        AppSetting::putFlag(OnlineOrderService::SETTING_ENABLED, false);

        $this->get('/order')->assertOk()->assertSee('Online ordering is closed right now')->assertDontSeeHtml('id="pay-button"');
    }

    // ------------------------------------------------------------------ placing and paying

    public function test_a_customer_order_is_saved_awaiting_payment_and_sent_to_paystack(): void
    {
        $this->paystackInitializes('https://checkout.paystack.test/pay-me');

        $response = $this->submit();

        $response->assertRedirect('https://checkout.paystack.test/pay-me');

        $order = Order::where('channel', Order::CHANNEL_ONLINE)->firstOrFail();
        $this->assertSame(Order::STATUS_AWAITING_PAYMENT, $order->status);
        $this->assertStringStartsWith('ONL-', $order->code);
        $this->assertSame('ONL-2026-12001', $order->code);
        $this->assertNull($order->taken_by);
        $this->assertSame('Online order', $order->taken_by_name);
        $this->assertSame('+233241234567', $order->customer_phone);
        $this->assertSame('135.00', (string) $order->total); // 2 x 30 + 1 x 75

        $payment = OrderPayment::where('order_id', $order->id)->firstOrFail();
        $this->assertSame('ONL-'.$order->id.'-233241234567-1', $payment->client_reference);
        $this->assertSame(OrderPayment::STATUS_PENDING, $payment->status);

        Http::assertSent(function ($request) use ($order) {
            return $request->url() === self::PAYSTACK.'/transaction/initialize'
                && $request['amount'] === 13500                       // pesewas
                && $request['currency'] === 'GHS'
                && $request['email'] === '233241234567@customers.test' // placeholder payer email from the phone
                && str_starts_with($request['reference'], 'ONL-'.$order->id.'-233241234567-');
        });
    }

    public function test_an_order_awaiting_payment_is_not_on_any_board(): void
    {
        $order = $this->onlineOrder();

        $this->assertNotContains($order->id, Order::open()->pluck('id')->all());
        $this->assertSame(0, app(OrderService::class)->board()['pending'] ? 1 : 0, 'nothing on the bar board yet');
    }

    public function test_ordering_is_refused_while_it_is_switched_off(): void
    {
        AppSetting::putFlag(OnlineOrderService::SETTING_ENABLED, false);
        Http::fake();

        $this->submit()->assertSessionHasErrors('order');

        $this->assertSame(0, Order::count());
        Http::assertNothingSent();
    }

    public function test_a_filled_honeypot_is_rejected(): void
    {
        $this->withSession(['online_form_started' => now()->subSeconds(10)->timestamp])
            ->post('/order', $this->form(['website' => 'http://spam.example']))
            ->assertStatus(422);

        $this->assertSame(0, Order::count());
    }

    public function test_a_form_submitted_instantly_is_refused_as_a_bot(): void
    {
        Http::fake();

        $this->submit(startedSecondsAgo: 0)->assertSessionHasErrors('order');

        $this->assertSame(0, Order::count());
    }

    public function test_delivery_needs_an_address_and_pickup_does_not(): void
    {
        Http::fake();

        $this->submit(['fulfilment' => 'delivery', 'address' => ''])->assertSessionHasErrors('address');
        $this->assertSame(0, Order::count());

        $this->paystackInitializes();
        $this->submit(['fulfilment' => 'pickup', 'address' => ''])->assertRedirect();
        $this->assertNull(Order::first()->delivery_address);
    }

    public function test_an_invalid_mobile_number_is_refused_with_a_message(): void
    {
        Http::fake();

        $this->submit(['phone' => '12345'])->assertSessionHasErrors('order');
        $this->assertSame(0, Order::count());
    }

    public function test_a_customer_cannot_have_two_orders_unfinished_at_once(): void
    {
        $this->onlineOrder();
        $this->onlineOrder();

        Http::fake();
        $this->submit()->assertSessionHasErrors('order');

        $this->assertSame(2, Order::where('channel', 'online')->count());
    }

    public function test_one_phone_can_place_only_three_orders_an_hour(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $order = $this->onlineOrder([$this->beer => 1]);
            $this->confirm($order);
            app(OrderService::class)->markReady($order->fresh(), $this->bartender, 'bar');
            app(OnlineOrderService::class)->handOver($order->fresh(), $this->bartender);
        }

        // Three placed this hour: the fourth is refused, even though none of them is still open.
        Http::fake();
        $this->submit()->assertSessionHasErrors('order');

        $this->assertSame(3, Order::where('channel', 'online')->count());
    }

    // ------------------------------------------------------------------ paystack confirmation

    public function test_a_valid_webhook_confirms_the_order_once_and_texts_the_customer(): void
    {
        $order = $this->onlineOrder([$this->beer => 2]);

        $this->confirm($order);

        $order->refresh();
        $this->assertSame(Order::STATUS_PENDING, $order->status);
        $this->assertSame(Order::PAYMENT_PAID, $order->payment_status);
        $this->assertSame('momo', $order->payment_method);
        $this->assertNotNull($order->paid_at);
        $this->assertSame(OrderPayment::STATUS_PAID, OrderPayment::where('order_id', $order->id)->value('status'));

        $this->assertCount(1, $this->sms->sent);
        $this->assertSame('+233241234567', $this->sms->sent[0]['to']);
        $this->assertStringContainsString($order->code, $this->sms->sent[0]['message']);
        $this->assertStringContainsString('payment received', $this->sms->sent[0]['message']);
    }

    public function test_a_repeated_webhook_changes_nothing_and_texts_nobody_twice(): void
    {
        $order = $this->onlineOrder([$this->beer => 1]);
        $this->confirm($order);
        $this->confirm($order);

        $this->assertCount(1, $this->sms->sent);
        $this->assertSame(Order::STATUS_PENDING, $order->fresh()->status);
    }

    public function test_a_webhook_with_a_bad_signature_is_refused_and_changes_nothing(): void
    {
        $order = $this->onlineOrder();
        $this->paystackSaysPaid((int) round((float) $order->total * 100));

        $raw = json_encode($this->paystackWebhookFor($order));

        $this->call('POST', '/webhooks/paystack', [], [], [], ['HTTP_X_PAYSTACK_SIGNATURE' => 'forged', 'CONTENT_TYPE' => 'application/json'], $raw)
            ->assertStatus(401);

        $this->assertSame(Order::STATUS_AWAITING_PAYMENT, $order->fresh()->status);
        $this->assertCount(0, $this->sms->sent);
    }

    public function test_a_signed_webhook_is_still_checked_with_paystack_before_confirming(): void
    {
        $order = $this->onlineOrder();

        // Signed correctly, but Paystack says the payment has not succeeded.
        Http::fake([self::PAYSTACK.'/transaction/verify/*' => Http::response(['status' => true, 'data' => ['status' => 'pending', 'amount' => null]])]);
        $this->postWebhook($this->paystackWebhookFor($order))->assertOk();

        $this->assertSame(Order::STATUS_AWAITING_PAYMENT, $order->fresh()->status);
    }

    public function test_an_amount_that_does_not_match_the_order_does_not_confirm_it(): void
    {
        $order = $this->onlineOrder([$this->beer => 2]);

        $this->paystackSaysPaid(100); // 1 GHS, the order is 60 GHS
        $this->postWebhook($this->paystackWebhookFor($order))->assertOk();

        $this->assertSame(Order::STATUS_AWAITING_PAYMENT, $order->fresh()->status);
        $this->assertSame(OrderPayment::STATUS_FAILED, OrderPayment::where('order_id', $order->id)->value('status'));
        $this->assertCount(0, $this->sms->sent);
    }

    public function test_a_payment_in_another_currency_does_not_confirm_the_order(): void
    {
        $order = $this->onlineOrder([$this->beer => 1]);

        $this->paystackSaysPaid((int) round((float) $order->total * 100), 'USD');
        $this->postWebhook($this->paystackWebhookFor($order))->assertOk();

        $this->assertSame(Order::STATUS_AWAITING_PAYMENT, $order->fresh()->status);
    }

    public function test_a_failed_payment_keeps_the_order_open_for_another_try_with_a_new_reference(): void
    {
        Http::fake([
            self::PAYSTACK.'/transaction/initialize' => Http::sequence()
                ->push(['status' => true, 'data' => ['authorization_url' => 'https://checkout.paystack.test/abc']])
                ->push(['status' => true, 'data' => ['authorization_url' => 'https://checkout.paystack.test/second']]),
            self::PAYSTACK.'/transaction/verify/*' => Http::response(['status' => true, 'data' => ['status' => 'failed', 'gateway_response' => 'Declined']]),
        ]);

        $this->submit(['items' => [$this->beer => 1]])->assertRedirect('https://checkout.paystack.test/abc');
        $order = Order::where('channel', Order::CHANNEL_ONLINE)->latest('id')->firstOrFail();

        $this->postWebhook($this->paystackWebhookFor($order, 'charge.failed'))->assertOk();

        $this->assertSame(Order::STATUS_AWAITING_PAYMENT, $order->fresh()->status);
        $this->assertSame(OrderPayment::STATUS_FAILED, OrderPayment::where('order_id', $order->id)->value('status'));

        $this->withSession([])->post("/order/{$order->code}/pay", ['t' => $order->tracking_token])
            ->assertRedirect('https://checkout.paystack.test/second');

        $this->assertSame(2, OrderPayment::where('order_id', $order->id)->count());
        $this->assertSame('ONL-'.$order->id.'-233241234567-2', OrderPayment::where('order_id', $order->id)->latest('id')->value('client_reference'));
    }

    public function test_a_failed_sms_does_not_stop_the_order_being_confirmed(): void
    {
        $order = $this->onlineOrder([$this->beer => 1]);
        $this->sms->fail = true;

        $this->confirm($order);

        $this->assertSame(Order::STATUS_PENDING, $order->fresh()->status);
    }

    public function test_an_order_not_paid_within_the_window_is_cancelled_and_never_shown(): void
    {
        $order = $this->onlineOrder([$this->beer => 1]);
        Http::fake([self::PAYSTACK.'/transaction/verify/*' => Http::response(['status' => true, 'data' => ['status' => 'abandoned']])]);

        Carbon::setTestNow(now()->addMinutes(31));
        $this->artisan('online-orders:expire')->assertSuccessful();

        $order->refresh();
        $this->assertSame(Order::STATUS_CANCELLED, $order->status);
        $this->assertSame('Payment was not completed within 30 minutes.', $order->cancel_reason);
        // Paystack reported the payment as abandoned, so the attempt is failed; nothing is left open.
        $this->assertSame(0, OrderPayment::where('order_id', $order->id)->active()->count());
    }

    // ------------------------------------------------------------------ tracking

    public function test_the_tracking_page_needs_the_secret_token(): void
    {
        $order = $this->onlineOrder();

        $this->get("/order/{$order->code}")->assertNotFound();
        $this->get("/order/{$order->code}?t=wrong")->assertNotFound();
        $this->get("/order/{$order->code}?t={$order->tracking_token}")->assertOk()->assertSee($order->code);
    }

    public function test_the_home_page_is_public_and_leads_to_the_menu_and_staff_login(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('Order your')
            ->assertSee('data-testid="cart-button"', false)
            ->assertSee('data-header-panel', false)
            ->assertSee('aria-label="Open menu"', false)
            ->assertSee(route('online.menu'), false)
            ->assertSee('Staff log in')
            ->assertSee(route('login'), false);
    }

    public function test_the_home_page_slider_shows_available_foods_with_prices(): void
    {
        $name = Product::find($this->jollof)->name;

        $this->get('/')->assertOk()->assertSee($name)->assertSee('GH₵');
    }

    public function test_the_home_page_slider_shows_food_and_not_drinks(): void
    {
        $this->get('/')->assertOk()->assertSee('Jollof Rice')->assertDontSee('Club Beer');
    }

    public function test_the_menu_lists_food_before_drinks(): void
    {
        $html = $this->get('/order')->assertOk()->getContent();

        $this->assertLessThan(strpos($html, 'Club Beer'), strpos($html, 'Jollof Rice'));
    }

    public function test_the_track_order_form_lives_on_the_ordering_page(): void
    {
        $this->get(route('online.menu'))->assertOk()->assertSee('id="track"', false)->assertSee(route('online.find'), false);
    }

    public function test_the_staff_dashboard_moved_off_the_root_and_still_needs_a_login(): void
    {
        $this->get(route('dashboard'))->assertRedirect(route('login'));
    }

    public function test_a_customer_finds_their_order_with_its_number_and_phone(): void
    {
        $order = $this->onlineOrder();

        $this->post(route('online.find'), ['code' => $order->code, 'phone' => '0241234567'])
            ->assertRedirect(route('online.track', ['code' => $order->code, 't' => $order->tracking_token]));
    }

    public function test_the_order_number_can_be_typed_in_lower_case_but_digits_alone_are_refused(): void
    {
        $order = $this->onlineOrder();

        $this->post(route('online.find'), ['code' => strtolower($order->code), 'phone' => '0241234567'])
            ->assertRedirect(route('online.track', ['code' => $order->code, 't' => $order->tracking_token]));

        $this->post(route('online.find'), ['code' => substr($order->code, strlen('ONL-2026-')), 'phone' => '0241234567'])
            ->assertSessionHasErrors('track');
    }

    public function test_a_wrong_phone_or_number_finds_nothing_and_says_the_same_thing_for_both(): void
    {
        $order = $this->onlineOrder();

        $this->post(route('online.find'), ['code' => $order->code, 'phone' => '0200000000'])
            ->assertSessionHasErrors('track');

        $this->post(route('online.find'), ['code' => 'ONL-9999', 'phone' => '0241234567'])
            ->assertSessionHasErrors('track');
    }

    public function test_a_malformed_order_number_is_refused_without_a_lookup(): void
    {
        $this->onlineOrder();

        $this->post(route('online.find'), ['code' => 'ORD-0001', 'phone' => '0241234567'])
            ->assertSessionHasErrors('track');
    }

    public function test_order_again_puts_the_earlier_items_in_a_new_cart_at_today_s_prices(): void
    {
        $order = $this->onlineOrder([$this->beer => 2, $this->jollof => 1]);

        $this->post(route('online.reorder', ['code' => $order->code]), ['t' => $order->tracking_token])
            ->assertRedirect(route('online.menu'))
            ->assertSessionHas('reorder', [$this->beer => 2, $this->jollof => 1]);

        $this->get('/order')->assertOk()->assertSee('"'.$this->beer.'":2', false)->assertDontSee('reorder-skipped');
    }

    public function test_items_no_longer_orderable_are_left_out_and_named(): void
    {
        $order = $this->onlineOrder([$this->beer => 1, $this->jollof => 1]);
        Product::where('id', $this->jollof)->update(['sold_out_at' => now()]);

        $this->post(route('online.reorder', ['code' => $order->code]), ['t' => $order->tracking_token])
            ->assertSessionHas('reorder', [$this->beer => 1])
            ->assertSessionHas('reorder_skipped', ['Jollof Rice']);

        $this->get('/order')->assertOk()->assertSee('data-testid="reorder-skipped"', false)->assertSee('Jollof Rice');
    }

    public function test_when_nothing_is_available_the_customer_is_sent_back_with_a_message(): void
    {
        $order = $this->onlineOrder([$this->beer => 1]);
        Product::where('id', $this->beer)->update(['sold_out_at' => now()]);

        $this->post(route('online.reorder', ['code' => $order->code]), ['t' => $order->tracking_token])
            ->assertRedirect(route('online.track', ['code' => $order->code, 't' => $order->tracking_token]))
            ->assertSessionHasErrors('reorder');
    }

    public function test_order_again_needs_the_secret_token(): void
    {
        $order = $this->onlineOrder();

        $this->post(route('online.reorder', ['code' => $order->code]), ['t' => 'wrong'])->assertNotFound();
    }

    public function test_the_order_again_button_shows_on_a_finished_order_only(): void
    {
        $order = $this->onlineOrder();
        $url = "/order/{$order->code}?t={$order->tracking_token}";

        $this->get($url)->assertDontSee('Order again');

        $order->update(['status' => Order::STATUS_CLOSED]);
        $this->get($url)->assertOk()->assertSee('Order again')->assertSee('data-testid="reorder-form"', false);
    }

    public function test_menu_items_not_ordered_do_not_count_towards_the_line_limit(): void
    {
        config(['online_orders.max_lines' => 3]);
        $category = DB::table('products')->where('id', $this->beer)->value('category_id');
        $items = [$this->beer => 2];
        for ($i = 1; $i <= 10; $i++) {
            $items[$this->product($category, 'Extra '.$i, 10)] = 0;
        }
        $this->paystackInitializes();

        $this->submit(['items' => $items])->assertRedirect('https://checkout.paystack.test/abc');
        $this->assertSame(1, Order::where('channel', Order::CHANNEL_ONLINE)->count());
    }

    public function test_an_order_with_more_items_than_the_limit_is_refused_with_a_clear_message(): void
    {
        config(['online_orders.max_lines' => 2]);
        $category = DB::table('products')->where('id', $this->beer)->value('category_id');
        $items = [$this->beer => 1, $this->jollof => 1, $this->product($category, 'Extra', 10) => 1];

        $this->submit(['items' => $items])->assertSessionHasErrors(['order' => 'An online order can have at most 2 different items. Remove some and try again.']);
        $this->assertSame(0, Order::where('channel', Order::CHANNEL_ONLINE)->count());
    }

    public function test_an_order_with_no_items_is_refused_with_a_clear_message(): void
    {
        $this->submit(['items' => [$this->beer => 0, $this->jollof => 0]])
            ->assertSessionHasErrors(['order' => 'Add at least one item to your order.']);
    }

    public function test_a_second_order_says_how_long_the_first_one_has_been_waiting_and_how_long_to_pay(): void
    {
        config(['online_orders.limits.phone_open' => 1]);
        Order::create([
            'code' => 'ONL-2026-11001', 'channel' => Order::CHANNEL_ONLINE, 'fulfilment' => 'pickup',
            'customer_name' => 'Kwame', 'customer_phone' => '+233241234567', 'status' => Order::STATUS_AWAITING_PAYMENT,
            'payment_status' => Order::PAYMENT_UNPAID, 'taken_by' => null, 'taken_by_name' => 'Online order', 'total' => 25,
            'tracking_token' => str_repeat('a', 48), 'created_at' => now()->subMinutes(5), 'updated_at' => now()->subMinutes(5),
        ]);

        $this->submit()->assertSessionHasErrors(['order' => 'Your order ONL-2026-11001 was placed 5 minutes ago and is waiting for payment. Pay within 25 minutes or it is cancelled. You can place another order after that.']);
    }

    public function test_the_tracking_page_confirms_a_payment_that_was_missed_by_the_webhook(): void
    {
        $order = $this->onlineOrder([$this->beer => 1]);
        $this->paystackSaysPaid((int) round((float) $order->total * 100));

        $this->get("/order/{$order->code}?t={$order->tracking_token}")->assertOk();

        $this->assertSame(Order::STATUS_PENDING, $order->fresh()->status);
    }

    // ------------------------------------------------------------------ bar and kitchen

    public function test_a_paid_online_order_reaches_the_board_and_the_food_goes_to_the_kitchen(): void
    {
        $order = $this->onlineOrder([$this->beer => 1, $this->jollof => 1]);
        $this->confirm($order);

        $this->assertTrue(Order::open()->whereKey($order->id)->exists());
        $this->assertSame(1, $order->foodOrders()->count(), 'the food part is a kitchen order');
    }

    public function test_ready_text_is_sent_only_when_the_bar_and_the_kitchen_are_both_ready(): void
    {
        $order = $this->onlineOrder([$this->beer => 1, $this->jollof => 1]);
        $this->confirm($order);
        $orders = app(OrderService::class);

        $orders->markReady($order->fresh(), $this->bartender, 'bar');
        $this->assertCount(1, $this->sms->sent, 'only the payment text so far');

        $orders->markReady($order->fresh(), $this->manager, 'kitchen');
        $this->assertCount(2, $this->sms->sent);
        $this->assertStringContainsString('ready for pickup', $this->sms->sent[1]['message']);
    }

    public function test_only_the_bartender_or_a_manager_hands_over_a_ready_online_order(): void
    {
        $order = $this->onlineOrder([$this->beer => 1]);
        $this->confirm($order);
        $service = app(OnlineOrderService::class);

        try {
            $service->handOver($order->fresh(), $this->waiter);
            $this->fail('A waiter cannot hand over an online order.');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('bartender or a manager', $e->getMessage());
        }

        try {
            $service->handOver($order->fresh(), $this->bartender);
            $this->fail('Not ready yet.');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('not finished', $e->getMessage());
        }

        app(OrderService::class)->markReady($order->fresh(), $this->bartender, 'bar');

        $service->handOver($order->fresh(), $this->bartender);

        $order->refresh();
        $this->assertSame(Order::STATUS_CLOSED, $order->status);
        $this->assertSame(OrderPayment::STATUS_PAID, OrderPayment::where('order_id', $order->id)->value('status'));
        $this->assertSame('Akua', $order->closed_by_name);
    }

    public function test_counter_actions_refuse_an_online_order(): void
    {
        $order = $this->onlineOrder([$this->beer => 1]);
        $this->confirm($order);
        $orders = app(OrderService::class);

        foreach ([
            fn () => $orders->cancel($order->fresh(), $this->manager, 'changed mind'),
            fn () => $orders->addItems($order->fresh(), $this->manager, [$this->beer => 1]),
            fn () => $orders->closeWithCash($order->fresh(), $this->manager),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('An online order cannot be changed from the counter.');
            } catch (\DomainException $e) {
                $this->assertStringContainsString('Hand them over from the Orders board', $e->getMessage());
            }
        }
    }

    public function test_the_board_shows_online_orders_and_the_bar_can_hand_them_over(): void
    {
        $order = $this->onlineOrder([$this->beer => 1], 'delivery');
        $this->confirm($order);
        app(OrderService::class)->markReady($order->fresh(), $this->bartender, 'bar');

        $this->actingAs($this->bartender);

        Livewire::test(Orders::class)
            ->assertSee('Online · Delivery')
            ->assertSeeHtml('data-testid="hand-over"')
            ->call('handOver', $order->id)
            ->assertHasNoErrors();

        $this->assertSame(Order::STATUS_CLOSED, $order->fresh()->status);
    }

    public function test_the_on_off_switch_is_for_the_bar_and_managers(): void
    {
        $this->actingAs($this->waiter);
        Livewire::test(Orders::class)->assertDontSeeHtml('data-testid="online-switch"');

        $this->actingAs($this->bartender);
        Livewire::test(Orders::class)
            ->assertSeeHtml('data-testid="online-switch"')
            ->call('toggleOnlineOrdering');

        $this->assertFalse(app(OnlineOrderService::class)->isEnabled());
        $this->assertDatabaseHas('activity_logs', ['action_type' => 'online_ordering_off']);
    }

    public function test_the_counter_order_number_is_unchanged_by_online_orders(): void
    {
        $this->onlineOrder([$this->beer => 1]);

        $counter = app(OrderService::class)->place($this->waiter, 'Walk in', '0244000000', [$this->beer => 1]);

        $this->assertStringStartsWith('ORD-', $counter->code);
        $this->assertSame(Order::CHANNEL_COUNTER, $counter->channel);
    }

    // ------------------------------------------------------------------ gateway

    public function test_the_gateway_reads_the_paystack_signature_both_ways(): void
    {
        $gateway = new PaystackGateway(self::SECRET, self::WEBHOOK, self::PAYSTACK);
        $raw = '{"event":"charge.success"}';

        $this->assertTrue($gateway->verifyWebhookSignature($raw, null, hash_hmac('sha512', $raw, self::SECRET)));
        $this->assertFalse($gateway->verifyWebhookSignature($raw, null, hash_hmac('sha512', $raw, 'wrong')));
        $this->assertFalse($gateway->verifyWebhookSignature($raw, 't='.(time() - 3600).',v1=abc', null), 'old signed timestamp');

        $stamp = time();
        $this->assertTrue($gateway->verifyWebhookSignature($raw, 't='.$stamp.',v1='.hash_hmac('sha512', $stamp.'.'.$raw, self::WEBHOOK), null));
    }

    // ------------------------------------------------------------------ menu images

    public function test_a_picture_must_be_a_jpg_png_or_webp_image_under_ten_megabytes(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        $this->actingAs($this->manager);

        Livewire::test(\App\Livewire\Pages\Products::class)
            ->call('editProduct', $this->beer)
            ->set('image', \Illuminate\Http\UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf'))
            ->call('updateProduct')
            ->assertHasErrors(['image']);

        $this->assertNull(Product::find($this->beer)->image_path);
    }
}

/** Records texts instead of sending them. */
class FakeSms implements SmsSender
{
    /** @var list<array{to: string, message: string}> */
    public array $sent = [];

    public bool $fail = false;

    public function send(string $to, string $message): ?string
    {
        if ($this->fail) {
            throw new \RuntimeException('Arkesel is down');
        }

        $this->sent[] = ['to' => $to, 'message' => $message];

        return null;
    }
}
