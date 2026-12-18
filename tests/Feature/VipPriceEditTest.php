<?php

namespace Tests\Feature;

use App\Livewire\Pages\Products;
use App\Models\ActivityLogs;
use App\Models\PriceEvent;
use App\Models\Product;
use App\Models\User;
use App\Services\PriceService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * VIP price days with exact start and end moments (4 Jan 06:13 to 8 Jan 19:19), and changing a
 * scheduled day afterwards: its name, its moments and its prices.
 */
class VipPriceEditTest extends TestCase
{
    use RefreshDatabase;

    private int $beer;

    private int $water;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-18 10:00:00');
        config(['pricing.day_ends_at' => '03:00', 'pricing.opens_at' => '15:00']);

        $drinks = DB::table('categories')->insertGetId(['name' => 'drinks', 'created_at' => now(), 'updated_at' => now()]);
        $this->beer = $this->product($drinks, 'Club Beer', 10);
        $this->water = $this->product($drinks, 'Voltic Water', 5);

        $this->admin = $this->userWith(['products' => ['view', 'create', 'modify', 'delete'], 'orders' => ['view', 'create', 'modify']]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function product(int $categoryId, string $name, float $price): int
    {
        $id = DB::table('products')->insertGetId([
            'name' => $name, 'category_id' => $categoryId, 'selling_price' => $price, 'units_per_box' => 12,
            'is_active' => true, 'is_vip' => false, 'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('stocks')->insert(['product_id' => $id, 'total_units' => 100, 'created_at' => '2020-01-01', 'updated_at' => '2020-01-01']);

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
            'name' => 'Admin', 'username' => 'admin'.uniqid(), 'phone' => '+23324'.random_int(1000000, 9999999),
            'role_id' => $roleId, 'password' => '482913', 'must_change_password' => false,
        ]);
    }

    private function prices(): PriceService
    {
        return app(PriceService::class);
    }

    private function priceOf(int $productId, string $at): float
    {
        return $this->prices()->quoteNow(Product::find($productId), Carbon::parse($at))['price'];
    }

    private function schedule(string $from, string $to, array $prices, ?string $name = 'Derby Night'): PriceEvent
    {
        return $this->prices()->scheduleCustomAt($this->admin, Carbon::parse($from), Carbon::parse($to), $prices, $name);
    }

    public function test_a_price_day_runs_from_the_exact_start_to_the_exact_end(): void
    {
        $event = $this->schedule('2027-01-04 06:13', '2027-01-08 19:19', [$this->beer => '12']);

        $this->assertSame('2027-01-04', $event->starts_on);
        $this->assertSame('06:13', $event->startTime());
        $this->assertSame('2027-01-08', $event->ends_on);
        $this->assertSame('19:19', $event->endTime());

        $this->assertSame(10.0, $this->priceOf($this->beer, '2027-01-04 06:12'), 'a minute before the start');
        $this->assertSame(12.0, $this->priceOf($this->beer, '2027-01-04 06:13'), 'the start');
        $this->assertSame(12.0, $this->priceOf($this->beer, '2027-01-08 19:18'), 'a minute before the end');
        $this->assertSame(10.0, $this->priceOf($this->beer, '2027-01-08 19:19'), 'the end: back to normal');
    }

    public function test_the_form_shows_the_exact_moments_again(): void
    {
        $event = $this->schedule('2027-01-04 06:13', '2027-01-08 19:19', [$this->beer => '12']);

        $this->assertSame(['from' => '2027-01-04T06:13', 'to' => '2027-01-08T19:19'], $this->prices()->formWindow($event));
    }

    public function test_an_end_after_midnight_belongs_to_the_session_it_closes(): void
    {
        $event = $this->schedule('2027-01-07 15:00', '2027-01-08 01:00', [$this->beer => '12']);

        $this->assertSame('2027-01-07', $event->ends_on, '01:00 on the 8th closes the 7th\'s session');
        $this->assertSame('01:00', $event->endTime());
        $this->assertSame('2027-01-08T01:00', $this->prices()->formWindow($event)['to']);
        $this->assertSame(12.0, $this->priceOf($this->beer, '2027-01-08 00:30'));
        $this->assertSame(10.0, $this->priceOf($this->beer, '2027-01-08 01:00'));
    }

    public function test_an_end_at_the_closing_hour_is_the_end_of_the_previous_session(): void
    {
        $event = $this->schedule('2027-01-07 15:00', '2027-01-08 03:00', [$this->beer => '12']);

        $this->assertSame('2027-01-07', $event->ends_on);
        $this->assertSame('2027-01-08T03:00', $this->prices()->formWindow($event)['to']);
        $this->assertSame(12.0, $this->priceOf($this->beer, '2027-01-08 02:59'));
        $this->assertSame(10.0, $this->priceOf($this->beer, '2027-01-08 03:00'));
    }

    public function test_the_end_must_be_after_the_start(): void
    {
        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('The end must be after the start.');

        $this->schedule('2027-01-08 19:19', '2027-01-04 06:13', [$this->beer => '12']);
    }

    public function test_an_end_that_has_already_passed_is_refused(): void
    {
        Carbon::setTestNow('2026-12-18 07:00:00');

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('The end time has already passed.');

        $this->schedule('2026-12-18 06:00', '2026-12-18 06:30', [$this->beer => '12']);
    }

    public function test_an_upcoming_price_day_can_change_its_name_moments_and_prices(): void
    {
        $event = $this->schedule('2027-01-04 06:13', '2027-01-08 19:19', [$this->beer => '12', $this->water => '6']);

        $updated = $this->prices()->updateCustomAt(
            $this->admin, $event, Carbon::parse('2027-01-04 06:13'), Carbon::parse('2027-01-09 20:00'), [$this->beer => '15'], 'Renamed',
        );

        $this->assertSame('Renamed', $updated->name);
        $this->assertSame('2027-01-09', $updated->ends_on);
        $this->assertSame('20:00', $updated->endTime());
        $this->assertSame(1, $updated->products()->count(), 'water was taken off the day');
        $this->assertEquals(15, (float) $updated->products()->first()->pivot->custom_price);
        $this->assertSame(15.0, $this->priceOf($this->beer, '2027-01-08 12:00'));
        $this->assertSame(5.0, $this->priceOf($this->water, '2027-01-05 12:00'), 'water is normal again');
        $this->assertTrue(ActivityLogs::where('action_type', 'price_event_update')->exists());
    }

    public function test_a_running_price_day_keeps_its_start_and_only_changes_its_end(): void
    {
        $event = $this->schedule('2026-12-18 09:00', '2026-12-19 03:00', [$this->beer => '12']);
        $this->assertSame('active', $event->statusOn('2026-12-18', 420));

        $updated = $this->prices()->updateCustomAt(
            $this->admin, $event, Carbon::parse('2026-12-18 12:00'), Carbon::parse('2026-12-19 20:00'), [$this->beer => '13'],
        );

        $this->assertSame('2026-12-18T09:00', $this->prices()->formWindow($updated)['from'], 'the start did not move');
        $this->assertSame('2026-12-19T20:00', $this->prices()->formWindow($updated)['to']);
        $this->assertEquals(13, (float) $updated->products()->first()->pivot->custom_price);
    }

    public function test_an_ended_or_cancelled_price_day_cannot_be_changed(): void
    {
        Carbon::setTestNow('2026-12-18 07:00:00');
        $ended = $this->schedule('2026-12-18 07:30', '2026-12-18 09:00', [$this->beer => '12']);

        Carbon::setTestNow('2026-12-18 12:00:00');

        try {
            $this->prices()->updateCustomAt($this->admin, $ended, Carbon::parse('2026-12-18 07:30'), Carbon::parse('2026-12-18 18:00'), [$this->beer => '13']);
            $this->fail('an ended price day was changed');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('has ended', $e->getMessage());
        }

        $cancelled = $this->schedule('2027-02-01 15:00', '2027-02-02 03:00', [$this->beer => '12']);
        $this->prices()->cancel($this->admin, $cancelled);

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('was cancelled');

        $this->prices()->updateCustomAt($this->admin, $cancelled, Carbon::parse('2027-02-01 15:00'), Carbon::parse('2027-02-02 03:00'), [$this->beer => '13']);
    }

    public function test_an_edited_day_does_not_clash_with_itself(): void
    {
        $event = $this->schedule('2027-01-04 06:13', '2027-01-08 19:19', [$this->beer => '12']);

        $updated = $this->prices()->updateCustomAt($this->admin, $event, Carbon::parse('2027-01-04 06:13'), Carbon::parse('2027-01-08 19:19'), [$this->beer => '13']);

        $this->assertEquals(13, (float) $updated->products()->first()->pivot->custom_price);
    }

    public function test_an_edit_that_overlaps_another_day_on_the_same_product_is_refused(): void
    {
        $this->schedule('2027-01-04 06:13', '2027-01-08 19:19', [$this->beer => '12'], 'First');
        $second = $this->schedule('2027-01-20 15:00', '2027-01-21 03:00', [$this->beer => '13'], 'Second');

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('overlap another VIP price day');

        $this->prices()->updateCustomAt($this->admin, $second, Carbon::parse('2027-01-06 12:00'), Carbon::parse('2027-01-07 12:00'), [$this->beer => '13']);
    }

    public function test_the_products_page_edits_a_scheduled_day_in_place(): void
    {
        $event = $this->schedule('2027-01-04 06:13', '2027-01-08 19:19', [$this->beer => '12']);
        $this->actingAs($this->admin);

        Livewire::test(Products::class)
            ->call('editVipEvent', $event->id)
            ->assertSet('vipEditingId', $event->id)
            ->assertSet('vipStart', '2027-01-04T06:13')
            ->assertSet('vipEnd', '2027-01-08T19:19')
            ->assertSet("customPrices.{$this->beer}", '12')
            ->set('vipName', 'Changed name')
            ->set('vipEnd', '2027-01-09T20:00')
            ->set("customPrices.{$this->beer}", '14')
            ->call('scheduleVipPrices')
            ->assertHasNoErrors()
            ->assertSet('showVipModal', false);

        $event->refresh();
        $this->assertSame('Changed name', $event->name);
        $this->assertSame('20:00', $event->endTime());
        $this->assertEquals(14, (float) $event->products()->first()->pivot->custom_price);
        $this->assertSame(1, PriceEvent::count(), 'edited in place, not duplicated');
    }

    public function test_the_products_page_disables_the_start_of_a_running_day(): void
    {
        $event = $this->schedule('2026-12-18 09:00', '2026-12-19 03:00', [$this->beer => '12']);
        $this->actingAs($this->admin);

        Livewire::test(Products::class)
            ->call('editVipEvent', $event->id)
            ->assertSee('has started, so its start cannot change')
            ->assertSeeHtml('disabled');
    }
}
