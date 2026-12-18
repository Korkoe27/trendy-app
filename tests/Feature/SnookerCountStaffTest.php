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
            ->assertSee('Coins left in the board')
            ->assertDontSee('Expected')
            ->assertDontSee('GH₵')
            ->assertDontSee('Short')
            ->assertDontSee('Over')
            ->assertDontSee('Tallies')
            ->assertDontSee('Recent days')
            ->set('counted', '3')
            ->call('record')
            ->assertSee('3 coins left')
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
}
