<?php

namespace Tests\Feature;

use App\Livewire\Pages\Analytics;
use App\Livewire\Pages\SnookerCounts;
use App\Models\Product;
use App\Models\SnookerCount;
use App\Models\User;
use App\Services\CoinRequestService;
use App\Services\SnookerCountService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/** The end-of-day snooker count: the coins on the table against the coins the bar gave out that day. */
class SnookerCountTest extends TestCase
{
    use RefreshDatabase;

    private const DAY = '2026-10-28';

    private int $snooker;

    private int $beer;

    private User $attendant;

    private User $bartender;

    private CoinRequestService $coins;

    private SnookerCountService $counts;

    protected function setUp(): void
    {
        parent::setUp();

        // Wednesday 28 Oct 2026, 20:00: inside that night's session.
        Carbon::setTestNow('2026-10-28 20:00:00');
        config(['pricing.day_ends_at' => '03:00', 'pricing.opens_at' => '15:00', 'coins.max_per_request' => 1000, 'coins.one_waiting_per_attendant' => false]);

        // Analytics' month picker uses PostgreSQL's TO_CHAR; give the SQLite test database an equivalent.
        DB::connection()->getPdo()->sqliteCreateFunction('TO_CHAR', fn ($value) => substr((string) $value, 0, 7));

        $games = DB::table('categories')->insertGetId(['name' => 'games', 'pricing_model' => 'per_slot', 'created_at' => now(), 'updated_at' => now()]);
        $this->snooker = DB::table('products')->insertGetId([
            'name' => 'Snooker', 'category_id' => $games, 'selling_price' => 10, 'daily_coins' => 200,
            'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->beer = DB::table('products')->insertGetId(['name' => 'Club Beer', 'category_id' => $games, 'selling_price' => 10, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);

        $this->attendant = $this->userWith(['coin_requests' => ['view', 'create']], 'Esi');
        $this->bartender = $this->userWith(['coin_requests' => ['view', 'modify']], 'Akua');
        $this->coins = app(CoinRequestService::class);
        $this->counts = app(SnookerCountService::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /** @param array<string, list<string>> $grants */
    private function userWith(array $grants, string $name): User
    {
        $roleId = DB::table('roles')->insertGetId(['name' => $name.uniqid(), 'created_at' => now(), 'updated_at' => now()]);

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

    /** Give the bar's coins for the day: each request is one coin at GH₵ 10. */
    private function giveCoins(int $coins): void
    {
        $game = Product::findOrFail($this->snooker);

        for ($i = 0; $i < $coins; $i++) {
            $request = $this->coins->request($this->attendant, $game, 1, null, 'Kofi');
            $this->coins->give($request, $this->bartender);
        }
    }

    public function test_coins_that_tally_show_no_difference(): void
    {
        $this->giveCoins(10);

        $count = $this->counts->record($this->bartender, self::DAY, '10');

        $this->assertSame(10, $count->expected_coins);
        $this->assertSame(100.0, (float) $count->expected_amount);
        $this->assertSame(10, $count->counted_coins);
        $this->assertSame(0, $count->difference_coins);
        $this->assertSame(0.0, (float) $count->difference_amount);
    }

    public function test_fewer_coins_on_the_table_is_short_in_coins_and_cedis(): void
    {
        $this->giveCoins(10);

        $count = $this->counts->record($this->bartender, self::DAY, 7);

        $this->assertSame(3, $count->difference_coins);
        $this->assertSame(30.0, (float) $count->difference_amount);
        $this->assertSame('short by 3 coins (GH₵ 30.00)', $this->counts->describe($count->difference_coins, (float) $count->difference_amount));
    }

    public function test_more_coins_than_given_is_over(): void
    {
        $this->giveCoins(10);

        $count = $this->counts->record($this->bartender, self::DAY, 12);

        $this->assertSame(-2, $count->difference_coins);
        $this->assertSame(-20.0, (float) $count->difference_amount);
        $this->assertSame('over by 2 coins (GH₵ 20.00)', $this->counts->describe($count->difference_coins, (float) $count->difference_amount));
    }

    public function test_coins_found_on_a_day_with_none_given_are_priced_at_the_game_price(): void
    {
        $count = $this->counts->record($this->bartender, self::DAY, '3');

        $this->assertSame(0, $count->expected_coins);
        $this->assertSame(-3, $count->difference_coins);
        $this->assertSame(-30.0, (float) $count->difference_amount);
    }

    public function test_recounting_a_day_replaces_the_count(): void
    {
        $this->giveCoins(10);

        $this->counts->record($this->bartender, self::DAY, 7);
        $this->counts->record($this->bartender, self::DAY, 10);

        $this->assertSame(1, SnookerCount::count());
        $this->assertSame(0, SnookerCount::first()->difference_coins);
    }

    public function test_only_someone_who_may_modify_coins_can_count(): void
    {
        $this->giveCoins(10);

        $this->expectException(\DomainException::class);

        $this->counts->record($this->attendant, self::DAY, '10');
    }

    public function test_the_count_must_be_a_whole_number_and_the_day_a_real_date(): void
    {
        foreach (['abc', '-1', '2.5', ''] as $bad) {
            try {
                $this->counts->record($this->bartender, self::DAY, $bad);
                $this->fail("'{$bad}' should be refused");
            } catch (\DomainException $e) {
                $this->assertStringContainsString('whole number', $e->getMessage());
            }
        }

        $this->expectException(\DomainException::class);
        $this->counts->record($this->bartender, 'not-a-day', '1');
    }

    public function test_the_page_saves_the_count_without_showing_the_expected_coins(): void
    {
        $this->giveCoins(10);
        $this->actingAs($this->bartender);

        Livewire::test(SnookerCounts::class)
            ->set('date', self::DAY)
            ->set('counted', '8')
            ->call('record')
            ->assertHasNoErrors()
            ->assertSee('Akua') // the count is in the history table, counted by the bartender
            ->assertDontSee('Short by 2 coins')
            ->assertDontSee('Expected');

        $this->assertSame(2, SnookerCount::first()->difference_coins);
    }

    public function test_snooker_revenue_is_part_of_the_gross_profit_on_analytics(): void
    {
        $this->giveCoins(10); // GH₵ 100 of snooker on the day

        DB::table('daily_sales_summaries')->insert([
            'sales_date' => self::DAY, 'product_id' => $this->beer, 'drinks_total' => 0, 'food_total' => 0, 'snooker' => 100, 'total_money' => 100,
            'total_cash' => 100, 'total_momo' => 0, 'total_hubtel' => 0, 'items_sold' => 0, 'total_profit' => 0,
            'on_the_house' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        Livewire::test(Analytics::class)
            ->set('timeframe', 'custom')->set('startDate', self::DAY)->set('endDate', self::DAY)
            ->tap(function ($analytics) {
                $this->assertSame(100.0, (float) $analytics->get('snookerProfit'));
                $this->assertSame(100.0, (float) $analytics->get('totalProfit'));
                $this->assertSame(0.0, (float) $analytics->get('drinksProfit'));
            });
    }

    public function test_the_page_refuses_someone_without_permission(): void
    {
        $this->giveCoins(10);
        $this->actingAs($this->attendant);

        $this->get(route('snooker-count'))->assertForbidden();
        $this->assertSame(0, SnookerCount::count());
    }
}
