<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Online orders go only to the bartender, order admins and kitchen staff. Never to waiters. */
class OnlineOrderVisibilityTest extends TestCase
{
    use RefreshDatabase;

    private function userWith(array $grants, string $name): User
    {
        $roleId = DB::table('roles')->insertGetId(['name' => 'Role '.uniqid(), 'created_at' => now(), 'updated_at' => now()]);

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

    private function onlineOrder(): Order
    {
        return Order::create([
            'code' => 'ONL-2026-12001', 'channel' => Order::CHANNEL_ONLINE, 'fulfilment' => 'pickup',
            'customer_name' => 'Efua Customer', 'customer_phone' => '+233241234567',
            'status' => Order::STATUS_PENDING, 'payment_status' => Order::PAYMENT_PAID,
            'taken_by' => null, 'taken_by_name' => 'Online order', 'total' => 25,
        ]);
    }

    public function test_the_bartender_order_admins_and_kitchen_staff_can_see_online_orders(): void
    {
        $order = $this->onlineOrder();

        $bartender = $this->userWith(['orders' => ['view', 'modify']], 'Akua');
        $admin = $this->userWith(['orders' => ['view'], 'order_debts' => ['view', 'modify']], 'Boss');
        $kitchen = $this->userWith(['kitchen' => ['view']], 'Chef');

        foreach ([$bartender, $admin, $kitchen] as $user) {
            $this->assertTrue($order->canBeSeenBy($user), $user->name.' should see online orders');
            $this->assertContains($order->id, Order::visibleTo($user)->pluck('id')->all());
        }
    }

    public function test_waiters_never_see_online_orders(): void
    {
        $order = $this->onlineOrder();

        $waiter = $this->userWith(['orders' => ['view', 'create', 'delete'], 'drink_orders' => ['view', 'create'], 'food_orders' => ['view', 'create']], 'Ama');

        $this->assertFalse($order->canBeSeenBy($waiter));
        $this->assertNotContains($order->id, Order::visibleTo($waiter)->pluck('id')->all());
    }
}
