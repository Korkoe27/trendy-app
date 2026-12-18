<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * The snooker count is done by staff who must not see snooker sales: they only record
     * the coins left on the table. That count has its own module (snooker_count), so a role can
     * record it without holding the coin_requests module, which shows coins given and sales.
     *
     *   snooker_count view   = see the Snooker Count screen
     *                 modify = save or correct the count
     *
     * Super Admin, Admin and Manager can count too. "Snooker Counter" is the staff role: it gets
     * only this module. Every other role starts with nothing and can be granted it on Users.
     */
    private const MODULE = 'snooker_count';

    private const ROLE_FOR_MODULE = 'Snooker Counter';

    private const ROLES = [
        'Super Admin' => ['view', 'modify'],
        'Admin' => ['view', 'modify'],
        'Manager' => ['view', 'modify'],
        'Snooker Counter' => ['view', 'modify'],
    ];

    public function up(): void
    {
        DB::transaction(function () {
            $moduleId = DB::table('modules')->where('name', self::MODULE)->value('id')
                ?: DB::table('modules')->insertGetId([
                    'name' => self::MODULE,
                    'description' => 'Snooker count (coins left on the table)',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

            if (! DB::table('roles')->where('name', self::ROLE_FOR_MODULE)->exists()) {
                DB::table('roles')->insert([
                    'name' => self::ROLE_FOR_MODULE,
                    'description' => 'Records the coins left on the snooker table. Sees no sales.',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            // Every role gets an explicit row for every module (the Users page shows a box for each),
            // so a new role is not left with gaps. Rows that already exist are not touched.
            foreach (DB::table('roles')->get(['id', 'name']) as $role) {
                $actions = self::ROLES[$role->name] ?? [];

                foreach (DB::table('modules')->get(['id', 'name']) as $module) {
                    if (DB::table('permissions')->where('role_id', $role->id)->where('module_id', $module->id)->exists()) {
                        continue;
                    }

                    $granted = $module->id === $moduleId ? $actions : [];

                    DB::table('permissions')->insert([
                        'role_id' => $role->id,
                        'module_id' => $module->id,
                        'can_view' => in_array('view', $granted),
                        'can_create' => false,
                        'can_modify' => in_array('modify', $granted),
                        'can_delete' => false,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }
        });
    }

    public function down(): void
    {
        DB::transaction(function () {
            $moduleId = DB::table('modules')->where('name', self::MODULE)->value('id');

            if ($moduleId) {
                DB::table('permissions')->where('module_id', $moduleId)->delete();
                DB::table('modules')->where('id', $moduleId)->delete();
            }

            // The role is left in place: users may have been assigned to it.
        });
    }
};
