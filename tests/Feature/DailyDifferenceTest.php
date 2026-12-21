<?php

namespace Tests\Feature;

use App\Exports\Sheets\AnalyticsSummarySheet;
use App\Livewire\Pages\Analytics;
use App\Livewire\Pages\Dashboard;
use App\Models\User;
use App\Services\DebtLedger;
use App\Support\DailyDifference;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The collection rule: collected = cash + momo + hubtel + online, expected amount = drink sales +
 * snooker sales, on the house taken off what was owed. Every screen must give the same answer.
 */
class DailyDifferenceTest extends TestCase
{
    use RefreshDatabase;

    private int $productId;

    protected function setUp(): void
    {
        parent::setUp();

        // Analytics asks PostgreSQL for TO_CHAR; SQLite needs a stand-in.
        DB::connection()->getPdo()->sqliteCreateFunction('TO_CHAR', fn ($value) => substr((string) $value, 0, 7));

        $categoryId = DB::table('categories')->insertGetId(['name' => 'Drinks', 'created_at' => now(), 'updated_at' => now()]);
        $this->productId = DB::table('products')->insertGetId(['name' => 'Water', 'category_id' => $categoryId, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** @param array<string, float> $values */
    private function day(string $date, array $values): void
    {
        DB::table('daily_sales_summaries')->insert($values + [
            'sales_date' => $date, 'drinks_total' => 0, 'food_total' => 0, 'snooker' => 0, 'on_the_house' => 0,
            'total_cash' => 0, 'total_momo' => 0, 'total_hubtel' => 0, 'total_online' => 0,
            'product_id' => $this->productId, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_the_expected_amount_is_drink_sales_plus_snooker_sales_plus_food_sales(): void
    {
        $row = ['drinks_total' => 500, 'snooker' => 120, 'food_total' => 300, 'on_the_house' => 0];

        $this->assertSame(920.0, DailyDifference::expectedAmount($row));
    }

    public function test_food_sales_are_part_of_the_expected_amount_and_promo_discounts_come_off(): void
    {
        $noFood = ['drinks_total' => 500, 'snooker' => 0, 'food_total' => 0, 'on_the_house' => 0];
        $withFood = ['food_total' => 300] + $noFood;
        $withPromo = ['on_the_house' => 50] + $withFood;

        $this->assertSame(500.0, DailyDifference::expected($noFood));
        $this->assertSame(800.0, DailyDifference::expected($withFood));
        $this->assertSame(750.0, DailyDifference::expected($withPromo), 'on the house is taken off the expected amount');
    }

    public function test_online_sales_are_part_of_the_collected_money(): void
    {
        $row = ['total_cash' => 300, 'total_momo' => 100, 'total_hubtel' => 50, 'total_online' => 120];

        $this->assertSame(570.0, DailyDifference::collected($row));
    }

    public function test_online_money_closes_the_gap_it_would_otherwise_leave(): void
    {
        // 500 of drinks and 100 of snooker were sold; 100 of the drinks was paid online.
        $row = ['drinks_total' => 500, 'snooker' => 100, 'total_cash' => 400, 'total_momo' => 100, 'total_online' => 100];

        $this->assertSame(0.0, DailyDifference::difference($row));
        $this->assertSame(-100.0, DailyDifference::difference(['total_online' => 0] + $row), 'without the online money the day is 100 short');
    }

    public function test_promo_discounts_are_not_money_that_went_missing(): void
    {
        // 500 of drinks at list price, 50 given away through promo codes, so 450 came in.
        $row = ['drinks_total' => 500, 'on_the_house' => 50, 'total_cash' => 450];

        $this->assertSame(450.0, DailyDifference::expected($row));
        $this->assertSame(0.0, DailyDifference::difference($row));
    }

    public function test_a_short_day_is_negative_and_an_over_collected_day_is_positive(): void
    {
        $this->assertSame(-30.0, DailyDifference::difference(['drinks_total' => 230, 'total_cash' => 200]));
        $this->assertSame(50.0, DailyDifference::difference(['drinks_total' => 300, 'total_cash' => 350]));
    }

    public function test_analytics_the_ledger_and_the_difference_helper_agree(): void
    {
        // Short by 70: 500 drinks + 120 snooker + 250 food expected, 650 counted + 150 online collected, 0 on the house.
        $this->day('2026-03-03', ['drinks_total' => 500, 'snooker' => 120, 'food_total' => 250, 'total_cash' => 450, 'total_momo' => 200, 'total_online' => 150]);
        // Over by 40, with 20 on the house.
        $this->day('2026-03-04', ['drinks_total' => 300, 'snooker' => 0, 'on_the_house' => 20, 'total_cash' => 220, 'total_online' => 100]);

        $rows = DB::table('daily_sales_summaries')->orderBy('sales_date')->get();
        $this->assertSame(-70.0, DailyDifference::difference($rows[0]));
        $this->assertSame(40.0, DailyDifference::difference($rows[1]));

        $analytics = Livewire::test(Analytics::class)->set('timeframe', 'custom')->set('startDate', '2026-03-01')->set('endDate', '2026-03-31');
        $this->assertEqualsWithDelta(-30.0, (float) $analytics->get('accumulatedLosses'), 0.01);
        $this->assertEqualsWithDelta(30.0, (new DebtLedger)->monthlyDebt(Carbon::create(2026, 3, 1)), 0.01);

        $analytics->call('loadCharts'); // the daily chart is loaded separately from the totals
        $losses = collect($analytics->get('dailyLossesData'))->pluck('loss')->values();
        $this->assertCount(2, $losses);
        $this->assertEqualsWithDelta(-70.0, $losses[0], 0.01);
        $this->assertEqualsWithDelta(40.0, $losses[1], 0.01);
    }

    public function test_the_excel_summary_uses_the_same_rule_and_shows_the_online_money(): void
    {
        $this->day('2026-03-03', ['drinks_total' => 500, 'snooker' => 120, 'food_total' => 250, 'total_cash' => 450, 'total_momo' => 200, 'total_online' => 150]);

        $sheet = new AnalyticsSummarySheet('2026-03-01', '2026-03-31');
        $row = $sheet->map($sheet->collection()->first());

        $this->assertContains('Online (GH₵)', $sheet->headings());
        $this->assertSame('150.00', $row[array_search('Online (GH₵)', $sheet->headings(), true)]);
        $this->assertSame('-70.00', $row[array_search('Difference (GH₵)', $sheet->headings(), true)]);
    }

    public function test_the_dashboard_revenue_includes_the_online_money(): void
    {
        Carbon::setTestNow('2026-03-05 10:00:00');
        $roleId = DB::table('roles')->insertGetId(['name' => 'Viewer', 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(User::forceCreate(['name' => 'Ama', 'username' => 'ama', 'role_id' => $roleId, 'password' => 'secret', 'must_change_password' => false]));
        // The dashboard shows the latest day that has data; with no sales today it shows yesterday.
        DB::table('daily_sales_summaries')->insert([
            'sales_date' => '2026-03-04', 'drinks_total' => 500, 'food_total' => 0, 'snooker' => 0, 'on_the_house' => 0,
            'total_cash' => 300, 'total_momo' => 100, 'total_hubtel' => 50, 'total_online' => 120,
            'product_id' => $this->productId, 'created_at' => '2026-03-04 23:00:00', 'updated_at' => '2026-03-04 23:00:00',
        ]);

        $this->assertSame('570.00', Livewire::test(Dashboard::class)->get('todayRevenue'));

        Carbon::setTestNow();
    }
}
