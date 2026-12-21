<?php

namespace App\Services;

use App\Models\ActivityLogs;
use App\Models\SnookerCount;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * The end-of-day snooker count. The expected figure is the coins the bar gave out that business day
 * (CoinRequestService). The employee counts the coins on the table and the difference is the gap,
 * in coins and in GH₵ at the price the coins were given at.
 */
class SnookerCountService
{
    /** The price of a coin today, looked up once for counts on days that had no coins given. */
    private ?float $currentPrice = null;

    public function __construct(private readonly CoinRequestService $coins) {}

    /**
     * @return array{date: string, expected_coins: int, expected_amount: float, unit_price: float, count: ?SnookerCount}
     */
    public function forDate(Carbon|string $date): array
    {
        $date = Carbon::parse($date)->toDateString();
        $given = $this->coins->givenOn($date);

        return [
            'date' => $date,
            'expected_coins' => $given['coins'],
            'expected_amount' => $given['amount'],
            'unit_price' => $this->unitPrice($given['coins'], $given['amount']),
            'count' => SnookerCount::whereDate('business_date', $date)->first(),
        ];
    }

    /**
     * What one coin cost on the count's day: the money the coins given that day brought in, shared
     * out over those coins. With no coins given that day, the game's price today.
     */
    public function unitPriceFor(SnookerCount $count): float
    {
        if ((int) $count->expected_coins > 0) {
            return round((float) $count->expected_amount / (int) $count->expected_coins, 2);
        }

        return $this->currentPrice ??= $this->unitPrice(0, 0.0);
    }

    /**
     * The snooker sales the coins in the board stand for: the coins counted times the price of a coin.
     * Only the admin sees this figure, so callers ask for it only for an admin.
     */
    public function countedAmount(SnookerCount $count): float
    {
        return round((int) $count->counted_coins * $this->unitPriceFor($count), 2);
    }

    /**
     * The counts for a run of business days, keyed by Y-m-d, for lists that show one beneath each day.
     *
     * @param  list<string>  $dates
     * @return Collection<string, SnookerCount>
     */
    public function countsOn(array $dates): Collection
    {
        if ($dates === []) {
            return collect();
        }

        $days = array_map(fn ($date) => Carbon::parse($date)->toDateString(), $dates);

        return SnookerCount::query()
            ->whereDate('business_date', '>=', min($days))
            ->whereDate('business_date', '<=', max($days))
            ->get()
            ->keyBy(fn (SnookerCount $count) => $count->business_date->toDateString());
    }

    /**
     * Who may save a count: the snooker board staff (snooker_count), or whoever already handles
     * the coins at the bar (coin_requests modify). Snooker Counters have only the first.
     */
    public function canCount(User $user): bool
    {
        return $user->canCountSnooker();
    }

    /** The count saved for a business day, if any. Carries no expected figures. */
    public function counted(Carbon|string $date): ?SnookerCount
    {
        try {
            $date = $this->parseDate($date);
        } catch (\DomainException) {
            return null;
        }

        return SnookerCount::whereDate('business_date', $date)->first();
    }

    /**
     * Save (or correct) the count for a business day.
     *
     * @throws \DomainException
     */
    public function record(User $by, Carbon|string $date, mixed $counted, ?string $note = null): SnookerCount
    {
        if (! $this->canCount($by)) {
            throw new \DomainException('Only the snooker board staff, the bar or a manager can count the snooker coins.');
        }

        $date = $this->parseDate($date);

        $text = trim((string) $counted);

        if (! preg_match('/^\d{1,6}$/', $text)) {
            throw new \DomainException('Enter the number of coins on the table as a whole number, for example 12.');
        }

        $counted = (int) $text;
        $expected = $this->forDate($date);

        $differenceCoins = $expected['expected_coins'] - $counted;
        $differenceAmount = round($differenceCoins * $expected['unit_price'], 2);

        $count = SnookerCount::updateOrCreate(['business_date' => $date], [
            'expected_coins' => $expected['expected_coins'],
            'expected_amount' => $expected['expected_amount'],
            'counted_coins' => $counted,
            'difference_coins' => $differenceCoins,
            'difference_amount' => $differenceAmount,
            'counted_by' => $by->id,
            'counted_by_name' => $by->name ?? 'Unknown',
            'note' => filled($note) ? mb_substr(trim($note), 0, 255) : null,
            'counted_at' => now(),
        ]);

        ActivityLogs::create([
            'user_id' => $by->id,
            'action_type' => 'snooker_count',
            'description' => "Snooker count for {$date}: {$counted} coins counted, {$expected['expected_coins']} expected, ".$this->describe($differenceCoins, $differenceAmount),
            'entity_type' => 'snooker_count',
            'entity_id' => $count->id,
            'metadata' => json_encode(['date' => $date, 'expected' => $expected['expected_coins'], 'counted' => $counted, 'difference_coins' => $differenceCoins]),
        ]);

        return $count;
    }

    /** Plain words for a difference: positive is short, negative is over. */
    public function describe(int $differenceCoins, float $differenceAmount): string
    {
        if ($differenceCoins === 0) {
            return 'the coins tally';
        }

        $amount = 'GH₵ '.number_format(abs($differenceAmount), 2);
        $coins = abs($differenceCoins).' '.(abs($differenceCoins) === 1 ? 'coin' : 'coins');

        return $differenceCoins > 0 ? "short by {$coins} ({$amount})" : "over by {$coins} ({$amount})";
    }

    /** Coins were sold at a known price; with none given, the game's current price is used. */
    private function unitPrice(int $coins, float $amount): float
    {
        if ($coins > 0) {
            return round($amount / $coins, 2);
        }

        $game = $this->coins->games()->first();

        return $game ? (float) app(PriceService::class)->quoteNow($game)['price'] : 0.0;
    }

    /** @throws \DomainException */
    private function parseDate(Carbon|string $date): string
    {
        if ($date instanceof Carbon) {
            return $date->toDateString();
        }

        try {
            return Carbon::createFromFormat('Y-m-d', $date)->toDateString();
        } catch (\Throwable) {
            throw new \DomainException('Choose a valid business day.');
        }
    }
}
