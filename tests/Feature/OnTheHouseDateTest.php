<?php

namespace Tests\Feature;

use App\Livewire\Pages\Inventory;
use App\Models\AppSetting;
use App\Models\OrderPayment;
use App\Models\PromoCode;
use App\Models\User;
use App\Services\OnlineOrderService;
use App\Services\OnlineSalesService;
use App\Services\OrderService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class OnTheHouseDateTest extends TestCase
{
    use RefreshDatabase;

    private int $snack;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-17 20:00:00');
        config(['pricing.day_ends_at' => '03:00']);
        DB::connection()->getPdo()->sqliteCreateFunction('TO_CHAR', fn ($value) => substr((string) $value, 0, 7));

        $food = DB::table('categories')->insertGetId(['name' => 'Food', 'created_at' => now(), 'updated_at' => now()]);
        $this->snack = DB::table('products')->insertGetId(['name' => 'Meat pie', 'category_id' => $food, 'selling_price' => 5, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);

        $roleId = DB::table('roles')->insertGetId(['name' => 'Bar', 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(User::forceCreate(['name' => 'Akua', 'username' => 'akua', 'phone' => '+233241111111', 'role_id' => $roleId, 'password' => '482913', 'must_change_password' => false]));

        AppSetting::putFlag(OnlineOrderService::SETTING_ENABLED, true);
        PromoCode::create(['code' => 'FREE100', 'percent' => 100, 'is_active' => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_on_the_house_follows_the_business_day_not_the_calendar_day(): void
    {
        // Business day 2026-12-17 runs from 03:00 on the 17th to 03:00 on the 18th.
        $paidAt = [
            '2026-12-17 02:00:00', // still the 16th's session: excluded
            '2026-12-17 15:00:00', // opening time: included
            '2026-12-18 01:00:00', // after midnight, same session: included
            '2026-12-18 03:00:00', // next session starts: excluded
        ];

        foreach ($paidAt as $i => $at) {
            $order = app(OrderService::class)->placeOnline('Efua', '0241234567', 'pickup', null, [$this->snack => 1], null, 'token-'.$i, 'FREE100');
            $payment = OrderPayment::create(['order_id' => $order->id, 'client_reference' => 'T-'.$i, 'phone' => $order->customer_phone, 'channel' => 'promo', 'amount' => 0, 'status' => 'initiated']);
            app(OrderService::class)->confirmOnlinePayment($order->fresh(), $payment, 'promo');
            DB::table('orders')->where('id', $order->id)->update(['paid_at' => $at]);
        }

        $sales = app(OnlineSalesService::class);

        $this->assertSame(10.0, $sales->forDate('2026-12-17')['discounts']);
        $this->assertSame(5.0, $sales->forDate('2026-12-18')['discounts']);
    }

    public function test_a_100_percent_code_bill_is_on_the_house_when_taking_stock_for_that_day(): void
    {
        $order = app(OrderService::class)->placeOnline('Efua', '0241234567', 'pickup', null, [$this->snack => 1], null, 'token-x', 'FREE100');
        $payment = OrderPayment::create(['order_id' => $order->id, 'client_reference' => 'T-1', 'phone' => $order->customer_phone, 'channel' => 'promo', 'amount' => 0, 'status' => 'initiated']);
        app(OrderService::class)->confirmOnlinePayment($order->fresh(), $payment, 'promo');

        $this->assertSame(5.0, (float) $order->fresh()->discount_amount);

        Livewire::test(Inventory::class)
            ->call('openTakeInventoryModal')
            ->tap(function ($page) {
                $this->assertSame('2026-12-17', $page->instance()->salesDate);
                $this->assertSame(5.0, (float) $page->instance()->onTheHouseSummary);
            });
    }
}
