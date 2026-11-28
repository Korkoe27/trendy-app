<?php

namespace Tests\Feature;

use App\Livewire\Pages\Analytics;
use App\Models\Foodstuff;
use App\Models\FoodstuffPurchase;
use App\Models\ShoppingList;
use App\Models\User;
use App\Services\FoodstuffFrequency;
use App\Services\KitchenService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Marking a shopping list as bought documents each line in the foodstuff purchase ledger, and the
 * frequency query turns that ledger into how often each item is bought and what it cost.
 */
class FoodstuffPurchaseFrequencyTest extends TestCase
{
    use RefreshDatabase;

    private User $chef;

    private User $accountant;

    private Foodstuff $tomatoes;

    private Foodstuff $oil;

    private Foodstuff $friedRice;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-03-20 15:00:00');
        DB::connection()->getPdo()->sqliteCreateFunction('TO_CHAR', fn ($value) => substr((string) $value, 0, 7));

        $this->chef = $this->userWith(['kitchen' => ['view', 'create', 'modify']], 'Kofi Chef');
        $this->accountant = $this->userWith(['kitchen' => ['view'], 'expenses' => ['view', 'create']], 'Esi Accountant');

        $this->tomatoes = $this->stuff('Tomatoes');
        $this->oil = $this->stuff('Oil', 'litre');
        $this->friedRice = $this->stuff('Fried Rice', null); // never bought
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function stuff(string $name, ?string $unit = 'kg'): Foodstuff
    {
        return Foodstuff::create(['name' => $name, 'unit' => $unit, 'is_active' => true]);
    }

