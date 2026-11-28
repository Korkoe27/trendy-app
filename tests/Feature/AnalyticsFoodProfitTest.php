<?php

namespace Tests\Feature;

use App\Livewire\Pages\Analytics;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/** Food profit = food sold - foodstuff bought in the same period. */
class AnalyticsFoodProfitTest extends TestCase
{
    use RefreshDatabase;

    private User $staff;

    private int $productId;

    protected function setUp(): void
    {
        parent::setUp();

        // Analytics' month picker uses PostgreSQL's TO_CHAR; give the SQLite test database an equivalent.
        DB::connection()->getPdo()->sqliteCreateFunction('TO_CHAR', fn ($value) => substr((string) $value, 0, 7));

        $roleId = DB::table('roles')->insertGetId(['name' => 'Analytics Tester', 'created_at' => now(), 'updated_at' => now()]);
        $categoryId = DB::table('categories')->insertGetId(['name' => 'Drinks', 'created_at' => now(), 'updated_at' => now()]);
        $this->productId = DB::table('products')->insertGetId(['name' => 'Water', 'category_id' => $categoryId, 'created_at' => now(), 'updated_at' => now()]);

        $this->staff = User::forceCreate([
            'name' => 'Ama', 'username' => 'ama', 'phone' => '0241112222', 'role_id' => $roleId,
            'password' => '482913', 'must_change_password' => false,
        ]);
        $this->actingAs($this->staff);
    }

    private function analytics(string $start = '2026-03-01', string $end = '2026-03-31')
    {
        return Livewire::test(Analytics::class)
            ->set('timeframe', 'custom')
            ->set('startDate', $start)
            ->set('endDate', $end);
    }

    private function foodSold(string $date, float $amount): void
    {
        DB::table('daily_sales_summaries')->insert([
            'sales_date' => $date,
            'drinks_total' => 0,
            'food_total' => $amount,
            'product_id' => $this->productId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function bought(string $date, float $amount, string $category = 'foodstuff'): void
    {
        DB::table('expenses')->insert([
            'reference' => 'SHP-'.uniqid(),
            'amount' => $amount,
            'description' => 'Foodstuff shopping',
            'incurred_at' => $date.' 12:00:00',
            'payment_method' => 'cash',
            'paid_by' => 'Ama',
            'category' => $category,
            'status' => 'paid',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** A food order for a day, with its individual dishes (cancelled ones are skipped by the stats). */
    private function foodOrder(string $date, array $items, string $status = 'picked_up'): void
    {
        $total = array_sum(array_map(fn ($item) => $item['price'] * $item['qty'], $items));
        $count = array_sum(array_column($items, 'qty'));

        $orderId = DB::table('orders')->insertGetId([
            'customer_name' => 'Food Customer',
            'customer_phone' => '+23324000000',
            'status' => 'closed',
            'payment_status' => 'paid',
            'total' => $total,
            'taken_by_name' => 'Ama',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $foodOrderId = DB::table('food_orders')->insertGetId([
            'order_id' => $orderId,
            'business_date' => $date,
            'customer_name' => 'Food Customer',
            'taken_by_name' => 'Ama',
            'status' => $status,
            'total' => $total,
            'items_count' => $count,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ($items as $item) {
            DB::table('order_items')->insert([
                'order_id' => $orderId,
                'product_name' => $item['name'],
                'unit_price' => $item['price'],
                'quantity' => $item['qty'],
                'line_total' => $item['price'] * $item['qty'],
                'status' => 'ready',
                'station' => 'kitchen',
                'food_order_id' => $foodOrderId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function test_food_profit_is_food_sold_minus_foodstuff_bought(): void
    {
        $this->foodSold('2026-03-03', 500);
        $this->foodSold('2026-03-10', 300);
        $this->bought('2026-03-05', 250);
        $this->bought('2026-03-12', 150);
        $this->bought('2026-03-06', 900, 'inventory'); // a drinks restock, not foodstuff

        $analytics = $this->analytics();

        $this->assertEqualsWithDelta(800, (float) $analytics->get('foodRevenue'), 0.01);
        $this->assertEqualsWithDelta(400, (float) $analytics->get('foodCost'), 0.01);
        $this->assertEqualsWithDelta(400, (float) $analytics->get('foodProfit'), 0.01);
        $this->assertEqualsWithDelta(50, (float) $analytics->get('foodMargin'), 0.1);
        $this->assertSame(2, (int) $analytics->get('foodPurchasesCount'));
        $analytics->assertSee('Food Profit')->assertSee('Profit: GH₵ 400.00');
    }

    public function test_food_shows_a_loss_when_foodstuff_costs_more_than_the_food_sold(): void
    {
        $this->foodSold('2026-03-03', 200);
        $this->bought('2026-03-05', 500);

        $analytics = $this->analytics();

        $this->assertEqualsWithDelta(-300, (float) $analytics->get('foodProfit'), 0.01);
        $analytics->assertSee('Loss: GH₵ 300.00')->assertSee('Food Margin');
    }

    public function test_foodstuff_bought_outside_the_period_is_ignored(): void
    {
        $this->foodSold('2026-03-03', 500);
        $this->bought('2026-03-05', 100);
        $this->bought('2026-02-20', 999); // previous month

        $analytics = $this->analytics();

        $this->assertEqualsWithDelta(500, (float) $analytics->get('foodRevenue'), 0.01);
        $this->assertEqualsWithDelta(100, (float) $analytics->get('foodCost'), 0.01);
        $this->assertSame(1, (int) $analytics->get('foodPurchasesCount'));
    }

    public function test_food_sold_by_product_counts_every_dish_in_the_period(): void
    {
        $this->foodOrder('2026-03-03', [
            ['name' => 'Fried Rice', 'price' => 60, 'qty' => 30],
            ['name' => 'Noodles', 'price' => 40, 'qty' => 2],
        ]);
        $this->foodOrder('2026-03-05', [
            ['name' => 'Fried Rice', 'price' => 60, 'qty' => 20],
        ]);
        // Cancelled food orders never count.
        $this->foodOrder('2026-03-06', [
            ['name' => 'Fried Rice', 'price' => 60, 'qty' => 99],
        ], 'cancelled');

        $analytics = $this->analytics()->call('loadCharts');

        $rows = collect($analytics->get('foodProductSales'))->keyBy('name');

        $this->assertSame(50, $rows['Fried Rice']['quantity']);
        $this->assertSame(3000.0, $rows['Fried Rice']['revenue']);
        $this->assertSame(2, $rows['Noodles']['quantity']);
        $this->assertSame(80.0, $rows['Noodles']['revenue']);
        $this->assertSame(52, (int) $analytics->get('foodProductsSoldTotal'));

        $analytics->assertSee('Food Sold by Product')->assertSee('Fried Rice')->assertSee('Noodles');
    }
}
