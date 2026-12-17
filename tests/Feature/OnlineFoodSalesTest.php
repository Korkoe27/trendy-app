<?php

namespace Tests\Feature;

use App\Livewire\Pages\Inventory;
use App\Models\DailySalesSummary;
use App\Models\FoodOrder;
use App\Models\FoodSales;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\User;
use App\Services\FoodSalesService;
use App\Services\OrderService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/** Online food is part of the food sales for the day it was paid, the same as food ordered at the bar. */
class OnlineFoodSalesTest extends TestCase
{
    use RefreshDatabase;

    private int $beer;

    private int $jollof;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-13 20:00:00');
        config(['pricing.day_ends_at' => '03:00']);

        $drinks = DB::table('categories')->insertGetId(['name' => 'drinks', 'created_at' => now(), 'updated_at' => now()]);
        $food = DB::table('categories')->insertGetId(['name' => 'Food', 'created_at' => now(), 'updated_at' => now()]);
        $this->beer = DB::table('products')->insertGetId(['name' => 'Club Beer', 'category_id' => $drinks, 'selling_price' => 30, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('stocks')->insert(['product_id' => $this->beer, 'total_units' => 100, 'cost_price' => 20, 'cost_margin' => 10, 'total_cost' => 2000, 'created_at' => now()->subDay(), 'updated_at' => now()->subDay()]);
        $this->jollof = DB::table('products')->insertGetId(['name' => 'Jollof Rice', 'category_id' => $food, 'selling_price' => 75, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function paidOnlineOrder(array $items): Order
    {
        $orders = app(OrderService::class);
        $order = $orders->placeOnline('Efua', '0241234567', 'pickup', null, $items, null, 'token-'.uniqid(), null);

        $payment = OrderPayment::create([
            'order_id' => $order->id, 'client_reference' => 'T-'.$order->code, 'phone' => $order->customer_phone,
            'channel' => 'paystack', 'amount' => $order->total, 'status' => OrderPayment::STATUS_PENDING,
        ]);
        $this->assertTrue($orders->confirmOnlinePayment($order->fresh(), $payment));

        return $order->fresh();
    }

    public function test_paid_online_food_is_in_the_food_sales_of_the_day(): void
    {
        $this->paidOnlineOrder([$this->jollof => 2, $this->beer => 1]);

        $day = app(FoodSalesService::class)->forDate('2026-12-13');

        $this->assertSame(1, $day['orders'], 'one food order for the online order');
        $this->assertSame(150.0, $day['revenue']);
        $this->assertSame(150.0, $day['breakdown'][0]['amount']);
    }

    public function test_online_food_paid_after_midnight_counts_on_the_business_day_it_was_placed(): void
    {
        Carbon::setTestNow('2026-12-13 23:30:00');
        $order = $this->paidOnlineOrder([$this->jollof => 1]);

        Carbon::setTestNow('2026-12-14 00:20:00');
        $this->assertSame(1, FoodOrder::where('order_id', $order->id)->count());

        $this->assertSame(75.0, app(FoodSalesService::class)->forDate('2026-12-13')['revenue']);
    }

    public function test_the_stock_count_food_figure_includes_paid_online_food(): void
    {
        $this->paidOnlineOrder([$this->jollof => 2, $this->beer => 1]);

        $roleId = DB::table('roles')->insertGetId(['name' => 'Bar', 'created_at' => now(), 'updated_at' => now()]);
        $user = User::forceCreate(['name' => 'Akua', 'username' => 'akua', 'phone' => '+233241111111', 'role_id' => $roleId, 'password' => '482913', 'must_change_password' => false]);
        $this->actingAs($user);

        Livewire::test(Inventory::class)
            ->set('salesDate', '2026-12-13')
            ->tap(function ($page) {
                $this->assertSame(150.0, $page->instance()->foodSummary['amount']);
            });
    }

    public function test_online_food_paid_after_the_day_was_counted_updates_the_saved_food_figures(): void
    {
        $this->paidOnlineOrder([$this->jollof => 1]);
        app(FoodSalesService::class)->record('2026-12-13');

        DB::table('daily_sales_summaries')->insert([
            'sales_date' => '2026-12-13', 'product_id' => $this->beer, 'drinks_total' => 0, 'food_total' => 75, 'snooker' => 0,
            'total_money' => 0, 'total_cash' => 0, 'total_momo' => 0, 'total_hubtel' => 0, 'items_sold' => 0, 'total_profit' => 0,
            'on_the_house' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        // Paid after the count was saved.
        $this->paidOnlineOrder([$this->jollof => 2]);

        $this->assertSame(225.0, (float) DailySalesSummary::whereDate('sales_date', '2026-12-13')->value('food_total'));
        $this->assertSame(225.0, (float) FoodSales::whereDate('sales_date', '2026-12-13')->value('revenue'));
    }

    public function test_online_food_on_a_day_that_was_never_counted_is_left_for_the_count(): void
    {
        $this->paidOnlineOrder([$this->jollof => 1]);

        $this->assertSame(0, FoodSales::count());
        $this->assertSame(0, DailySalesSummary::count());
    }
}
