<?php

namespace Tests\Feature;

use App\Livewire\Pages\Analytics;
use App\Livewire\Pages\CoinRequests;
use App\Livewire\Pages\Inventory;
use App\Models\CoinRequest;
use App\Models\Product;
use App\Models\User;
use App\Services\CoinRequestService;
use App\Services\DebtLedger;
use App\Services\SnookerCountService;
use App\Support\DailyDifference;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Snooker has no stock: the game product has coins per day that come back every night. The
 * attendant requests coins, the bar gives them, and the end-of-day count checks the snooker money
 * against the coins given.
 */
class CoinRequestsTest extends TestCase
{
    use RefreshDatabase;

    private int $snooker;

    private int $beer;

    private User $attendant;

    private User $bartender;

    private User $manager;

    private CoinRequestService $coins;

    protected function setUp(): void
    {
        parent::setUp();

        // Wednesday 28 Oct 2026, 20:00: inside that night's session (closing hour 03:00).
        Carbon::setTestNow('2026-10-28 20:00:00');
        config(['pricing.day_ends_at' => '03:00', 'pricing.opens_at' => '15:00', 'coins.max_per_request' => 1000, 'coins.one_waiting_per_attendant' => false]); // bulk requests are exercised below; the one-coin and one-waiting rules have their own tests
        DB::connection()->getPdo()->sqliteCreateFunction('TO_CHAR', fn ($value) => substr((string) $value, 0, 7));

        $games = DB::table('categories')->insertGetId(['name' => 'games', 'pricing_model' => 'per_slot', 'created_at' => now(), 'updated_at' => now()]);
        $drinks = DB::table('categories')->insertGetId(['name' => 'drinks', 'created_at' => now(), 'updated_at' => now()]);

        $this->snooker = DB::table('products')->insertGetId([
            'name' => 'Snooker', 'category_id' => $games, 'selling_price' => 10, 'daily_coins' => 200,
            'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->beer = DB::table('products')->insertGetId([
            'name' => 'Club Beer', 'category_id' => $drinks, 'selling_price' => 10, 'units_per_box' => 12,
            'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->attendant = $this->userWith(['coin_requests' => ['view', 'create']], 'Esi');
        $this->bartender = $this->userWith(['coin_requests' => ['view', 'modify']], 'Akua');
        $this->manager = $this->userWith(['coin_requests' => ['view', 'create', 'modify', 'delete'], 'inventory' => ['view', 'create', 'modify']], 'Manager');

        $this->coins = app(CoinRequestService::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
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
            'name' => $name, 'username' => strtolower($name).uniqid(), 'phone' => '+23324'.random_int(1000000, 9999999),
            'role_id' => $roleId, 'password' => '482913', 'must_change_password' => false,
        ]);
    }

    private function game(): Product
    {
        return Product::find($this->snooker);
    }

    private function request(int $quantity, ?User $by = null): CoinRequest
    {
        return $this->coins->request($by ?? $this->attendant, $this->game(), $quantity, null, 'Kojo');
    }

    // ------------------------------------------------------------------ availability

    public function test_the_pool_is_the_daily_coins_minus_given_and_waiting_coins(): void
    {
        $this->assertSame(200, $this->coins->available($this->game()));

        $given = $this->request(40);
        $this->coins->give($given, $this->bartender);
        $this->request(10); // waiting: reserved

        $this->assertSame(150, $this->coins->available($this->game()));
    }

    public function test_more_than_is_available_is_refused(): void
    {
        $this->request(190);

        try {
            $this->request(11);
            $this->fail('Only 10 coins are left.');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('Only 10', $e->getMessage());
        }

        $this->request(10);

        $this->expectException(\DomainException::class);
        $this->request(1);
    }

    public function test_a_cancelled_or_voided_request_frees_its_coins(): void
    {
        $waiting = $this->request(30);
        $this->assertSame(170, $this->coins->available($this->game()));

        $this->coins->cancel($waiting, $this->attendant);
        $this->assertSame(200, $this->coins->available($this->game()));

        $given = $this->coins->give($this->request(25), $this->bartender);
        $this->assertSame(175, $this->coins->available($this->game()));

        $this->coins->void($given, $this->manager, 'Entered twice');
        $this->assertSame(200, $this->coins->available($this->game()));
    }

    public function test_the_pool_is_full_again_in_the_next_session(): void
    {
        $this->coins->give($this->request(200), $this->bartender);
        $this->assertSame(0, $this->coins->available($this->game()));

        Carbon::setTestNow('2026-10-29 02:59:00'); // still the same session
        $this->assertSame(0, $this->coins->available($this->game()));

        Carbon::setTestNow('2026-10-29 03:00:00'); // the closing hour: coins are back
        $this->assertSame(200, $this->coins->available($this->game()));

        Carbon::setTestNow('2026-10-29 15:00:00'); // requests open again at the opening hour
        $this->request(5);
    }

    // ------------------------------------------------------------------ the requests

    public function test_only_a_game_with_coins_can_be_requested(): void
    {
        foreach ([Product::find($this->beer)] as $product) {
            try {
                $this->coins->request($this->attendant, $product, 1);
                $this->fail('Coins can only be requested for a game.');
            } catch (\DomainException $e) {
                $this->assertStringContainsString('game product', $e->getMessage());
            }
        }

        DB::table('products')->where('id', $this->snooker)->update(['daily_coins' => null]);

        $this->expectException(\DomainException::class);
        $this->request(1);
    }

    public function test_giving_captures_the_price_and_the_session_date(): void
    {
        $request = $this->request(3);
        $this->assertSame('2026-10-28', $request->business_date->toDateString());
        $this->assertNull($request->unit_price);

        // The coin price changes before the bar gives the coins: the price at hand-over counts.
        DB::table('products')->where('id', $this->snooker)->update(['selling_price' => 12]);
        $given = $this->coins->give($request, $this->bartender);

        $this->assertSame('given', $given->status);
        $this->assertSame('12.00', $given->unit_price);
        $this->assertSame('36.00', $given->total);
        $this->assertSame($this->bartender->id, $given->given_by);
        $this->assertSame(['coins' => 3, 'amount' => 36.0], $this->coins->givenOn('2026-10-28'));
        $this->assertSame(['coins' => 0, 'amount' => 0.0], $this->coins->givenOn('2026-10-29'));
    }

    public function test_a_late_night_request_belongs_to_the_session_that_started_the_day_before(): void
    {
        Carbon::setTestNow('2026-10-29 01:30:00'); // Thursday 01:30 is still Wednesday's session

        $request = $this->request(2);

        $this->assertSame('2026-10-28', $request->business_date->toDateString());
    }

    public function test_a_coin_price_day_applies_when_the_coins_are_given(): void
    {
        app(\App\Services\PriceService::class)->scheduleCustom($this->manager, '2026-10-28', '2026-10-28', [$this->snooker => '15'], 'Derby');

        $given = $this->coins->give($this->request(2), $this->bartender);

        $this->assertSame('15.00', $given->unit_price);
        $this->assertSame('30.00', $given->total);
    }

    public function test_a_request_can_only_be_given_once_and_only_by_status(): void
    {
        $given = $this->coins->give($this->request(1), $this->bartender);

        $this->expectException(\DomainException::class);
        $this->coins->give($given, $this->bartender);
    }

    public function test_who_may_cancel_and_void(): void
    {
        $mine = $this->request(1);
        $other = $this->userWith(['coin_requests' => ['view', 'create']], 'Kojo');

        try {
            $this->coins->cancel($mine, $other);
            $this->fail('Another attendant must not cancel it.');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('Only the attendant who asked', $e->getMessage());
        }

        $this->coins->cancel($mine, $this->manager); // a manager can
        $this->assertSame('cancelled', $mine->fresh()->status);

        $given = $this->coins->give($this->request(1), $this->bartender);

        foreach ([[$this->attendant, 'Mistake'], [$this->manager, '  ']] as [$by, $reason]) {
            try {
                $this->coins->void($given, $by, $reason);
                $this->fail('Void must be refused.');
            } catch (\DomainException) {
                $this->assertTrue(true);
            }
        }

        $voided = $this->coins->void($given, $this->manager, 'Wrong customer');
        $this->assertSame('voided', $voided->status);
        $this->assertSame(['coins' => 0, 'amount' => 0.0], $this->coins->givenOn('2026-10-28'));
        $this->assertDatabaseHas('activity_logs', ['action_type' => 'coin_request_void']);
    }

    public function test_the_bartender_cannot_void_a_coin_request(): void
    {
        $given = $this->coins->give($this->request(2), $this->bartender);

        // Defence in depth: the service refuses even if the screen guard were bypassed.
        try {
            $this->coins->void($given, $this->bartender, 'Wrong table');
            $this->fail('The bartender must not void coins.');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('Only a manager', $e->getMessage());
        }

        $this->assertSame('given', $given->fresh()->status);

        // The Void control is hidden, and the actions themselves are refused.
        $this->actingAs($this->bartender);
        Livewire::test(CoinRequests::class)
            ->assertDontSee('Void')
            ->call('openVoid', $given->id)
            ->assertForbidden();

        Livewire::test(CoinRequests::class)->call('voidGiven')->assertForbidden();
    }

    public function test_an_attendant_can_request_only_one_coin_at_a_time(): void
    {
        config(['coins.max_per_request' => 1]);

        try {
            $this->request(2);
            $this->fail('Two coins in one request must be refused.');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('only request 1 coin at a time', $e->getMessage());
        }

        $this->assertSame(0, CoinRequest::count());
        $this->assertSame(200, $this->coins->available($this->game()));

        // A customer who needs two coins is two requests, each visible to the bar.
        $this->coins->give($this->request(1), $this->bartender);
        $this->request(1);
        $this->assertSame(2, CoinRequest::count());
        $this->assertSame(198, $this->coins->available($this->game()));
    }

    public function test_an_attendant_cannot_request_while_one_of_their_coins_is_waiting(): void
    {
        config(['coins.max_per_request' => 1, 'coins.one_waiting_per_attendant' => true]);

        $first = $this->request(1);

        try {
            $this->request(1);
            $this->fail('A second request while the first is waiting must be refused.');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('already have a coin waiting for the bar', $e->getMessage());
        }

        $this->assertSame(1, CoinRequest::count());

        // Once the bar has given it, the attendant can ask again.
        $this->coins->give($first, $this->bartender);
        $this->request(1);
        $this->assertSame(2, CoinRequest::count());

        // Cancelling the waiting one also frees the attendant.
        $waiting = CoinRequest::where('status', 'requested')->firstOrFail();
        $this->coins->cancel($waiting, $this->attendant);
        $this->request(1);
        $this->assertSame(3, CoinRequest::count());
    }

    public function test_one_attendants_waiting_coin_does_not_block_another_attendant(): void
    {
        config(['coins.max_per_request' => 1, 'coins.one_waiting_per_attendant' => true]);
        $other = $this->userWith(['coin_requests' => ['view', 'create']], 'Kojo');

        $this->request(1);
        $this->request(1, $other);

        $this->assertSame(2, CoinRequest::where('status', 'requested')->count());
    }

    public function test_a_waiting_request_from_an_earlier_session_does_not_block_today(): void
    {
        config(['coins.max_per_request' => 1, 'coins.one_waiting_per_attendant' => true]);

        $this->request(1); // Wednesday's session, never given

        Carbon::setTestNow('2026-10-29 16:00:00'); // Thursday's session
        $this->request(1);

        $this->assertSame(2, CoinRequest::count());
    }

    public function test_the_screen_disables_the_request_button_while_a_coin_is_waiting(): void
    {
        config(['coins.max_per_request' => 1, 'coins.one_waiting_per_attendant' => true]);
        $this->actingAs($this->attendant);

        $page = Livewire::test(CoinRequests::class)
            ->assertDontSee('Your coin is waiting for the bar')
            ->set('customerName', 'Kojo')->call('requestCoins')
            ->assertHasNoErrors()
            ->assertSee('Your coin is waiting for the bar')
            ->assertSeeHtml('disabled');

        // Even if the button is bypassed, the server refuses.
        $page->set('customerName', 'Kojo')->call('requestCoins')->assertHasErrors('quantity')->assertSee('already have a coin waiting');
        $this->assertSame(1, CoinRequest::count());

        // The bar gives it: the attendant can request again.
        $this->coins->give(CoinRequest::firstOrFail(), $this->bartender);
        Livewire::test(CoinRequests::class)->assertDontSee('Your coin is waiting for the bar')->set('customerName', 'Kojo')->call('requestCoins')->assertHasNoErrors();
        $this->assertSame(2, CoinRequest::count());
    }

    public function test_the_screen_offers_one_coin_and_refuses_a_larger_request(): void
    {
        config(['coins.max_per_request' => 1, 'coins.one_waiting_per_attendant' => false]);
        $this->actingAs($this->attendant);

        $page = Livewire::test(CoinRequests::class)
            ->assertSee('One coin per request')
            ->assertDontSee('aria-label="One more"', false)
            ->call('incrementQuantity')
            ->assertSet('quantity', 1);

        // A tampered request that sets a larger number is still refused by the server.
        $page->set('quantity', 5)->set('customerName', 'Kojo')->call('requestCoins')->assertHasErrors('quantity')->assertSee('only request 1 coin at a time');

        $page->set('quantity', 1)->set('customerName', 'Kojo')->call('requestCoins')->assertHasNoErrors();
        $this->assertSame(1, CoinRequest::count());
        $this->assertSame(1, (int) CoinRequest::first()->quantity);
    }

    // ------------------------------------------------------------------ the screen

    public function test_the_screen_follows_the_rights_of_each_role(): void
    {
        $this->actingAs($this->attendant);
        Livewire::test(CoinRequests::class)
            ->assertSee('Available today: 200 of 200')
            ->set('quantity', 2)
            ->set('customerName', 'Kojo')->call('requestCoins')
            ->assertHasNoErrors()
            ->assertSee('Available today: 198 of 200')
            ->assertSee('Waiting for the bar (1)')
            ->assertDontSee('Given ✓');

        $request = CoinRequest::firstOrFail();

        Livewire::test(CoinRequests::class)->call('give', $request->id)->assertForbidden();

        $this->actingAs($this->bartender);
        Livewire::test(CoinRequests::class)
            ->assertSee('Given ✓')
            ->assertDontSee('REQUEST')
            ->set('customerName', 'Kojo')->call('requestCoins')->assertForbidden();

        Livewire::test(CoinRequests::class)->call('give', $request->id)->assertSee('Marked as given.');
        $this->assertSame('given', $request->fresh()->status);

        $this->actingAs($this->manager);
        Livewire::test(CoinRequests::class)->assertSee('Given this session: 2 coins')->assertSee('20.00')->assertSee('Void');
    }

    public function test_the_screen_refuses_more_than_available_and_shows_why(): void
    {
        $this->actingAs($this->attendant);

        Livewire::test(CoinRequests::class)
            ->set('quantity', 201)
            ->set('customerName', 'Kojo')->call('requestCoins')
            ->assertHasErrors('quantity')
            ->assertSee('Only 200');

        $this->assertSame(0, CoinRequest::count());
    }

    public function test_the_route_needs_the_coin_requests_right(): void
    {
        $this->actingAs($this->userWith([], 'Nobody'))->get(route('coin-requests'))->assertForbidden();
        $this->actingAs($this->attendant)->get(route('coin-requests'))->assertOk()->assertSee('Coin Requests');
    }

    // ------------------------------------------------------------------ end of day

    private function giveCoins(int $quantity): void
    {
        $this->coins->give($this->request($quantity), $this->bartender);
    }

    public function test_the_stock_count_shows_the_snooker_revenue_from_the_coins_instead_of_an_input(): void
    {
        $this->giveCoins(12); // 12 x 10 = 120
        $this->request(1);    // still waiting for the bar

        Carbon::setTestNow('2026-10-29 16:00:00');
        $this->actingAs($this->manager);

        Livewire::test(Inventory::class)
            ->call('openTakeInventoryModal')
            ->set('salesDate', '2026-10-28')
            ->assertSeeHtml('data-testid="snooker-revenue"')
            ->assertSee('GH₵ 120.00')
            ->assertSeeHtml('<strong>12</strong> coins given')
            ->assertSeeHtml('data-testid="snooker-waiting"')
            ->assertDontSeeHtml('wire:model.live.debounce.500ms="snooker"')
            ->set('salesDate', '2026-10-27') // a day with no coins
            ->assertSee('GH₵ 0.00')
            ->assertDontSeeHtml('data-testid="snooker-waiting"');
    }

    /** $cash is what was counted at the bar: 600 for the 60 beers, plus any snooker money. */
    private function takeDay(?string $typedSnooker = null, string $cash = '600'): void
    {
        DB::table('stocks')->insert([
            'product_id' => $this->beer, 'total_units' => 100, 'cost_price' => 6, 'cost_margin' => 4, 'total_cost' => 600,
            'created_at' => now()->subDays(3), 'updated_at' => now()->subDays(3),
        ]);

        Carbon::setTestNow('2026-10-29 16:00:00');
        $this->actingAs($this->manager);

        $page = Livewire::test(Inventory::class)
            ->call('openTakeInventoryModal')
            ->set('salesDate', '2026-10-28')
            ->set('cashAmount', $cash)
            ->set('momoAmount', '0')
            ->set('hubtelAmount', '0')
            ->set('foodTotal', '0')
            ->set("productStocks.{$this->beer}.closing_units", '40');

        if ($typedSnooker !== null) {
            $page->set('snooker', $typedSnooker); // even a crafted value must be ignored
        }

        $page->call('submitInventory')->assertHasNoErrors();
    }

    public function test_the_day_saves_the_coin_revenue_as_the_snooker_value_with_its_coins(): void
    {
        $this->giveCoins(12); // 120
        $this->takeDay(null, '720'); // 600 of drinks and 120 of snooker counted in the cash

        $summary = DB::table('daily_sales_summaries')->first();
        $this->assertSame(120.0, (float) $summary->snooker, 'filled in automatically');
        $this->assertSame(12, (int) $summary->snooker_coins);
        $this->assertSame(120.0, (float) $summary->snooker_expected);
        $this->assertEqualsWithDelta(720.0, DailyDifference::expectedAmount($summary), 0.001, 'drink sales plus snooker sales');
        $this->assertEqualsWithDelta(0.0, DailyDifference::difference($summary), 0.001);
    }

    public function test_a_typed_or_crafted_snooker_value_is_ignored(): void
    {
        $this->giveCoins(12);
        $this->takeDay('5');

        $this->assertSame(120.0, (float) DB::table('daily_sales_summaries')->value('snooker'));
    }

    public function test_a_day_without_coins_saves_snooker_as_zero(): void
    {
        $this->takeDay();

        $summary = DB::table('daily_sales_summaries')->first();
        $this->assertSame(0.0, (float) $summary->snooker);
        $this->assertSame(0, (int) $summary->snooker_coins);
    }

    public function test_snooker_sales_are_part_of_the_expected_amount_everywhere(): void
    {
        $this->giveCoins(12);
        $this->takeDay(); // only the 600 of drinks was counted: the 120 of snooker money is missing

        $summary = DB::table('daily_sales_summaries')->first();
        $this->assertEqualsWithDelta(720.0, DailyDifference::expectedAmount($summary), 0.001);
        $this->assertEqualsWithDelta(-120.0, DailyDifference::difference($summary), 0.001);
        $this->assertSame(120.0, (new DebtLedger)->monthlyDebt(Carbon::create(2026, 10, 1)));

        $analytics = Livewire::test(Analytics::class)->set('timeframe', 'custom')->set('startDate', '2026-10-01')->set('endDate', '2026-10-31');
        $this->assertEqualsWithDelta(-120.0, (float) $analytics->get('accumulatedLosses'), 0.01);
        $this->assertEqualsWithDelta(-(float) $analytics->get('accumulatedLosses'), (new DebtLedger)->monthlyDebt(Carbon::create(2026, 10, 1)), 0.01);
    }

    public function test_editing_an_old_day_with_no_coin_data_keeps_the_snooker_amount_it_had(): void
    {
        $this->takeDay();
        // A day recorded by hand before coin requests existed: a typed amount and no snapshot.
        DB::table('daily_sales_summaries')->update(['snooker' => 250, 'snooker_coins' => null, 'snooker_expected' => null]);
        $summaryId = DB::table('daily_sales_summaries')->value('id');

        Livewire::test(Inventory::class)
            ->call('openEditModal', $summaryId)
            ->assertSee('Recorded earlier, before coin requests')
            ->assertSee('GH₵ 250.00')
            ->set("productStocks.{$this->beer}.closing_units", '40')
            ->call('updateInventory')
            ->assertHasNoErrors();

        $summary = DB::table('daily_sales_summaries')->first();
        $this->assertSame(250.0, (float) $summary->snooker);
        $this->assertNull($summary->snooker_expected);
    }

    public function test_days_recorded_by_hand_count_their_snooker_amount_in_the_expected_amount(): void
    {
        DB::table('daily_sales_summaries')->insert([
            'sales_date' => '2026-09-10', 'drinks_total' => 500, 'food_total' => 0, 'on_the_house' => 0,
            'total_cash' => 480, 'total_momo' => 0, 'total_hubtel' => 0, 'snooker' => 250, 'product_id' => $this->beer,
            'created_at' => now(), 'updated_at' => now(),
        ]); // snooker typed, no snapshot (a day from before the check existed)

        $row = DB::table('daily_sales_summaries')->first();
        $this->assertNull($row->snooker_expected);
        $this->assertEqualsWithDelta(-270.0, DailyDifference::difference($row), 0.001, '500 drinks + 250 snooker expected, 480 collected');
        $this->assertSame(270.0, (new DebtLedger)->monthlyDebt(Carbon::create(2026, 9, 1)));
    }

    public function test_editing_a_day_takes_a_fresh_snapshot_of_the_coins_given(): void
    {
        $this->giveCoins(12);
        $this->takeDay('120');
        $summaryId = DB::table('daily_sales_summaries')->value('id');

        // The bar voids 2 coins after the day was recorded; editing re-reads the coins given.
        $request = CoinRequest::firstOrFail();
        $this->coins->void($request, $this->manager, 'Wrong count');
        Carbon::setTestNow('2026-10-28 21:00:00'); // the same session the day belongs to
        $this->giveCoins(10);
        Carbon::setTestNow('2026-10-29 16:00:00');

        Livewire::test(Inventory::class)
            ->call('openEditModal', $summaryId)
            ->set("productStocks.{$this->beer}.closing_units", '40')
            ->call('updateInventory')
            ->assertHasNoErrors();

        $summary = DB::table('daily_sales_summaries')->first();
        $this->assertSame(10, (int) $summary->snooker_coins);
        $this->assertSame(100.0, (float) $summary->snooker_expected);
    }

    // ------------------------------------------------------------------ permissions migration

    public function test_the_migration_creates_the_module_role_and_rights_and_is_idempotent(): void
    {
        $migration = require base_path('database/migrations/2026_11_07_100100_add_coin_requests_module_roles_and_permissions.php');
        $migration->up();
        $migration->up();

        $moduleId = DB::table('modules')->where('name', 'coin_requests')->value('id');
        $this->assertNotNull($moduleId);
        $this->assertSame(1, DB::table('modules')->where('name', 'coin_requests')->count());

        $rights = fn (string $role) => (array) DB::table('permissions')
            ->where('module_id', $moduleId)
            ->where('role_id', DB::table('roles')->where('name', $role)->value('id'))
            ->first(['can_view', 'can_create', 'can_modify', 'can_delete']);

        $this->assertEquals(['can_view' => 1, 'can_create' => 1, 'can_modify' => 0, 'can_delete' => 0], $rights('Snooker Attendant'));
        $this->assertSame(1, DB::table('roles')->where('name', 'Snooker Attendant')->count());
    }

    // ------------------------------------------------------------------ the player's name

    public function test_a_request_needs_the_name_of_the_player_and_stores_it_trimmed(): void
    {
        foreach ([null, '', '   '] as $blank) {
            try {
                $this->coins->request($this->attendant, $this->game(), 1, null, $blank);
                $this->fail('A coin request without a name must be refused.');
            } catch (\DomainException $e) {
                $this->assertSame('Enter the name of the player the coin is for.', $e->getMessage());
            }
        }

        $this->assertSame(0, CoinRequest::count());

        $request = $this->coins->request($this->attendant, $this->game(), 1, null, '  Kwabena Boateng ');

        $this->assertSame('Kwabena Boateng', $request->customer_name);
        $this->assertDatabaseHas('activity_logs', ['action_type' => 'coin_request_create', 'description' => 'Requested 1 Snooker coin for Kwabena Boateng']);
    }

    public function test_the_screen_asks_for_the_name_shows_it_to_the_bar_and_clears_it_after_a_request(): void
    {
        $this->actingAs($this->attendant);

        $page = Livewire::test(CoinRequests::class)
            ->assertSeeHtml('placeholder="Who is the coin for?"')
            ->call('requestCoins')
            ->assertHasErrors('customerName');

        $this->assertSame(0, CoinRequest::count());

        $page->set('customerName', 'Kwabena Boateng')
            ->call('requestCoins')
            ->assertHasNoErrors()
            ->assertSet('customerName', '')
            ->assertSee('Kwabena Boateng');

        $request = CoinRequest::first();
        $this->assertSame('Kwabena Boateng', $request->customer_name);

        $this->actingAs($this->bartender);
        Livewire::test(CoinRequests::class)->assertSee('for Kwabena Boateng')->call('give', $request->id)->assertSee('Kwabena Boateng');
    }

    public function test_the_sidebar_calls_the_screen_snooker(): void
    {
        $this->actingAs($this->attendant);

        Livewire::test(\App\Livewire\Components\Sidebar::class)
            ->assertSee('Snooker')
            ->assertDontSee('Coin Requests');
    }

    /** An admin who can use the stock count: the only user who sees the snooker count's money. */
    private function adminWithInventory(): User
    {
        $admin = $this->userWith(['inventory' => ['view', 'create', 'modify'], 'coin_requests' => ['view']], 'Boss');
        DB::table('roles')->where('id', $admin->role_id)->update(['name' => 'Admin']);

        return $admin->fresh();
    }

    /** Text of the element with this data-testid, with entities decoded and spaces collapsed. */
    private function shown($component, string $testId): string
    {
        $this->assertSame(1, preg_match('/data-testid="'.preg_quote($testId, '/').'"[^>]*>(.*?)<\/(?:p|div|span)>/s', $component->html(), $match), "{$testId} is on the page");

        return trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($match[1]))));
    }

    public function test_the_admin_sees_the_snooker_count_beside_the_coin_requests_on_the_stock_count(): void
    {
        $this->giveCoins(12); // coin requests: GH₵ 120
        app(SnookerCountService::class)->record($this->bartender, '2026-10-28', '8'); // 8 coins counted in the board
        Carbon::setTestNow('2026-10-29 16:00:00');
        $this->actingAs($this->adminWithInventory());

        $page = Livewire::test(Inventory::class)->call('openTakeInventoryModal')->set('salesDate', '2026-10-28');

        $page->assertSee('GH₵ 120.00'); // the first value, from the coin requests

        // The second value: 8 coins counted in the board at GH₵ 10 a coin.
        $text = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($page->html()))));
        $this->assertStringContainsString('Expected from the snooker count GH₵ 80.00 8 coins counted in the board at GH₵ 10.00 each, by Akua.', $text);
    }

    public function test_a_day_not_counted_yet_says_so_to_the_admin_only(): void
    {
        $this->giveCoins(12);
        Carbon::setTestNow('2026-10-29 16:00:00');

        $this->actingAs($this->adminWithInventory());
        $page = Livewire::test(Inventory::class)->call('openTakeInventoryModal')->set('salesDate', '2026-10-28');
        $this->assertStringContainsString('Not counted yet. The snooker count is done after inventory is taken', html_entity_decode($page->html()));

        $this->actingAs($this->manager);
        $page = Livewire::test(Inventory::class)->call('openTakeInventoryModal')->set('salesDate', '2026-10-28');
        $page->assertDontSeeHtml('data-testid="snooker-board-expected"');
        $this->assertStringNotContainsString('Not counted yet. The snooker count', html_entity_decode($page->html()));
    }

    public function test_the_saved_days_show_the_snooker_count_to_the_admin_only(): void
    {
        $this->giveCoins(12);
        $this->takeDay();
        app(SnookerCountService::class)->record($this->bartender, '2026-10-28', '8');
        $id = DB::table('daily_sales_summaries')->value('id');

        $this->actingAs($this->adminWithInventory());
        $page = Livewire::test(Inventory::class);
        // Inputted (the coin requests), expected (the board count) and the difference, in red.
        $this->assertSame('GH₵ 120.00', $this->shown($page, 'snooker-list-inputted'));
        $this->assertSame('Expected GH₵ 80.00', $this->shown($page, 'snooker-list-board'));
        $this->assertSame('Difference GH₵ 40.00', $this->shown($page, 'snooker-list-difference'));
        $this->assertStringContainsString('text-red-600" data-testid="snooker-list-difference"', $page->html());
        $page->call('openDetailsModal', $id);
        $this->assertSame('Inputted GH₵ 120.00', $this->shown($page, 'snooker-details-inputted'));
        $this->assertSame('Expected GH₵ 80.00 (8 coins)', $this->shown($page, 'snooker-details-board'));
        $this->assertSame('Difference GH₵ 40.00', $this->shown($page, 'snooker-details-difference'));
        $this->assertStringContainsString('text-red-600" data-testid="snooker-details-difference"', $page->html());

        // The manager has the stock count but is not an admin: nothing of the count's money is on the page.
        $this->actingAs($this->manager);
        $page = Livewire::test(Inventory::class)->call('openDetailsModal', $id);
        $page->assertDontSeeHtml('data-testid="snooker-list-board"')
            ->assertDontSeeHtml('data-testid="snooker-details-board"')
            ->assertDontSeeHtml('data-testid="snooker-list-difference"')
            ->assertDontSeeHtml('data-testid="snooker-details-difference"');
        $this->assertStringNotContainsString('80.00', $page->html());
    }

    public function test_a_saved_day_with_no_count_says_the_board_is_not_counted(): void
    {
        $this->giveCoins(12);
        $this->takeDay();
        $id = DB::table('daily_sales_summaries')->value('id');

        $this->actingAs($this->adminWithInventory());
        $page = Livewire::test(Inventory::class);

        $this->assertSame('Board not counted', $this->shown($page, 'snooker-list-board'));
        $page->call('openDetailsModal', $id);
        $this->assertSame('Board not counted yet', $this->shown($page, 'snooker-details-board'));
    }
}
