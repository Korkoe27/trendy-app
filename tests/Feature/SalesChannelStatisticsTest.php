<?php

namespace Tests\Feature;

use App\Livewire\Pages\Analytics;
use App\Models\FoodOrder;
use App\Models\Order;
use App\Models\User;
use App\Services\SalesChannelStatistics;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/** Sales by channel on the Analytics page: in-person and online, food and drinks, adding up to the total. */
class SalesChannelStatisticsTest extends TestCase
{
    use RefreshDatabase;

    private int $productId;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-03-20 12:00:00');
        config(['pricing.day_ends_at' => '03:00']);
        DB::connection()->getPdo()->sqliteCreateFunction('TO_CHAR', fn ($value) => substr((string) $value, 0, 7));

        $roleId = DB::table('roles')->insertGetId(['name' => 'Analytics Tester', 'created_at' => now(), 'updated_at' => now()]);
        $categoryId = DB::table('categories')->insertGetId(['name' => 'Drinks', 'created_at' => now(), 'updated_at' => now()]);
        $this->productId = DB::table('products')->insertGetId(['name' => 'Club Beer', 'category_id' => $categoryId, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(User::forceCreate([
            'name' => 'Ama', 'username' => 'ama', 'phone' => '0241112222', 'role_id' => $roleId,
            'password' => '482913', 'must_change_password' => false,
        ]));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function summary(string $date, float $drinks, float $food): void
    {
        DB::table('daily_sales_summaries')->insert([
            'sales_date' => $date, 'drinks_total' => $drinks, 'food_total' => $food, 'product_id' => $this->productId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function onlineOrder(float $total, ?string $paidAt, string $status = Order::STATUS_CLOSED, string $fulfilment = 'pickup', string $phone = '+233241234567'): Order
    {
        return Order::create([
            'code' => 'ONL-2026-'.uniqid(), 'channel' => Order::CHANNEL_ONLINE, 'fulfilment' => $fulfilment,
            'customer_name' => 'Efua', 'customer_phone' => $phone, 'status' => $status,
            'payment_status' => $paidAt ? Order::PAYMENT_PAID : Order::PAYMENT_UNPAID,
            'paid_at' => $paidAt, 'taken_by' => null, 'taken_by_name' => 'Online order', 'total' => $total,
        ]);
    }

    /** A paid online order with a food line (kitchen, saved as a food order) and a drinks line (bar). */
    private function onlineFoodAndDrinks(string $paidAt, float $food, float $drinks, string $phone = '+233241234567'): Order
    {
        $order = $this->onlineOrder($food + $drinks, $paidAt, phone: $phone);

        DB::table('order_items')->insert([
            ['order_id' => $order->id, 'product_name' => 'Jollof', 'unit_price' => $food, 'quantity' => 1, 'line_total' => $food, 'station' => 'kitchen', 'created_at' => now(), 'updated_at' => now()],
            ['order_id' => $order->id, 'product_name' => 'Club Beer', 'unit_price' => $drinks, 'quantity' => 1, 'line_total' => $drinks, 'station' => 'bar', 'created_at' => now(), 'updated_at' => now()],
        ]);

        FoodOrder::create([
            'order_id' => $order->id, 'business_date' => Carbon::parse($paidAt)->toDateString(),
            'customer_name' => 'Efua', 'taken_by_name' => 'Online order',
            'status' => FoodOrder::STATUS_PICKED_UP, 'total' => $food, 'items_count' => 1,
        ]);

        return $order;
    }

    private function counterOrder(string $createdAt, string $status = Order::STATUS_CLOSED): void
    {
        Order::create([
            'code' => 'CNT-'.uniqid(), 'channel' => Order::CHANNEL_COUNTER, 'fulfilment' => 'pickup',
            'customer_name' => 'Walk-in', 'customer_phone' => '+233244000000', 'status' => $status,
            'payment_status' => Order::PAYMENT_PAID, 'taken_by' => null, 'taken_by_name' => 'Ama', 'total' => 50,
            'created_at' => $createdAt, 'updated_at' => $createdAt,
        ]);
    }

    public function test_in_person_and_online_sales_add_up_to_the_total_revenue(): void
    {
        // Recorded day: drinks 500, and food 300 of which 100 was online food (saved with the day's food).
        $this->summary('2026-03-10', 500, 300);
        $this->onlineFoodAndDrinks('2026-03-10 14:00:00', food: 100, drinks: 100);

        // Not counted online: cancelled, and never paid.
        $this->onlineOrder(70, '2026-03-10 15:00:00', Order::STATUS_CANCELLED);
        $this->onlineOrder(40, null, Order::STATUS_AWAITING_PAYMENT);

        $this->counterOrder('2026-03-10 13:00:00');
        $this->counterOrder('2026-03-10 18:00:00');
        $this->counterOrder('2026-03-10 19:00:00');
        $this->counterOrder('2026-03-10 20:00:00', Order::STATUS_CANCELLED);

        $split = app(SalesChannelStatistics::class)->split('2026-03-10', '2026-03-10');

        $this->assertSame(500.0, $split['drinks_in_person']);
        $this->assertSame(200.0, $split['food_in_person']);
        $this->assertSame(700.0, $split['in_person']);
        $this->assertSame(100.0, $split['online_food']);
        $this->assertSame(100.0, $split['online_drinks']);
        $this->assertSame(200.0, $split['online']);
        $this->assertSame(900.0, $split['total']);
        $this->assertSame(1, $split['online_orders']);
        $this->assertSame(3, $split['in_person_orders']);
        $this->assertSame(3.0, $split['in_person_per_online']);
        $this->assertSame(22.2, $split['online_share']);
        $this->assertSame(200.0, $split['average_online_order']);

        // The parts add up to the total.
        $this->assertSame($split['total'], round($split['drinks_in_person'] + $split['food_in_person'] + $split['online'], 2));
        $this->assertSame($split['online'], round($split['online_food'] + $split['online_drinks'], 2));
    }

    public function test_online_orders_count_on_the_day_they_were_paid(): void
    {
        // 10 March is counted (its food includes the 40 of online food); 11 March is not counted yet.
        $this->summary('2026-03-10', 100, 40);
        $this->onlineFoodAndDrinks('2026-03-10 23:30:00', food: 40, drinks: 10);
        $this->onlineFoodAndDrinks('2026-03-11 09:00:00', food: 60, drinks: 0);

        $report = app(SalesChannelStatistics::class)->report('2026-03-10', '2026-03-11');

        $this->assertSame(110.0, $report['split']['online']);
        $this->assertSame(2, $report['split']['online_orders']);
        $this->assertSame(100.0, $report['split']['in_person']);
        $this->assertSame([
            ['date' => '2026-03-10', 'in_person' => 100.0, 'online' => 50.0, 'online_orders' => 1],
            ['date' => '2026-03-11', 'in_person' => 0.0, 'online' => 60.0, 'online_orders' => 1],
        ], $report['daily']);
    }

    public function test_online_food_on_an_uncounted_day_does_not_come_off_the_recorded_food(): void
    {
        // Only 10 March is counted. The 60 of online food on 11 March was never in any recorded food figure.
        $this->summary('2026-03-10', 100, 40);
        $this->onlineFoodAndDrinks('2026-03-10 14:00:00', food: 40, drinks: 0);
        $this->onlineFoodAndDrinks('2026-03-11 09:00:00', food: 60, drinks: 0);

        $split = app(SalesChannelStatistics::class)->split('2026-03-10', '2026-03-11');

        $this->assertSame(0.0, $split['food_in_person']);
        $this->assertSame(100.0, $split['drinks_in_person']);
        $this->assertSame(100.0, $split['online_food']);
        $this->assertSame(100.0, $split['online']);
        $this->assertSame(200.0, $split['total']);
    }

    public function test_the_online_detail_covers_hours_fulfilment_repeat_customers_and_items(): void
    {
        $this->summary('2026-03-10', 0, 100);
        $this->onlineFoodAndDrinks('2026-03-10 19:10:00', food: 50, drinks: 0, phone: '+233200000001');
        $this->onlineFoodAndDrinks('2026-03-10 19:40:00', food: 50, drinks: 20, phone: '+233200000001');
        $this->onlineOrder(30, '2026-03-10 12:00:00', fulfilment: 'delivery', phone: '+233200000002');
        $this->onlineOrder(40, null, Order::STATUS_CANCELLED, phone: '+233200000003');

        $online = app(SalesChannelStatistics::class)->report('2026-03-10', '2026-03-10')['online'];

        $this->assertSame(3, $online['orders']);
        $this->assertSame(['orders' => 2, 'revenue' => 120.0], $online['pickup']);
        $this->assertSame(['orders' => 1, 'revenue' => 30.0], $online['delivery']);
        $this->assertSame(2, $online['customers']);
        $this->assertSame(1, $online['repeat_customers']);
        $this->assertSame(50.0, $online['repeat_rate']);
        $this->assertSame(2, $online['by_hour'][19]['orders']);
        $this->assertSame(1, $online['by_hour'][12]['orders']);
        $this->assertSame('Jollof', $online['top_products'][0]['name']);
        $this->assertSame(2, $online['top_products'][0]['quantity']);
        $this->assertSame('food', $online['top_products'][0]['station']);
    }

    public function test_the_analytics_page_shows_the_channel_split_and_the_online_orders(): void
    {
        $this->summary('2026-03-10', 500, 300);
        $this->onlineFoodAndDrinks('2026-03-10 14:00:00', food: 100, drinks: 100);
        $this->counterOrder('2026-03-10 13:00:00');

        Livewire::test(Analytics::class)
            ->set('timeframe', 'custom')
            ->set('startDate', '2026-03-10')
            ->set('endDate', '2026-03-10')
            ->assertSee('Sales by Channel')
            ->assertSee('GH₵ 900.00')
            ->assertSee('Online orders in detail')
            ->assertSet('channelSales.total', 900.0)
            ->assertSet('channelSales.in_person_orders', 1);
    }
}
