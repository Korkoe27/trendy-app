<?php

namespace Tests\Feature;

use App\Exports\Sheets\AnalyticsSummarySheet;
use App\Livewire\Pages\Analytics;
use App\Livewire\Pages\Inventory;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\User;
use App\Services\FoodSalesService;
use App\Services\OrderService;
use App\Services\SalesChannelStatistics;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Food is the in-person orders plus the online orders. Every food total says so and shows the two parts
 * beneath it: Analytics, the stock count form, the saved days and the Excel summary.
 */
class FoodTotalBreakdownTest extends TestCase
{
    use RefreshDatabase;

    private int $beer;

    private int $jollof;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-13 20:00:00');
        config(['pricing.day_ends_at' => '03:00']);
        DB::connection()->getPdo()->sqliteCreateFunction('TO_CHAR', fn ($value) => substr((string) $value, 0, 7));

        $drinks = DB::table('categories')->insertGetId(['name' => 'drinks', 'created_at' => now(), 'updated_at' => now()]);
        $food = DB::table('categories')->insertGetId(['name' => 'Food', 'created_at' => now(), 'updated_at' => now()]);
        $this->beer = DB::table('products')->insertGetId(['name' => 'Club Beer', 'category_id' => $drinks, 'selling_price' => 30, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('stocks')->insert(['product_id' => $this->beer, 'total_units' => 100, 'cost_price' => 20, 'cost_margin' => 10, 'total_cost' => 2000, 'created_at' => now()->subDays(3), 'updated_at' => now()->subDays(3)]);
        $this->jollof = DB::table('products')->insertGetId(['name' => 'Jollof Rice', 'category_id' => $food, 'selling_price' => 75, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);

        $roleId = DB::table('roles')->insertGetId(['name' => 'Bar', 'created_at' => now(), 'updated_at' => now()]);
        foreach (['inventory' => ['view', 'create', 'modify'], 'food_orders' => ['view', 'create'], 'drink_orders' => ['view', 'create']] as $module => $actions) {
            DB::table('permissions')->insert([
                'role_id' => $roleId,
                'module_id' => DB::table('modules')->where('name', $module)->value('id')
                    ?? DB::table('modules')->insertGetId(['name' => $module, 'created_at' => now(), 'updated_at' => now()]),
                'can_view' => in_array('view', $actions), 'can_create' => in_array('create', $actions),
                'can_modify' => in_array('modify', $actions), 'can_delete' => false,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $this->staff = User::forceCreate(['name' => 'Akua', 'username' => 'akua', 'phone' => '+233241111111', 'role_id' => $roleId, 'password' => '482913', 'must_change_password' => false]);
        $this->actingAs($this->staff);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /** The visible text of the element with this data-testid, with entities decoded and spaces collapsed. */
    private function shown($component, string $testId): string
    {
        $this->assertSame(1, preg_match('/data-testid="'.preg_quote($testId, '/').'"[^>]*>(.*?)<\/(?:p|div|span)>/s', $component->html(), $match), "{$testId} is on the page");

        return trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($match[1]))));
    }

    /** Food ordered at the bar. */
    private function inPersonFood(int $plates): void
    {
        app(OrderService::class)->place($this->staff, 'Kwame', '0249999999', [$this->jollof => $plates]);
    }

    /** Food ordered online and paid for. */
    private function onlineFood(int $plates): void
    {
        $orders = app(OrderService::class);
        $order = $orders->placeOnline('Efua', '0241234567', 'pickup', null, [$this->jollof => $plates], null, 'token-'.uniqid(), null);
        $payment = OrderPayment::create([
            'order_id' => $order->id, 'client_reference' => 'T-'.$order->code, 'phone' => $order->customer_phone,
            'channel' => 'paystack', 'amount' => $order->total, 'status' => OrderPayment::STATUS_PENDING,
        ]);
        $this->assertTrue($orders->confirmOnlinePayment($order->fresh(), $payment));
    }

    /** A day that was counted: its food is saved with it. */
    private function countDay(): void
    {
        app(FoodSalesService::class)->record('2026-12-13');

        DB::table('daily_sales_summaries')->insert([
            'sales_date' => '2026-12-13', 'product_id' => $this->beer, 'drinks_total' => 0,
            'food_total' => app(FoodSalesService::class)->forDate('2026-12-13')['revenue'], 'snooker' => 0,
            'total_money' => 0, 'total_cash' => 0, 'total_momo' => 0, 'total_hubtel' => 0, 'items_sold' => 0, 'total_profit' => 0,
            'on_the_house' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_the_food_of_a_day_splits_into_in_person_and_online(): void
    {
        $this->inPersonFood(2); // 150
        $this->onlineFood(1);   // 75

        $day = app(FoodSalesService::class)->forDate('2026-12-13');

        $this->assertSame(225.0, $day['revenue']);
        $this->assertSame(150.0, $day['in_person_revenue']);
        $this->assertSame(75.0, $day['online_revenue']);
        $this->assertSame(1, $day['in_person_orders']);
        $this->assertSame(1, $day['online_orders']);
    }

    public function test_a_counted_days_food_total_is_split_without_counting_online_food_twice(): void
    {
        $this->inPersonFood(2);
        $this->onlineFood(1);
        $this->countDay(); // saved food 225, which already holds the online 75

        $food = app(SalesChannelStatistics::class)->food('2026-12-13', '2026-12-13');

        $this->assertSame(['in_person' => 150.0, 'online' => 75.0, 'total' => 225.0], $food);
    }

    public function test_online_food_on_a_day_not_counted_yet_still_shows_in_the_total(): void
    {
        $this->inPersonFood(2);
        $this->countDay();   // 13 Dec counted: 150
        Carbon::setTestNow('2026-12-15 20:00:00');
        $this->onlineFood(2); // Tue 15 Dec: not counted yet, 150 of online food

        $food = app(SalesChannelStatistics::class)->food('2026-12-13', '2026-12-15');

        $this->assertSame(150.0, $food['in_person']);
        $this->assertSame(150.0, $food['online']);
        $this->assertSame(300.0, $food['total']);
    }

    public function test_analytics_food_sales_are_in_person_plus_online_with_the_breakdown_beneath(): void
    {
        $this->inPersonFood(2);
        $this->onlineFood(1);
        $this->countDay();

        $analytics = Livewire::test(Analytics::class)->set('timeframe', 'custom')->set('startDate', '2026-12-13')->set('endDate', '2026-12-13');

        $this->assertEqualsWithDelta(225.0, (float) $analytics->get('totalFoodSales'), 0.01);
        $this->assertEqualsWithDelta(150.0, (float) $analytics->get('foodSalesInPerson'), 0.01);
        $this->assertEqualsWithDelta(75.0, (float) $analytics->get('foodSalesOnline'), 0.01);
        $this->assertEqualsWithDelta(225.0, (float) $analytics->get('foodRevenue'), 0.01, 'food profit and loss uses the same total');

        $analytics->assertSee('GH₵ 225.00');
        $this->assertSame('In-person GH₵ 150.00 · Online GH₵ 75.00', $this->shown($analytics, 'food-sales-breakdown'));
        $this->assertSame('In-person GH₵ 150.00 · Online GH₵ 75.00', $this->shown($analytics, 'food-revenue-breakdown'));
    }

    public function test_analytics_counts_online_food_on_a_day_that_was_not_counted(): void
    {
        $this->onlineFood(2); // nothing counted at all, only an online food order

        $analytics = Livewire::test(Analytics::class)->set('timeframe', 'custom')->set('startDate', '2026-12-13')->set('endDate', '2026-12-13');

        $this->assertEqualsWithDelta(150.0, (float) $analytics->get('totalFoodSales'), 0.01);
        $this->assertEqualsWithDelta(150.0, (float) $analytics->get('foodSalesOnline'), 0.01);
        $this->assertEqualsWithDelta(0.0, (float) $analytics->get('foodSalesInPerson'), 0.01);
    }

    public function test_the_dishes_sold_are_split_into_in_person_and_online(): void
    {
        $this->inPersonFood(3);
        $this->onlineFood(2);

        $analytics = Livewire::test(Analytics::class)->set('timeframe', 'custom')->set('startDate', '2026-12-13')->set('endDate', '2026-12-13')->call('loadCharts');

        $this->assertSame(5, $analytics->get('foodProductsSoldTotal'));
        $this->assertSame(3, $analytics->get('foodProductsSoldInPerson'));
        $this->assertSame(2, $analytics->get('foodProductsSoldOnline'));
        $this->assertSame('In-person 3 · Online 2', $this->shown($analytics, 'food-sold-breakdown'));
    }

    public function test_the_daily_food_series_holds_both_parts(): void
    {
        $this->inPersonFood(2);
        $this->onlineFood(1);
        $this->countDay();

        $analytics = Livewire::test(Analytics::class)->set('timeframe', 'custom')->set('startDate', '2026-12-13')->set('endDate', '2026-12-13')->call('loadCharts');

        $day = $analytics->get('dailyFoodSalesData')[0];
        $this->assertEqualsWithDelta(225.0, $day['amount'], 0.01);
        $this->assertEqualsWithDelta(150.0, $day['in_person'], 0.01);
        $this->assertEqualsWithDelta(75.0, $day['online'], 0.01);
    }

    public function test_the_stock_count_food_box_shows_the_in_person_and_online_parts(): void
    {
        $this->inPersonFood(2);
        $this->onlineFood(1);

        $page = Livewire::test(Inventory::class)->call('openTakeInventoryModal')->set('salesDate', '2026-12-13');

        $summary = $page->instance()->foodSummary;
        $this->assertSame(225.0, $summary['amount']);
        $this->assertSame(150.0, $summary['in_person']);
        $this->assertSame(75.0, $summary['online']);

        $this->assertSame('In-person GH₵ 150.00 (1 order) · Online GH₵ 75.00 (1 order)', $this->shown($page, 'food-form-breakdown'));
    }

    public function test_the_saved_days_list_and_details_show_the_breakdown_beneath_the_food_total(): void
    {
        $this->inPersonFood(2);
        $this->onlineFood(1);
        $this->countDay();
        $id = DB::table('daily_sales_summaries')->value('id');

        $page = Livewire::test(Inventory::class);
        $this->assertSame('In-person 150.00 · Online 75.00', $this->shown($page, 'food-list-breakdown'));

        $page->call('openDetailsModal', $id);
        $this->assertSame('In-person GH₵ 150.00 · Online GH₵ 75.00', $this->shown($page, 'food-details-breakdown'));
    }

    public function test_a_day_recorded_by_hand_before_food_orders_has_no_online_part(): void
    {
        DB::table('daily_sales_summaries')->insert([
            'sales_date' => '2026-12-12', 'product_id' => $this->beer, 'drinks_total' => 100, 'food_total' => 400, 'snooker' => 0,
            'total_money' => 0, 'total_cash' => 0, 'total_momo' => 0, 'total_hubtel' => 0, 'items_sold' => 0, 'total_profit' => 0,
            'on_the_house' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $id = DB::table('daily_sales_summaries')->value('id');

        $page = Livewire::test(Inventory::class)->call('openDetailsModal', $id);

        $this->assertSame('In-person GH₵ 400.00 · Online GH₵ 0.00', $this->shown($page, 'food-details-breakdown'));
    }

    public function test_the_excel_summary_shows_the_online_part_of_the_food(): void
    {
        $this->inPersonFood(2);
        $this->onlineFood(1);
        $this->countDay();

        $sheet = new AnalyticsSummarySheet('2026-12-13', '2026-12-13');
        $row = $sheet->map($sheet->collection()->first());
        $headings = $sheet->headings();

        $this->assertSame('225.00', $row[array_search('Food Sales (GH₵)', $headings, true)]);
        $this->assertSame('75.00', $row[array_search('Online Food (GH₵)', $headings, true)]);
    }
}
