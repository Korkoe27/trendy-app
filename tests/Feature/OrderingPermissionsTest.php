<?php

namespace Tests\Feature;

use App\Livewire\Pages\Kitchen;
use App\Livewire\Pages\Orders;
use App\Models\FoodOrder;
use App\Models\Order;
use App\Models\User;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * What a person may order is decided by two rights in the permissions matrix: food_orders (food)
 * and drink_orders (drinks). Waiters get both, the bartender food only, and the kitchen neither:
 * the kitchen views food orders and marks them ready through its own kitchen right.
 *
 * These tests use the roles exactly as the migrations leave them, so they check the real defaults.
 */
class OrderingPermissionsTest extends TestCase
{
    use RefreshDatabase;

    private int $beer;

    private int $jollof;

    private OrderService $orders;

    protected function setUp(): void
    {
        parent::setUp();

        $this->orders = app(OrderService::class);
        $drinks = DB::table('categories')->insertGetId(['name' => 'drinks', 'created_at' => now(), 'updated_at' => now()]);
        $food = DB::table('categories')->insertGetId(['name' => 'Food', 'created_at' => now(), 'updated_at' => now()]);

        $this->beer = DB::table('products')->insertGetId(['name' => 'Club Beer', 'category_id' => $drinks, 'selling_price' => 30, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('stocks')->insert(['product_id' => $this->beer, 'total_units' => 100, 'created_at' => now(), 'updated_at' => now()]);
        $this->jollof = DB::table('products')->insertGetId(['name' => 'Jollof Rice', 'category_id' => $food, 'selling_price' => 75, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function userInRole(string $roleName, ?string $name = null): User
    {
        $roleId = DB::table('roles')->where('name', $roleName)->value('id');
        $this->assertNotNull($roleId, "the {$roleName} role should exist after the migrations");

        return User::forceCreate([
            'name' => $name ?? $roleName.' One', 'username' => strtolower(str_replace(' ', '', $roleName)).uniqid(), 'phone' => '+23324'.random_int(1000000, 9999999),
            'role_id' => $roleId, 'password' => '482913', 'must_change_password' => false,
        ]);
    }

    /** @param array<string, list<string>> $grants */
    private function customUser(array $grants, string $name = 'Custom'): User
    {
        $roleId = DB::table('roles')->insertGetId(['name' => 'Custom '.uniqid(), 'created_at' => now(), 'updated_at' => now()]);

        foreach ($grants as $module => $actions) {
            DB::table('permissions')->insert([
                'role_id' => $roleId, 'module_id' => DB::table('modules')->where('name', $module)->value('id'),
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

    private function place(User $by, array $items, string $phone = '0241234567'): Order
    {
        return $this->orders->place($by, 'Kwame Mensah', $phone, $items);
    }

    private function refused(User $by, array $items, string $message, string $phone = '0249990000'): void
    {
        $before = Order::count();

        try {
            $this->place($by, $items, $phone);
            $this->fail('This order should have been refused.');
        } catch (\DomainException $e) {
            $this->assertStringContainsString($message, $e->getMessage());
        }

        $this->assertSame($before, Order::count(), 'a refused order leaves nothing behind');
    }

    // ------------------------------------------------------------------ the default rights

    public function test_the_default_roles_carry_exactly_the_rights_in_the_brief(): void
    {
        $rights = fn (User $u) => [
            'food' => $u->hasPermission('create', 'food_orders'),
            'drinks' => $u->hasPermission('create', 'drink_orders'),
            'serve' => $u->hasPermission('create', 'orders'),
            'kitchen_view' => $u->hasPermission('view', 'kitchen'),
            'kitchen_mark_ready' => $u->hasPermission('modify', 'kitchen'),
        ];

        $this->assertSame(['food' => true, 'drinks' => true, 'serve' => true, 'kitchen_view' => false, 'kitchen_mark_ready' => false], $rights($this->userInRole('Waiter')), 'waiters order food and drinks');
        $this->assertSame(['food' => true, 'drinks' => false, 'serve' => false, 'kitchen_view' => false, 'kitchen_mark_ready' => false], $rights($this->userInRole('Bartender')), 'the bartender orders food but not drinks, and does not serve');
        $this->assertSame(['food' => false, 'drinks' => false, 'serve' => false, 'kitchen_view' => true, 'kitchen_mark_ready' => true], $rights($this->userInRole('Chef')), 'the kitchen views and verifies food, and orders nothing');
    }

    public function test_both_ordering_rights_are_named_resources_in_the_permissions_matrix(): void
    {
        $modules = DB::table('modules')->whereIn('name', ['food_orders', 'drink_orders'])->pluck('description', 'name');

        $this->assertSame('Order food (place orders with food items)', $modules['food_orders']);
        $this->assertSame('Order drinks (place orders with drink items)', $modules['drink_orders']);

        // Every role has an explicit row for both, so the matrix on the Users page shows a tick box for each.
        $roles = DB::table('roles')->count();
        foreach (['food_orders', 'drink_orders'] as $module) {
            $this->assertSame($roles, DB::table('permissions')->where('module_id', DB::table('modules')->where('name', $module)->value('id'))->count(), "{$module} has a row for every role");
        }
    }

    // ------------------------------------------------------------------ the waiter

    public function test_a_waiter_orders_food_and_drinks_together(): void
    {
        $order = $this->place($this->userInRole('Waiter'), [$this->beer => 2, $this->jollof => 1]);

        $this->assertSame('135.00', $order->total);
        $this->assertSame(['bar', 'kitchen'], $order->items->pluck('station')->all());
        $this->assertSame(1, FoodOrder::count());
    }

    // ------------------------------------------------------------------ the bartender

    public function test_the_bartender_orders_food_but_never_drinks(): void
    {
        $bartender = $this->userInRole('Bartender');

        $food = $this->place($bartender, [$this->jollof => 2]);
        $this->assertSame('150.00', $food->total);
        $this->assertSame(1, FoodOrder::count(), 'the kitchen gets it');

        $this->refused($bartender, [$this->beer => 1], 'You can only order food');
        $this->refused($bartender, [$this->jollof => 1, $this->beer => 1], 'You can only order food'); // one drink spoils the whole order
    }

    public function test_the_bartender_can_add_food_to_their_own_tab_but_not_drinks(): void
    {
        $bartender = $this->userInRole('Bartender');
        $tab = $this->place($bartender, [$this->jollof => 1]);

        [$same, $merged] = $this->orders->placeOrAddToTab($bartender, 'Kwame Mensah', '0241234567', [$this->jollof => 1]);
        $this->assertTrue($merged);
        $this->assertSame($tab->id, $same->id);
        $this->assertSame('150.00', $same->total);

        try {
            $this->orders->placeOrAddToTab($bartender, 'Kwame Mensah', '0241234567', [$this->beer => 1]);
            $this->fail('Drinks must not be added by the bartender.');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('You can only order food', $e->getMessage());
        }

        $this->assertSame('150.00', $tab->fresh()->total);
    }

    public function test_the_bartender_cannot_add_drinks_to_a_waiters_pending_order_either(): void
    {
        $waiterOrder = $this->place($this->userInRole('Waiter'), [$this->jollof => 1]);

        try {
            $this->orders->addItems($waiterOrder, $this->userInRole('Bartender'), [$this->beer => 1]);
            $this->fail('The bartender has no drink-ordering right.');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('You can only order food', $e->getMessage());
        }

        // Food is fine, and so is removing or changing what is already on the order (that is editing, not ordering).
        $this->orders->addItems($waiterOrder, $this->userInRole('Bartender'), [$this->jollof => 1]);
        $this->assertSame('150.00', $waiterOrder->fresh()->total);
    }

    // ------------------------------------------------------------------ the kitchen

    public function test_the_kitchen_cannot_order_anything(): void
    {
        $chef = $this->userInRole('Chef');

        $this->refused($chef, [$this->jollof => 1], 'You are not allowed to place orders');
        $this->refused($chef, [$this->beer => 1], 'You are not allowed to place orders');
    }

    public function test_the_kitchen_views_and_verifies_food_orders(): void
    {
        $order = $this->place($this->userInRole('Waiter'), [$this->jollof => 2]);
        $chef = $this->userInRole('Chef');
        $this->actingAs($chef);

        $this->get(route('kitchen'))->assertOk();

        Livewire::test(Kitchen::class)
            ->assertSee('Kwame Mensah')
            ->assertSee('2x Jollof Rice')
            ->call('markReady', FoodOrder::sole()->id);

        $this->assertSame(Order::STATUS_READY, $order->fresh()->status, 'verified by the chef');
    }

    public function test_the_kitchen_cannot_open_the_orders_screen_or_place_an_order_through_it(): void
    {
        $this->actingAs($this->userInRole('Chef'));

        $this->get(route('orders'))->assertForbidden();
        Livewire::test(Orders::class)->call('openTakeOrder')->assertForbidden();
    }

    public function test_the_kitchen_cannot_serve_food_to_the_customer(): void
    {
        $order = $this->place($this->userInRole('Waiter'), [$this->jollof => 1]);
        $this->orders->markReady($order, $this->userInRole('Chef'), 'kitchen');

        $this->expectExceptionMessage('Only a waiter can serve');
        $this->orders->serve($order, $this->userInRole('Chef'));
    }

    // ------------------------------------------------------------------ the screen follows the rights

    public function test_the_order_screen_offers_exactly_what_each_person_may_order(): void
    {
        $this->actingAs($this->userInRole('Waiter'));
        Livewire::test(Orders::class)
            ->call('openTakeOrder')
            ->assertSee('Club Beer')
            ->assertSee('Jollof Rice')
            ->assertSee('You can order food and drinks.');

        $this->actingAs($this->userInRole('Bartender'));
        Livewire::test(Orders::class)
            ->assertSee('TAKE ORDER')
            ->call('openTakeOrder')
            ->assertSee('Jollof Rice')
            ->assertDontSee('Club Beer')
            ->assertSee('You can order food only.');
    }

    public function test_a_crafted_request_cannot_get_a_forbidden_item_into_the_cart_or_the_order(): void
    {
        $bartender = $this->userInRole('Bartender');
        $this->actingAs($bartender);

        Livewire::test(Orders::class)
            ->call('openTakeOrder')
            ->set('customerName', 'Kwame')->set('customerPhone', '0241234567')
            ->call('addToCart', $this->beer)
            ->assertHasErrors('cart')
            ->assertSet('cart', [])
            ->set('cart', [$this->beer => 1]) // forcing the cart
            ->call('saveOrder')
            ->assertHasErrors('cart');

        $this->assertSame(0, Order::count());
    }

    // ------------------------------------------------------------------ the rights, not the role name

    public function test_a_role_with_only_the_drinks_right_orders_drinks_but_not_food(): void
    {
        $user = $this->customUser(['orders' => ['view'], 'drink_orders' => ['create']]);

        $this->assertSame('30.00', $this->place($user, [$this->beer => 1])->total);
        $this->refused($user, [$this->jollof => 1], 'You can only order drinks');

        // A second person with the same rights (the first is now busy with their own order).
        $this->actingAs($this->customUser(['orders' => ['view'], 'drink_orders' => ['create']], 'Second'));
        Livewire::test(Orders::class)->call('openTakeOrder')->assertSee('Club Beer')->assertDontSee('Jollof Rice')->assertSee('You can order drinks only.');
    }

    public function test_being_able_to_serve_and_take_payment_does_not_allow_ordering(): void
    {
        $cashier = $this->customUser(['orders' => ['view', 'create', 'modify'], 'order_debts' => ['view', 'modify']]); // serves and settles, no item rights

        $this->refused($cashier, [$this->beer => 1], 'You are not allowed to place orders');
        $this->refused($cashier, [$this->jollof => 1], 'You are not allowed to place orders');

        $this->actingAs($cashier);
        Livewire::test(Orders::class)->assertDontSee('TAKE ORDER')->call('openTakeOrder')->assertForbidden();
    }

    public function test_a_user_with_both_rights_but_no_serving_right_cannot_serve(): void
    {
        $orderer = $this->customUser(['orders' => ['view'], 'food_orders' => ['create'], 'drink_orders' => ['create']]);
        $order = $this->place($orderer, [$this->beer => 1]);
        $this->orders->markReady($order, $this->userInRole('Bartender'));

        $this->expectExceptionMessage('Only a waiter can serve');
        $this->orders->serve($order, $orderer);
    }

    // ------------------------------------------------------------------ roles that existed before the ordering rights

    public function test_roles_that_could_already_take_orders_keep_that_ability_and_the_bartender_and_kitchen_do_not_gain_drinks(): void
    {
        $legacy = DB::table('roles')->insertGetId(['name' => 'Sales Person Legacy', 'created_at' => now(), 'updated_at' => now()]);
        $bartender = DB::table('roles')->where('name', 'Bartender')->value('id');
        DB::table('permissions')->where('role_id', $bartender)->where('module_id', DB::table('modules')->where('name', 'orders')->value('id'))->update(['can_create' => true]); // an admin ticked it
        DB::table('permissions')->where('role_id', $bartender)->where('module_id', DB::table('modules')->where('name', 'drink_orders')->value('id'))->update(['can_create' => false]);
        DB::table('permissions')->insert([
            'role_id' => $legacy, 'module_id' => DB::table('modules')->where('name', 'orders')->value('id'),
            'can_view' => true, 'can_create' => true, 'can_modify' => false, 'can_delete' => false, 'created_at' => now(), 'updated_at' => now(),
        ]);

        foreach (['2026_11_26_100000_add_drink_orders_module_and_permissions', '2026_11_27_100000_grant_food_orders_to_waiters'] as $file) {
            (require base_path("database/migrations/{$file}.php"))->up();
        }

        $rights = fn (int $roleId, string $module) => (bool) DB::table('permissions')->where('role_id', $roleId)->where('module_id', DB::table('modules')->where('name', $module)->value('id'))->value('can_create');

        $this->assertTrue($rights($legacy, 'food_orders') && $rights($legacy, 'drink_orders'), 'nobody who could order loses it');
        $this->assertTrue($rights($bartender, 'food_orders'));
        $this->assertFalse($rights($bartender, 'drink_orders'), 'the bartender never gets drinks');
        $chef = DB::table('roles')->where('name', 'Chef')->value('id');
        $this->assertFalse($rights($chef, 'food_orders') || $rights($chef, 'drink_orders'), 'the kitchen never gets an ordering right');
    }
}
