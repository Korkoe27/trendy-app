<?php

namespace App\Services;

use App\Models\ActivityLogs;
use App\Models\Order;
use App\Models\PromoCode;
use App\Models\User;
use Carbon\Carbon;

/**
 * Promo codes for online orders. Only the Super Admin creates codes and sets their percentage.
 * A code is used by an order that is not cancelled, so a cancelled or unpaid-and-expired order
 * gives its use back. Checking a code at checkout happens under a row lock, so the maximum number
 * of uses cannot be passed by two customers at the same moment.
 */
class PromoCodeService
{
    /** Codes are short and typed by hand: letters, numbers and dashes. */
    public const CODE_PATTERN = '/^[A-Z0-9][A-Z0-9-]{2,19}$/';

    public function normalize(?string $code): string
    {
        return strtoupper(trim((string) $code));
    }

    /** @throws \DomainException */
    public function assertSuperAdmin(User $by): void
    {
        if (! $by->isSuperAdmin()) {
            throw new \DomainException('Only the Super Admin can manage promo codes.');
        }
    }

    /**
     * @param  array{code: string, percent: string|float|int, description?: ?string, starts_on?: ?string, ends_on?: ?string, max_uses?: ?string|int}  $data
     *
     * @throws \DomainException
     */
    public function create(User $by, array $data): PromoCode
    {
        $this->assertSuperAdmin($by);

        $code = $this->normalize($data['code'] ?? '');
        $percent = $this->percent($data['percent'] ?? null);

        if (! preg_match(self::CODE_PATTERN, $code)) {
            throw new \DomainException('A promo code uses 3 to 20 letters or numbers (dashes are allowed), for example SAVE10.');
        }

        if (PromoCode::where('code', $code)->exists()) {
            throw new \DomainException("The code {$code} already exists. Choose another.");
        }

        [$startsAt, $endsAt] = $this->window($data['starts_on'] ?? null, $data['ends_on'] ?? null);
        $maxUses = $this->maxUses($data['max_uses'] ?? null);

        $promo = PromoCode::create([
            'code' => $code,
            'percent' => $percent,
            'description' => trim((string) ($data['description'] ?? '')) ?: null,
            'is_active' => true,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'max_uses' => $maxUses,
            'created_by' => $by->id,
        ]);

        ActivityLogs::create([
            'user_id' => $by->id,
            'action_type' => 'promo_code_create',
            'description' => "Created promo code {$code} for {$percent}% off online orders",
            'entity_type' => 'promo_code',
            'entity_id' => $promo->id,
            'metadata' => json_encode(['code' => $code, 'percent' => $percent, 'max_uses' => $maxUses]),
        ]);

        return $promo;
    }

    /** @throws \DomainException */
    public function setActive(User $by, PromoCode $promo, bool $active): void
    {
        $this->assertSuperAdmin($by);

        $promo->update(['is_active' => $active]);

        ActivityLogs::create([
            'user_id' => $by->id,
            'action_type' => $active ? 'promo_code_on' : 'promo_code_off',
            'description' => ($active ? 'Switched on' : 'Switched off')." promo code {$promo->code}",
            'entity_type' => 'promo_code',
            'entity_id' => $promo->id,
            'metadata' => json_encode(['code' => $promo->code]),
        ]);
    }

    /**
     * What a customer sees while typing a code. Valid codes give the percentage; others give the
     * reason. Nothing is reserved by this check.
     *
     * @return array{valid: bool, percent: ?float, message: string}
     */
    public function preview(?string $code): array
    {
        if ($this->normalize($code) === '') {
            return ['valid' => false, 'percent' => null, 'message' => ''];
        }

        try {
            $promo = $this->assertUsable($this->find($code), Carbon::now());
        } catch (\DomainException $e) {
            return ['valid' => false, 'percent' => null, 'message' => $e->getMessage()];
        }

        return [
            'valid' => true,
            'percent' => (float) $promo->percent,
            'message' => rtrim(rtrim(number_format((float) $promo->percent, 2), '0'), '.').'% off applied to your order.',
        ];
    }