    /** @param array<string, list<string>> $grants module => actions */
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
            'name' => $name, 'username' => strtolower(str_replace(' ', '', $name)).uniqid(), 'phone' => '+23324'.random_int(1000000, 9999999),
            'role_id' => $roleId, 'password' => '482913', 'must_change_password' => false,
        ]);
    }

    /**
     * Make a list on the given day and mark it bought that day.
     *
     * @param  list<array{0: Foodstuff, 1: ?float, 2: float}>  $lines  [item, quantity, cost]
     */
    private function buy(string $day, array $lines): ShoppingList
    {
        $kitchen = app(KitchenService::class);

        Carbon::setTestNow($day.' 10:00:00');

        $list = $kitchen->createList($this->chef, array_map(
            fn (array $line) => ['foodstuff_id' => $line[0]->id, 'quantity' => $line[1], 'cost' => $line[2]],
            $lines,
        ), 'Makola');

        $kitchen->markBought($this->accountant, $list, 'cash');

        return $list->fresh();
    }

    /** @return array<string, array<string, mixed>> rows keyed by item name, for March 2026 */
    private function march(): array
    {
        $result = app(FoodstuffFrequency::class)->between('2026-03-01', '2026-03-31');

        return collect($result['rows'])->keyBy('name')->all();
    }

    public function test_marking_a_list_bought_documents_each_line(): void
    {
        $list = $this->buy('2026-03-02', [
            [$this->tomatoes, 2.0, 15.0],   // priced per kg: 2 x 15 = 30
            [$this->oil, null, 60.0],       // priced as the item as a whole
        ]);

        $this->assertSame(2, FoodstuffPurchase::count());

        $tomatoes = FoodstuffPurchase::where('item_name', 'Tomatoes')->firstOrFail();
        $this->assertSame($this->tomatoes->id, $tomatoes->foodstuff_id);
        $this->assertSame($list->id, $tomatoes->shopping_list_id);
        $this->assertSame('2026-03-02', $tomatoes->bought_on->toDateString());
        $this->assertSame('2.00', (string) $tomatoes->quantity);
        $this->assertSame('30.00', (string) $tomatoes->line_total);
        $this->assertSame('cash', $tomatoes->payment_method);
        $this->assertSame('Makola', $tomatoes->supplier);

        $oil = FoodstuffPurchase::where('item_name', 'Oil')->firstOrFail();
        $this->assertNull($oil->quantity);
        $this->assertSame('60.00', (string) $oil->line_total);
    }

    public function test_a_list_that_is_only_pending_documents_nothing(): void
    {
        app(KitchenService::class)->createList($this->chef, [
            ['foodstuff_id' => $this->tomatoes->id, 'quantity' => 2, 'cost' => 15],
        ]);

        $this->assertSame(0, FoodstuffPurchase::count());
    }

    public function test_frequency_counts_each_purchase_and_what_was_spent(): void
    {
        $this->buy('2026-03-02', [[$this->tomatoes, 2.0, 15.0]]);   // 30
        $this->buy('2026-03-09', [[$this->tomatoes, 1.0, 20.0]]);   // 20
        $this->buy('2026-03-23', [[$this->tomatoes, 2.0, 15.0]]);   // 30
        $this->buy('2026-03-05', [[$this->oil, null, 60.0]]);       // 60

        $rows = $this->march();

        $tomatoes = $rows['Tomatoes'];
        $this->assertSame(3, $tomatoes['purchases']);
        $this->assertSame(80.0, $tomatoes['spent']);
        $this->assertSame(26.67, $tomatoes['avg_per_purchase']);
        // 31 days = 4.43 weeks, so 3 buys = 0.68 a week.
        $this->assertSame(0.68, $tomatoes['times_per_week']);
        // First buy 2 Mar, last 23 Mar: 21 days over 2 gaps.
        $this->assertSame(10.5, $tomatoes['avg_days_between']);
        $this->assertSame('2026-03-02', $tomatoes['first_bought']);
        $this->assertSame('2026-03-23', $tomatoes['last_bought']);

        $oil = $rows['Oil'];
        $this->assertSame(1, $oil['purchases']);
        $this->assertNull($oil['avg_days_between'], 'one purchase has no gap');
        $this->assertSame(60.0, $oil['avg_per_purchase']);
    }

    public function test_share_of_spend_and_totals_add_up(): void
    {
        $this->buy('2026-03-02', [[$this->tomatoes, 2.0, 15.0], [$this->oil, null, 60.0]]); // 30 and 60

        $result = app(FoodstuffFrequency::class)->between('2026-03-01', '2026-03-31');
        $rows = collect($result['rows'])->keyBy('name');

        $this->assertSame(90.0, $result['total_spent']);
        $this->assertSame(2, $result['total_purchases']);
        $this->assertSame(31, $result['days']);
        $this->assertSame(33.3, $rows['Tomatoes']['share']);
        $this->assertSame(66.7, $rows['Oil']['share']);
    }

    public function test_every_foodstuff_is_listed_even_when_it_was_not_bought_in_the_period(): void
    {
        $this->buy('2026-03-02', [[$this->tomatoes, 2.0, 15.0]]);

        $rows = $this->march();

        $this->assertArrayHasKey('Fried Rice', $rows);
        $this->assertSame(0, $rows['Fried Rice']['purchases']);
        $this->assertSame(0.0, $rows['Fried Rice']['spent']);
        $this->assertNull($rows['Fried Rice']['last_bought']);
        $this->assertNull($rows['Fried Rice']['avg_per_purchase']);
    }

    public function test_purchases_outside_the_period_are_left_out(): void
    {
        $this->buy('2026-02-27', [[$this->oil, null, 60.0]]);
        $this->buy('2026-04-02', [[$this->oil, null, 75.0]]);

        $rows = $this->march();

        $this->assertSame(0, $rows['Oil']['purchases']);
        $this->assertSame(0.0, $rows['Oil']['spent']);
    }

    public function test_a_removed_foodstuff_keeps_its_purchases_under_its_name(): void
    {
        $noodles = $this->stuff('Noodles', 'carton');
        $this->buy('2026-03-04', [[$noodles, 1.0, 40.0]]);

        $noodles->delete();

        $rows = $this->march();

        $this->assertArrayHasKey('Noodles', $rows);
        $this->assertNull($rows['Noodles']['foodstuff_id']);
        $this->assertSame(1, $rows['Noodles']['purchases']);
        $this->assertSame(40.0, $rows['Noodles']['spent']);
    }

    public function test_the_analytics_page_shows_how_often_each_foodstuff_is_bought(): void
    {
        $this->buy('2026-03-02', [[$this->tomatoes, 2.0, 15.0]]);
        $this->buy('2026-03-23', [[$this->tomatoes, 2.0, 15.0]]);

        $this->actingAs($this->accountant);

        Livewire::test(Analytics::class)
            ->set('timeframe', 'custom')
            ->set('startDate', '2026-03-01')
            ->set('endDate', '2026-03-31')
            ->assertSee('Foodstuff Purchase Frequency')
            ->assertSee('Tomatoes')
            ->assertSee('Fried Rice')
            ->assertSee('Not bought');
    }
}
