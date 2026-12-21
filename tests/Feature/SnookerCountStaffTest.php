<?php

namespace Tests\Feature;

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
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/**
 * The snooker counter records only the coins left on the table. The count screen shows no expected
 * coins, sales or difference, and only people who may save a count can open it.
 */
class SnookerCountStaffTest extends TestCase
{
    use RefreshDatabase;

    private const DAY = '2026-10-28';

    private int $snooker;

    private User $counter;

    private User $bartender;

    private User $attendant;

    private User $viewOnly;

    private CoinRequestService $coins;

    protected function setUp(): void
    {
        parent::setUp();

        // Wednesday 28 Oct 2026, 20:00: inside that night's session.
        Carbon::setTestNow('2026-10-28 20:00:00');
        config(['pricing.day_ends_at' => '03:00', 'pricing.opens_at' => '15:00', 'coins.max_per_request' => 1000, 'coins.one_waiting_per_attendant' => false]);

        DB::connection()->getPdo()->sqliteCreateFunction('TO_CHAR', fn ($value) => substr((string) $value, 0, 7));

        $games = DB::table('categories')->insertGetId(['name' => 'games', 'pricing_model' => 'per_slot', 'created_at' => now(), 'updated_at' => now()]);
        $this->snooker = DB::table('products')->insertGetId([
            'name' => 'Snooker', 'category_id' => $games, 'selling_price' => 10, 'daily_coins' => 200,
            'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->coins = app(CoinRequestService::class);
        $this->attendant = $this->userWith(['coin_requests' => ['view', 'create']], 'Esi');
        $this->bartender = $this->userWith(['coin_requests' => ['view', 'modify']], 'Akua');
        $this->counter = $this->userWith(['snooker_count' => ['view', 'modify']], 'Kwame');
        $this->viewOnly = $this->userWith(['snooker_count' => ['view']], 'Yaw');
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

    private function giveCoins(int $coins): void
    {
        $game = Product::findOrFail($this->snooker);

        for ($i = 0; $i < $coins; $i++) {
            $request = $this->coins->request($this->attendant, $game, 1, null, 'Kofi');
            $this->coins->give($request, $this->bartender);
        }
    }

    public function test_the_snooker_counter_role_is_seeded_with_only_the_snooker_count(): void
    {
        $this->assertNotNull(DB::table('roles')->where('name', 'Snooker Counter')->first());
        $this->assertFalse($this->counter->fresh()->hasPermission('view', 'coin_requests'));
        $this->assertFalse($this->counter->fresh()->hasPermission('view', 'analytics'));
        $this->assertTrue($this->counter->fresh()->onlyCanView('snooker_count'));
    }

    public function test_the_counter_saves_the_coins_left_on_the_table_for_the_business_day(): void
    {
        $this->giveCoins(10);
        $this->actingAs($this->counter);

        Livewire::test(SnookerCounts::class)
            ->assertSet('date', self::DAY)
            ->set('counted', '7')
            ->call('record')
            ->assertHasNoErrors();

        $count = SnookerCount::whereDate('business_date', self::DAY)->first();
        $this->assertSame(7, $count->counted_coins);
        $this->assertSame('Kwame', $count->counted_by_name);
    }

    public function test_the_count_screen_shows_no_expected_coins_sales_or_difference(): void
    {
        $this->giveCoins(10);
        $this->actingAs($this->counter);

        Livewire::test(SnookerCounts::class)
            ->call('openModal')
            ->assertSee('Coins left in the board')
            ->assertDontSee('Expected')
            ->assertDontSee('GH₵')
            ->assertDontSee('Short')
            ->assertDontSee('Over')
            ->assertDontSee('Tallies')
            ->set('counted', '3')
            ->call('record')
            ->assertSee('Kwame') // the saved count is in the history table
            ->assertDontSee('Expected')
            ->assertDontSee('GH₵')
            ->assertDontSee('Short')
            ->assertDontSee('Over')
            ->assertDontSee('Tallies');
    }

    public function test_the_page_is_open_to_the_counter_and_the_bartender(): void
    {
        $this->actingAs($this->counter)->get(route('snooker-count'))->assertOk();
        $this->actingAs($this->bartender)->get(route('snooker-count'))->assertOk();
    }

    public function test_someone_without_counting_rights_cannot_open_the_screen(): void
    {
        $this->giveCoins(10);

        $this->actingAs($this->attendant)->get(route('snooker-count'))->assertForbidden();

        // The component itself is refused, not only the route.
        $this->actingAs($this->attendant);
        $this->expectException(HttpException::class);
        (new SnookerCounts)->mount(app(CoinRequestService::class), app(SnookerCountService::class));
    }

    public function test_a_view_only_snooker_user_cannot_save_a_count(): void
    {
        $this->giveCoins(10);
        $this->actingAs($this->viewOnly);

        $this->get(route('snooker-count'))->assertForbidden();
        $this->assertSame(0, SnookerCount::count());
    }

    public function test_the_counter_is_sent_to_the_count_instead_of_the_dashboard(): void
    {
        $this->actingAs($this->counter)->get('/dashboard')->assertRedirect(route('snooker-count'));
    }

    public function test_a_bartender_still_counts_and_is_not_sent_away_from_the_dashboard(): void
    {
        $this->giveCoins(10);

        $count = app(SnookerCountService::class)->record($this->bartender, self::DAY, '10');

        $this->assertSame(0, $count->difference_coins);
        $this->assertFalse($this->bartender->fresh()->onlyCanView('snooker_count'));
    }

    /** An admin who may count: the only kind of user who sees what the coins stand for in money. */
    private function admin(): User
    {
        $admin = $this->userWith(['snooker_count' => ['view', 'modify']], 'Ama');
        DB::table('roles')->where('id', $admin->role_id)->update(['name' => 'Admin']);

        return $admin->fresh();
    }

    public function test_the_count_form_is_in_a_modal_that_closes_after_saving(): void
    {
        $this->actingAs($this->counter);

        Livewire::test(SnookerCounts::class)
            ->assertSet('showModal', false)
            ->assertDontSee('Coins left in the board')
            ->assertSeeHtml('data-testid="open-snooker-count"')
            ->call('openModal')
            ->assertSet('showModal', true)
            ->assertSet('date', self::DAY)
            ->assertSee('Coins left in the board')
            ->set('counted', '9')
            ->call('record')
            ->assertSet('showModal', false)
            ->assertDontSee('Coins left in the board');

        $this->assertSame(9, SnookerCount::whereDate('business_date', self::DAY)->value('counted_coins'));
    }

    public function test_the_page_lists_past_counts_with_the_day_the_coins_and_who_counted(): void
    {
        app(SnookerCountService::class)->record($this->counter, '2026-10-27', '4');
        app(SnookerCountService::class)->record($this->bartender, '2026-10-28', '7');
        $this->actingAs($this->counter);

        Livewire::test(SnookerCounts::class)
            ->assertSeeInOrder(['Wed 28 Oct 2026', '7', 'Akua', 'Tue 27 Oct 2026', '4', 'Kwame']);
    }

    public function test_an_admin_can_edit_a_saved_count_from_its_row(): void
    {
        app(SnookerCountService::class)->record($this->counter, '2026-10-27', '4');
        $this->actingAs($this->admin());

        Livewire::test(SnookerCounts::class)
            ->assertSeeHtml('data-testid="correct-count"')
            ->call('openModal', '2026-10-27')
            ->assertSet('date', '2026-10-27')
            ->assertSee('Update the count')
            ->set('counted', '6')
            ->call('record')
            ->assertHasNoErrors();

        $this->assertSame(6, SnookerCount::whereDate('business_date', '2026-10-27')->value('counted_coins'));
        $this->assertSame(1, SnookerCount::count());
    }

    public function test_only_an_admin_can_edit_the_values_of_a_saved_count(): void
    {
        app(SnookerCountService::class)->record($this->counter, '2026-10-27', '4');

        foreach ([$this->counter, $this->bartender] as $user) {
            $this->actingAs($user);

            // No edit button, and the edit action itself is refused.
            Livewire::test(SnookerCounts::class)
                ->assertDontSeeHtml('data-testid="correct-count"')
                ->call('openModal', '2026-10-27')
                ->assertForbidden();

            // Choosing a counted day in the form does not get round it either.
            Livewire::test(SnookerCounts::class)
                ->call('openModal')
                ->set('date', '2026-10-27')
                ->set('counted', '99')
                ->call('record')
                ->assertHasErrors('counted');
        }

        $this->assertSame(4, SnookerCount::whereDate('business_date', '2026-10-27')->value('counted_coins'));
    }

    public function test_a_counter_can_still_count_a_day_that_has_no_count(): void
    {
        $this->actingAs($this->counter);

        Livewire::test(SnookerCounts::class)
            ->call('openModal')
            ->set('date', '2026-10-26')
            ->set('counted', '5')
            ->call('record')
            ->assertHasNoErrors();

        $this->assertSame(5, SnookerCount::whereDate('business_date', '2026-10-26')->value('counted_coins'));
    }

    public function test_the_admin_sees_the_expected_amount_the_coins_stand_for(): void
    {
        $this->giveCoins(10); // coins were given at GH₵ 10 each
        app(SnookerCountService::class)->record($this->counter, self::DAY, '7');
        $this->actingAs($this->admin());

        Livewire::test(SnookerCounts::class)
            ->assertSeeHtml('data-testid="expected-amount-heading"')
            ->assertSeeHtml('data-testid="expected-amount"')
            ->assertSee('70.00'); // 7 coins counted x GH₵ 10
    }

    public function test_nobody_but_the_admin_can_see_the_expected_amount(): void
    {
        $this->giveCoins(10);
        app(SnookerCountService::class)->record($this->counter, self::DAY, '7');

        foreach ([$this->counter, $this->bartender] as $user) {
            $this->actingAs($user);

            $page = Livewire::test(SnookerCounts::class);

            $page->assertDontSeeHtml('data-testid="expected-amount-heading"')
                ->assertDontSeeHtml('data-testid="expected-amount"')
                ->assertDontSee('Expected')
                ->assertDontSee('70.00');

            // Not anywhere in what is sent to the browser, snapshot included.
            $this->assertStringNotContainsString('70.00', $page->html());
        }
    }

    public function test_the_expected_amount_is_the_coins_counted_times_the_price_of_a_coin(): void
    {
        $counts = app(SnookerCountService::class);

        $this->giveCoins(10); // GH₵ 100 for 10 coins: GH₵ 10 a coin
        $given = $counts->record($this->counter, self::DAY, '7');
        $this->assertSame(10.0, $counts->unitPriceFor($given));
        $this->assertSame(70.0, $counts->countedAmount($given));

        // A day with no coins given uses the game's price today.
        $none = $counts->record($this->counter, '2026-10-20', '5');
        $this->assertSame(50.0, $counts->countedAmount($none));
    }
}