    /**
     * Find and lock the code for an order that is being placed. Call inside the transaction that
     * creates the order. @throws \DomainException
     */
    public function lockForRedemption(string $code): PromoCode
    {
        $promo = PromoCode::where('code', $this->normalize($code))->lockForUpdate()->first();

        return $this->assertUsable($promo, Carbon::now());
    }

    /** Orders that used the code and were not cancelled. */
    public function uses(PromoCode $promo): int
    {
        return Order::query()->where('promo_code_id', $promo->id)->where('status', '!=', Order::STATUS_CANCELLED)->count();
    }

    /** What the code has taken off the orders so far (not cancelled ones). */
    public function discountGiven(PromoCode $promo): float
    {
        return round((float) Order::query()->where('promo_code_id', $promo->id)->where('status', '!=', Order::STATUS_CANCELLED)->sum('discount_amount'), 2);
    }

    /** Active, Off, Not started yet, Expired or Used up, as the Super Admin sees it. */
    public function status(PromoCode $promo, ?Carbon $at = null): string
    {
        $at ??= Carbon::now();

        if (! $promo->is_active) {
            return 'Off';
        }

        if ($promo->starts_at && $at->lt($promo->starts_at)) {
            return 'Not started yet';
        }

        if ($promo->ends_at && $at->gt($promo->ends_at)) {
            return 'Expired';
        }

        if ($promo->max_uses !== null && $this->uses($promo) >= $promo->max_uses) {
            return 'Used up';
        }

        return 'Active';
    }

    private function find(?string $code): ?PromoCode
    {
        return PromoCode::where('code', $this->normalize($code))->first();
    }

    /** @throws \DomainException */
    private function assertUsable(?PromoCode $promo, Carbon $at): PromoCode
    {
        if (! $promo) {
            throw new \DomainException('That promo code does not exist. Check it and try again.');
        }

        if (! $promo->is_active) {
            throw new \DomainException('That promo code is no longer active.');
        }

        if ($promo->starts_at && $at->lt($promo->starts_at)) {
            throw new \DomainException('That promo code is not valid yet.');
        }

        if ($promo->ends_at && $at->gt($promo->ends_at)) {
            throw new \DomainException('That promo code has expired.');
        }

        if ($promo->max_uses !== null && $this->uses($promo) >= $promo->max_uses) {
            throw new \DomainException('That promo code has been used up.');
        }

        return $promo;
    }

    /** @throws \DomainException */
    private function percent(mixed $value): float
    {
        $percent = is_numeric($value) ? round((float) $value, 2) : 0.0;

        if ($percent <= 0 || $percent > 100) {
            throw new \DomainException('The discount must be more than 0% and at most 100%.');
        }

        return $percent;
    }

    /** @throws \DomainException */
    private function maxUses(mixed $value): ?int
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }

        if (! ctype_digit((string) $value) || (int) $value < 1) {
            throw new \DomainException('The number of uses must be a whole number of at least 1, or left empty for no limit.');
        }

        return (int) $value;
    }

    /**
     * Dates are inclusive: a code that starts on the 1st works from midnight on the 1st, and one
     * that ends on the 31st works until the end of the 31st.
     *
     * @return array{0: ?Carbon, 1: ?Carbon}
     *
     * @throws \DomainException
     */
    private function window(?string $startsOn, ?string $endsOn): array
    {
        $startsAt = filled($startsOn) ? Carbon::parse($startsOn)->startOfDay() : null;
        $endsAt = filled($endsOn) ? Carbon::parse($endsOn)->endOfDay() : null;

        if ($startsAt && $endsAt && $endsAt->lt($startsAt)) {
            throw new \DomainException('The end date must be on or after the start date.');
        }

        return [$startsAt, $endsAt];
    }
}
