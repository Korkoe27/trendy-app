<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Ordering drinks is its own right. Being able to serve or take payment (orders.create) no
     * longer implies it, so a role can be given the bar's work without also being allowed to
     * order drinks — the bartender, who is already at the bar, is the main example.
     *
     *   drink_orders create = place an order containing bar/drink items
     *
     * Waiters, managers and admins get it, and so does any other role that could already take
     * orders (orders.create) so nobody loses what they could do. The Bartender deliberately does
     * not (it may only order food through food_orders), and neither does the kitchen. Every other
     * role starts with nothing and can be granted it on the Users page.
     */
    private const MODULE = 'drink_orders';

    /** Roles that never get it from the "could already take orders" rule. */
    private const NEVER = ['Bartender', 'Chef'];

    private const ROLES = [
        'Super Admin' => ['view', 'create'],
        'Admin' => ['view', 'create'],
        'Manager' => ['view', 'create'],
        'Waiter' => ['view', 'create'],
    ];

    public function up(): void
    {
        DB::transaction(function () {
            $moduleId = DB::table('modules')->where('name', self::MODULE)->value('id')
                ?: DB::table('modules')->insertGetId([
                    'name' => self::MODULE,
                    'description' => 'Order drinks (place orders with drink items)',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

            foreach (DB::table('roles')->get(['id', 'name']) as $role) {
                if (DB::table('permissions')->where('role_id', $role->id)->where('module_id', $moduleId)->exists()) {
                    continue;
                }

                $actions = self::ROLES[$role->name] ?? [];

                if ($actions === [] && ! in_array($role->name, self::NEVER, true) && $this->couldTakeOrders($role->id)) {
                    $actions = ['view', 'create'];
                }

                DB::table('permissions')->insert([
                    'role_id' => $role->id,
                    'module_id' => $moduleId,
                    'can_view' => in_array('view', $actions),
                    'can_create' => in_array('create', $actions),
                    'can_modify' => false,
                    'can_delete' => false,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });
    }

    private function couldTakeOrders(int $roleId): bool
    {
        $ordersId = DB::table('modules')->where('name', 'orders')->value('id');

        return $ordersId && DB::table('permissions')->where('role_id', $roleId)->where('module_id', $ordersId)->where('can_create', true)->exists();
    }

    public function down(): void
    {
        DB::transaction(function () {
            $moduleId = DB::table('modules')->where('name', self::MODULE)->value('id');

            if ($moduleId) {
                DB::table('permissions')->where('module_id', $moduleId)->delete();
                DB::table('modules')->where('id', $moduleId)->delete();
            }
        });
    }
};
