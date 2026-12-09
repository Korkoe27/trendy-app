<?php

namespace Tests\Feature;

use App\Services\OrderCodeService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Order numbers: ONL-2026-12001 (online) and ORD-2026-120001 (in-person), restarting each month. */
class OrderCodeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-08 16:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function next(string $prefix = 'ONL', int $width = 3): string
    {
        return app(OrderCodeService::class)->next($prefix, $width, 'full');
    }

    public function test_the_first_order_of_the_month_is_001_and_counts_up(): void
    {
        $this->assertSame('ONL-2026-12001', $this->next());
        $this->assertSame('ONL-2026-12002', $this->next());
    }

    public function test_in_person_orders_use_ord_and_a_four_digit_count(): void
    {
        $this->assertSame('ORD-2026-120001', $this->next('ORD', 4));
        $this->assertSame('ORD-2026-120002', $this->next('ORD', 4));
    }

    public function test_the_count_restarts_at_the_start_of_each_month_and_months_are_zero_padded(): void
    {
        $this->next();
        $this->next();

        Carbon::setTestNow('2027-01-03 10:00:00');

        $this->assertSame('ONL-2027-01001', $this->next());
    }

    public function test_online_and_in_person_counts_are_kept_apart(): void
    {
        $this->next('ONL', 3);
        $this->next('ONL', 3);

        $this->assertSame('ORD-2026-120001', $this->next('ORD', 4));
    }

    public function test_the_last_number_of_the_month_is_given_and_one_more_is_refused(): void
    {
        DB::table('order_code_sequences')->insert(['prefix' => 'ONL', 'period' => '2026-12', 'last_number' => 998]);

        $this->assertSame('ONL-2026-12999', $this->next());

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('full');
        $this->next();
    }

    public function test_the_in_person_limit_is_9999_a_month(): void
    {
        DB::table('order_code_sequences')->insert(['prefix' => 'ORD', 'period' => '2026-12', 'last_number' => 9999]);

        $this->expectException(\DomainException::class);
        $this->next('ORD', 4);
    }
}
