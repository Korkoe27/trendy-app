<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * A waiter takes both halves of an order: food and drinks. The food_orders right was added for
     * the bartender's food ordering; this gives it to the Waiter role and to every other role that
     * could already take orders (orders.create), so nobody loses what they could do. The bartender
     * keeps food only (drink_orders is what it lacks) and the kitchen gets neither: the kitchen
     * views and marks food ready through its own kitchen right.
     *
     * It also gives both ordering rights plain names in the permissions matrix. orders.create now
     * only means serve and take payment; the item rights decide what a user may order.
     */
    private const NEVER = ['Chef'];

    public function up(): void
    {
        DB::transaction(function () {
            $moduleId = DB::table('modules')->where('name', 'food_orders')->value('id');

            if (! $moduleId) {
                return;
            }

            DB::table('modules')->where('id', $moduleId)->update(['description' => 'Order food (place orders with food items)', 'updated_at' => now()]);
            DB::table('modules')->where('name', 'drink_orders')->update(['description' => 'Order drinks (place orders with drink items)', 'updated_at' => now()]);

            $ordersId = DB::table('modules')->where('name', 'orders')->value('id');

            foreach (DB::table('roles')->get(['id', 'name']) as $role) {
                $couldOrder = $role->name === 'Waiter'
                    || ($ordersId && DB::table('permissions')->where('role_id', $role->id)->where('module_id', $ordersId)->where('can_create', true)->exists());

                if (! $couldOrder || in_array($role->name, self::NEVER, true)) {
                    continue;
                }

                $row = DB::table('permissions')->where('role_id', $role->id)->where('module_id', $moduleId)->first();

                if ($row) {
                    DB::table('permissions')->where('id', $row->id)->update(['can_view' => true, 'can_create' => true, 'updated_at' => now()]);

                    continue;
                }

                DB::table('permissions')->insert([
                    'role_id' => $role->id,
                    'module_id' => $moduleId,
                    'can_view' => true,
                    'can_create' => true,
                    'can_modify' => false,
                    'can_delete' => false,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });
    }

    public function down(): void
    {
        // Left in place: removing it would lock waiters out of ordering food.
    }
};
