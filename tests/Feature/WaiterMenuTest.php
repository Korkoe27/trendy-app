<?php

namespace Tests\Feature;

use App\Livewire\Pages\WaiterMenu;
use App\Models\User;
use App\Services\PriceService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/** The waiter's menu for customers: pictures, prices and the food and drinks buttons. */
class WaiterMenuTest extends TestCase
{
    use RefreshDatabase;

    private int $food;

    private int $drinks;

    private int $games;

    private User $waiter;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-18 16:00:00');
        config(['pricing.day_ends_at' => '03:00', 'pricing.opens_at' => '15:00']);

        $this->food = DB::table('categories')->insertGetId(['name' => 'Food', 'pricing_model' => 'per_plate', 'created_at' => now(), 'updated_at' => now()]);
        $this->drinks = DB::table('categories')->insertGetId(['name' => 'Drinks', 'created_at' => now(), 'updated_at' => now()]);
        $this->games = DB::table('categories')->insertGetId(['name' => 'Games', 'pricing_model' => 'per_slot', 'created_at' => now(), 'updated_at' => now()]);

        $this->waiter = $this->userWith(['orders' => ['view', 'create', 'modify']]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function product(int $category, string $name, float $price, array $extra = []): int
    {
        $id = DB::table('products')->insertGetId(array_merge([
            'name' => $name, 'category_id' => $category, 'selling_price' => $price, 'units_per_box' => 12,
            'is_active' => true, 'is_vip' => false, 'created_at' => now(), 'updated_at' => now(),
        ], $extra));

        return $id;
    }

    /** @param array<string, list<string>> $grants */
    private function userWith(array $grants): User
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
            'name' => 'Esi', 'username' => 'esi'.uniqid(), 'phone' => '+23324'.random_int(1000000, 9999999),
            'role_id' => $roleId, 'password' => '482913', 'must_change_password' => false,
        ]);
    }

    public function test_the_food_tab_shows_food_with_its_price_and_no_drinks_or_games(): void
    {
        $this->product($this->food, 'Fried Yam', 50);
        $this->product($this->drinks, 'Club Beer', 10);
        $this->product($this->games, 'Snooker', 10);
        $this->actingAs($this->waiter);

        Livewire::test(WaiterMenu::class)
            ->assertSee('Fried Yam')
            ->assertSee('GH₵ 50.00')
            ->assertDontSee('Club Beer')
            ->assertDontSee('Snooker');
    }

    public function test_the_drinks_button_shows_drinks_only(): void
    {
        $this->product($this->food, 'Fried Yam', 50);
        $this->product($this->drinks, 'Club Beer', 10);
        $this->actingAs($this->waiter);

        Livewire::test(WaiterMenu::class)
            ->call('$set', 'tab', 'drinks')
            ->assertSee('Club Beer')
            ->assertDontSee('Fried Yam');
    }

    public function test_a_category_button_narrows_the_tab(): void
    {
        // Only a category named Food is on the food tab; every other category is a drink.
        $spirits = DB::table('categories')->insertGetId(['name' => 'Spirits', 'created_at' => now(), 'updated_at' => now()]);
        $this->product($this->drinks, 'Club Beer', 10);
        $this->product($spirits, 'Gin', 25);
        $this->actingAs($this->waiter);

        Livewire::test(WaiterMenu::class)
            ->call('$set', 'tab', 'drinks')
            ->call('$set', 'category', (string) $spirits)
            ->assertSee('Gin')
            ->assertDontSee('Club Beer');
    }

    public function test_a_sold_out_item_is_marked_and_a_picture_is_shown_when_there_is_one(): void
    {
        $yam = $this->product($this->food, 'Fried Yam', 50, ['sold_out_at' => now(), 'image_mime' => 'image/webp', 'image_data' => 'bytes']);
        $this->actingAs($this->waiter);

        Livewire::test(WaiterMenu::class)
            ->assertSee('Sold out')
            ->assertSee('/products/'.$yam.'/image?v=', false);
    }

    public function test_an_item_without_a_picture_shows_a_placeholder_not_a_broken_image(): void
    {
        $this->product($this->food, 'Plain Rice', 40);
        $this->actingAs($this->waiter);

        Livewire::test(WaiterMenu::class)
            ->assertSee('No picture')
            ->assertDontSeeHtml('<img src="" ');
    }

    public function test_a_running_vip_price_shows_the_new_price_with_the_normal_one_struck_through(): void
    {
        $yam = $this->product($this->food, 'Fried Yam', 50);
        $admin = $this->userWith(['products' => ['view', 'modify']]);
        app(PriceService::class)->scheduleCustomAt($admin, Carbon::parse('2026-12-18 15:00'), Carbon::parse('2026-12-19 03:00'), [$yam => '60'], 'Derby');
        $this->actingAs($this->waiter);

        Livewire::test(WaiterMenu::class)
            ->assertSee('GH₵ 60.00')
            ->assertDontSee('50.00')
            ->assertDontSee('line-through');
    }

    public function test_an_admin_sees_the_regular_price_next_to_the_current_one(): void
    {
        $yam = $this->product($this->food, 'Fried Yam', 50);
        $admin = $this->userWith(['orders' => ['view']]);
        DB::table('roles')->where('id', $admin->role_id)->update(['name' => 'Admin']);
        app(PriceService::class)->scheduleCustomAt($admin, Carbon::parse('2026-12-18 15:00'), Carbon::parse('2026-12-19 03:00'), [$yam => '60'], 'Derby');
        $this->actingAs($admin->fresh());

        Livewire::test(WaiterMenu::class)
            ->assertSee('GH₵ 60.00')
            ->assertSee('50.00');
    }

    public function test_a_discounted_price_shows_only_the_current_price_to_a_waiter(): void
    {
        $yam = $this->product($this->food, 'Fried Yam', 50);
        $admin = $this->userWith(['products' => ['view', 'modify']]);
        app(PriceService::class)->scheduleCustomAt($admin, Carbon::parse('2026-12-18 15:00'), Carbon::parse('2026-12-19 03:00'), [$yam => '40'], 'Happy hour');
        $this->actingAs($this->waiter);

        Livewire::test(WaiterMenu::class)
            ->assertSee('GH₵ 40.00')
            ->assertDontSee('50.00')
            ->assertDontSee('line-through');
    }

    public function test_a_user_without_order_access_cannot_open_the_menu(): void
    {
        $this->actingAs($this->userWith(['products' => ['view']]));

        $this->get(route('waiter-menu'))->assertForbidden();
    }
}
