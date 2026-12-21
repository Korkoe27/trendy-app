<?php

namespace Tests\Feature;

use App\Livewire\Pages\Inventory;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\User;
use App\Services\FoodSalesService;
use App\Services\OnlineSalesService;
use App\Services\OrderService;
use App\Services\SalesChannelStatistics;
use App\Support\TradingDay;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Which record the money lands on. The pub works 15:00 to 03:00 and is closed on Mondays:
 *  - Sunday 15:00 to Monday 03:00 is ONE record, Sunday's (drinks, food and online together);
 *  - Monday 03:00 to Tuesday 03:00 rolls into Tuesday's record.
 * 20 Dec 2026 is a Sunday, 21 Dec a Monday, 22 Dec a Tuesday.
 */
class TradingDayTest extends TestCase
{
    use RefreshDatabase;

    private int $jollof;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();

        config(['pricing.day_ends_at' => '03:00', 'pricing.closed_days' => [1]]);
        Carbon::setTestNow('2026-12-20 12:00:00');

        $food = DB::table('categories')->insertGetId(['name' => 'Food', 'created_at' => now(), 'updated_at' => now()]);
        $this->jollof = DB::table('products')->insertGetId(['name' => 'Jollof Rice', 'category_id' => $food, 'selling_price' => 50, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $roleId = DB::table('roles')->insertGetId(['name' => 'Bar', 'created_at' => now(), 'updated_at' => now()]);
        $this->staff = User::forceCreate(['name' => 'Akua', 'username' => 'akua', 'phone' => '+233241111111', 'role_id' => $roleId, 'password' => '482913', 'must_change_password' => false]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /** An online order of $plates plates of jollof (GH₵ 50 each), paid at this moment. */
    private function paidOnlineAt(string $moment, int $plates): Order
    {
        Carbon::setTestNow($moment);

        $orders = app(OrderService::class);
        $order = $orders->placeOnline('Efua', '0241234567', 'pickup', null, [$this->jollof => $plates], null, 'token-'.uniqid(), null);
        $payment = OrderPayment::create([
            'order_id' => $order->id, 'client_reference' => 'T-'.$order->code, 'phone' => $order->customer_phone,
            'channel' => 'paystack', 'amount' => $order->total, 'status' => OrderPayment::STATUS_PENDING,
        ]);
        $this->assertTrue($orders->confirmOnlinePayment($order->fresh(), $payment));

        return $order->fresh();
    }

    public function test_a_moment_between_sunday_3pm_and_monday_3am_is_sundays_record(): void
    {
        foreach (['2026-12-20 15:00', '2026-12-20 23:59', '2026-12-21 00:00', '2026-12-21 02:59'] as $moment) {
            $this->assertSame('2026-12-20', TradingDay::forInstant(Carbon::parse($moment))->toDateString(), $moment);
        }
    }

    public function test_money_on_the_closed_monday_rolls_into_tuesday(): void
    {
        foreach (['2026-12-21 03:00', '2026-12-21 12:00', '2026-12-21 20:00', '2026-12-22 02:59', '2026-12-22 03:00', '2026-12-22 21:00'] as $moment) {
            $this->assertSame('2026-12-22', TradingDay::forInstant(Carbon::parse($moment))->toDateString(), $moment);
        }

        $this->assertSame('2026-12-22', TradingDay::forInstant(Carbon::parse('2026-12-23 02:00'))->toDateString(), 'Wednesday 02:00 is still Tuesday');
    }

    public function test_the_windows_of_each_record(): void
    {
        $show = fn (array $w) => [$w[0]->format('D H:i'), $w[1]->format('D H:i')];

        $this->assertSame(['Sun 03:00', 'Mon 03:00'], $show(TradingDay::window('2026-12-20', '2026-12-20')));
        $this->assertSame(['Mon 03:00', 'Wed 03:00'], $show(TradingDay::window('2026-12-22', '2026-12-22')), 'Tuesday also takes the Monday');
        $this->assertSame(['Mon 03:00', 'Wed 03:00'], $show(TradingDay::window('2026-12-21', '2026-12-22')));
        $this->assertSame(['Sun 03:00', 'Wed 03:00'], $show(TradingDay::window('2026-12-20', '2026-12-22')), 'Sunday to Tuesday has no gap and no overlap');

        [$from, $to] = TradingDay::window('2026-12-21', '2026-12-21');
        $this->assertTrue($from->equalTo($to), 'a range of only the closed Monday is empty: its money is in Tuesday');
    }

    public function test_the_closed_days_can_be_changed(): void
    {
        config(['pricing.closed_days' => []]);

        $this->assertSame('2026-12-21', TradingDay::forInstant(Carbon::parse('2026-12-21 12:00'))->toDateString());
        $this->assertSame(['Mon 03:00', 'Tue 03:00'], array_map(fn ($d) => $d->format('D H:i'), TradingDay::window('2026-12-21', '2026-12-21')));
    }

    public function test_online_funds_and_food_from_sunday_3pm_to_monday_3am_are_one_sunday_record(): void
    {
        $this->paidOnlineAt('2026-12-20 16:00:00', 2);  // GH₵ 100, Sunday evening
        $this->paidOnlineAt('2026-12-21 01:30:00', 1);  // GH₵ 50, after midnight: still Sunday's session

        $online = app(OnlineSalesService::class)->forDate('2026-12-20');
        $food = app(FoodSalesService::class)->forDate('2026-12-20');

        $this->assertSame(2, $online['orders']);
        $this->assertSame(150.0, $online['revenue']);
        $this->assertSame(150.0, $food['revenue'], 'the food of both orders tallies with the online funds');
        $this->assertSame(150.0, $food['online_revenue']);
        $this->assertSame(0, DB::table('food_orders')->whereDate('business_date', '2026-12-21')->count(), 'nothing is booked to the closed Monday');
    }

    public function test_online_funds_and_food_on_the_closed_monday_are_tuesdays_record(): void
    {
        $this->paidOnlineAt('2026-12-21 12:00:00', 1);  // Monday daytime: GH₵ 50
        $this->paidOnlineAt('2026-12-21 21:00:00', 1);  // Monday evening, pub closed: GH₵ 50
        $this->paidOnlineAt('2026-12-22 22:00:00', 2);  // Tuesday: GH₵ 100

        $sunday = app(OnlineSalesService::class)->forDate('2026-12-20');
        $monday = app(OnlineSalesService::class)->forDate('2026-12-21');
        $tuesday = app(OnlineSalesService::class)->forDate('2026-12-22');

        $this->assertSame(0.0, $sunday['revenue']);
        $this->assertSame(0.0, $monday['revenue'], 'the closed Monday has no record of its own');
        $this->assertSame(200.0, $tuesday['revenue']);
        $this->assertSame(200.0, app(FoodSalesService::class)->forDate('2026-12-22')['revenue'], 'online food follows the online funds');
        $this->assertSame(0.0, app(FoodSalesService::class)->forDate('2026-12-21')['revenue']);
    }

    public function test_analytics_counts_online_payments_on_the_same_days_as_the_stock_count(): void
    {
        $this->paidOnlineAt('2026-12-21 01:00:00', 1);  // Sunday session
        $this->paidOnlineAt('2026-12-21 18:00:00', 2);  // closed Monday: Tuesday
        $stats = app(SalesChannelStatistics::class);

        $this->assertSame(50.0, $stats->split('2026-12-20', '2026-12-20')['online'], 'the 01:00 payment is Sunday, not Monday');
        $this->assertSame(100.0, $stats->split('2026-12-22', '2026-12-22')['online'], 'the Monday payment is counted with Tuesday');
        $this->assertSame(0.0, $stats->split('2026-12-21', '2026-12-21')['online'], 'the closed Monday has nothing of its own');

        $byDay = collect($stats->report('2026-12-20', '2026-12-22')['online']['daily_online'])->pluck('revenue', 'date')->all();
        $this->assertSame(['2026-12-20' => 50.0, '2026-12-22' => 100.0], $byDay);
    }

    public function test_the_stock_count_form_defaults_to_the_last_open_day_while_the_pub_is_closed(): void
    {
        Carbon::setTestNow('2026-12-21 10:00:00'); // Monday
        $this->actingAs($this->staff);

        $date = (new \ReflectionMethod(Inventory::class, 'defaultRecordDate'));
        $this->assertSame('2026-12-20', $date->invoke(app(Inventory::class)));
    }
}
