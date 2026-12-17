<?php

namespace Tests\Feature;

use App\Livewire\Pages\Inventory;
use App\Models\Order;
use App\Models\User;
use App\Services\OnlineSalesService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/** The Online Orders box on the stock count: worked out from the day's paid online orders. */
class InventoryOnlineOrdersTest extends TestCase
{
    use RefreshDatabase;

    private int $beer;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-15 16:00:00');
        config(['pricing.day_ends_at' => '03:00']);
        DB::connection()->getPdo()->sqliteCreateFunction('TO_CHAR', fn ($value) => substr((string) $value, 0, 7));

        $drinks = DB::table('categories')->insertGetId(['name' => 'drinks', 'created_at' => now(), 'updated_at' => now()]);
        $this->beer = DB::table('products')->insertGetId(['name' => 'Club Beer', 'category_id' => $drinks, 'selling_price' => 30, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('stocks')->insert(['product_id' => $this->beer, 'total_units' => 100, 'cost_price' => 20, 'cost_margin' => 10, 'total_cost' => 2000, 'created_at' => now()->subDays(3), 'updated_at' => now()->subDays(3)]);

        $this->manager = $this->userWith(['inventory' => ['view', 'create', 'modify']], 'Boss');
        $this->actingAs($this->manager);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function userWith(array $grants, string $name): User
    {
        $roleId = DB::table('roles')->insertGetId(['name' => 'Role '.uniqid(), 'created_at' => now(), 'updated_at' => now()]);

        foreach ($grants as $module => $actions) {
            DB::table('permissions')->insert([
                'role_id' => $roleId,
                'module_id' => DB::table('modules')->where('name', $module)->value('id')
                    ?? DB::table('modules')->insertGetId(['name' => $module, 'created_at' => now(), 'updated_at' => now()]),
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

    private function onlineOrder(float $total, ?string $paidAt, string $status = Order::STATUS_CLOSED): Order
    {
        return Order::create([
            'code' => 'ONL-2026-'.uniqid(), 'channel' => Order::CHANNEL_ONLINE, 'fulfilment' => 'pickup',
            'customer_name' => 'Efua', 'customer_phone' => '+233241234567', 'status' => $status,
            'payment_status' => $paidAt ? Order::PAYMENT_PAID : Order::PAYMENT_UNPAID,
            'paid_at' => $paidAt, 'taken_by' => null, 'taken_by_name' => 'Online order', 'total' => $total,
        ]);
    }

    public function test_the_online_orders_box_adds_up_the_paid_online_orders_for_the_day(): void
    {
        $this->onlineOrder(120, '2026-11-14 12:00:00');
        $this->onlineOrder(90, '2026-11-14 19:30:00');
        $this->onlineOrder(50, '2026-11-14 20:00:00', Order::STATUS_CANCELLED); // cancelled
        $this->onlineOrder(70, null); // never paid
        $this->onlineOrder(40, '2026-11-13 22:00:00'); // another day

        $this->assertSame(['orders' => 2, 'revenue' => 210.0, 'discounts' => 0.0], app(OnlineSalesService::class)->forDate('2026-11-14'));

        Livewire::test(Inventory::class)
            ->call('openTakeInventoryModal')
            ->set('salesDate', '2026-11-14')
            ->assertSeeHtml('data-testid="online-revenue"')
            ->assertSee('GH₵ 210.00')
            ->assertDontSeeHtml('wire:model.defer="onlineTotal"');
    }

    public function test_submitting_the_count_saves_the_online_orders_total_with_the_day(): void
    {
        $this->onlineOrder(120, '2026-11-14 12:00:00');

        Livewire::test(Inventory::class)
            ->call('openTakeInventoryModal')
            ->set('salesDate', '2026-11-14')
            ->set('cashAmount', '300')
            ->set('momoAmount', '0')
            ->set('hubtelAmount', '0')
            ->set("productStocks.{$this->beer}.closing_units", '90')
            ->call('submitInventory')
            ->assertHasNoErrors();

        $summary = DB::table('daily_sales_summaries')->first();
        $this->assertSame(120.0, (float) $summary->total_online);
        $this->assertSame(300.0, (float) $summary->total_money, 'online money is not part of the cash, MoMo and Hubtel total');
    }

    public function test_a_day_with_no_online_orders_saves_zero(): void
    {
        Livewire::test(Inventory::class)
            ->call('openTakeInventoryModal')
            ->set('salesDate', '2026-11-14')
            ->set('cashAmount', '300')
            ->set('momoAmount', '0')
            ->set('hubtelAmount', '0')
            ->set("productStocks.{$this->beer}.closing_units", '90')
            ->call('submitInventory')
            ->assertHasNoErrors();

        $this->assertSame(0.0, (float) DB::table('daily_sales_summaries')->value('total_online'));
    }
}
