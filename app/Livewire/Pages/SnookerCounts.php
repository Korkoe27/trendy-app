<?php

namespace App\Livewire\Pages;

use App\Models\SnookerCount;
use App\Services\CoinRequestService;
use App\Services\SnookerCountService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Snooker count. The page lists every count done so far (the day, the coins left in the board, who
 * counted). A modal takes a new count: the attendant chooses the business day and enters the coins.
 * What those coins stand for in money is shown to the admin only; it is never sent to anyone else.
 */
class SnookerCounts extends Component
{
    use WithPagination;

    /** The business day (Y-m-d) being counted. */
    public string $date = '';

    public string $counted = '';

    public string $note = '';

    public bool $showModal = false;

    /** The current business day, which the modal starts on. */
    public string $businessDay = '';

    public function mount(CoinRequestService $coins, SnookerCountService $counts): void
    {
        $this->guard($counts);

        $this->businessDay = $coins->businessDate()->toDateString();
        $this->date = $this->businessDay;
    }

    /** Only people who may save a count can open this screen. */
    private function guard(SnookerCountService $counts): void
    {
        abort_unless(Auth::user() && $counts->canCount(Auth::user()), 403);
    }

    /** Only an admin may change the values of a count that is already saved. */
    private function isAdmin(): bool
    {
        /** @var \App\Models\User|null $user */
        $user = Auth::user();

        return (bool) $user?->isAdmin();
    }

    /** Open the count form, on the current business day or (admin only) on a past day to correct its count. */
    public function openModal(?string $date = null): void
    {
        if ($date !== null && ! $this->isAdmin()) {
            abort(403);
        }

        $this->date = $date ?: $this->businessDay;
        $this->counted = '';
        $this->note = '';
        $this->resetErrorBag();
        $this->showModal = true;
    }

    public function closeModal(): void
    {
        $this->showModal = false;
        $this->resetErrorBag();
    }

    public function updatedDate(): void
    {
        $this->counted = '';
        $this->note = '';
        $this->resetErrorBag();
    }

    public function record(SnookerCountService $counts): void
    {
        $this->guard($counts);

        // A day that already has a count is final for everyone but the admin.
        if (! $this->isAdmin() && $counts->counted($this->date)) {
            $this->addError('counted', 'This day has already been counted. Only an admin can change the count.');

            return;
        }

        try {
            $counts->record(Auth::user(), $this->date, $this->counted, $this->note);
        } catch (\DomainException $e) {
            $this->addError('counted', $e->getMessage());

            return;
        }

        session()->flash('message', 'Count saved for '.Carbon::parse($this->date)->format('D j M Y').'.');
        $this->counted = '';
        $this->note = '';
        $this->showModal = false;
        $this->resetPage();
    }

    public function render(SnookerCountService $counts)
    {
        $this->guard($counts);

        $isAdmin = $this->isAdmin();

        $history = SnookerCount::query()
            ->orderByDesc('business_date')
            ->orderByDesc('id')
            ->paginate(10);

        // The money the coins stand for is worked out only for the admin, so it is not in the page for anyone else.
        $history->getCollection()->transform(fn (SnookerCount $count) => [
            'date' => $count->business_date->toDateString(),
            'coins' => (int) $count->counted_coins,
            'by' => $count->counted_by_name,
            'at' => $count->counted_at,
            'note' => $count->note,
            'amount' => $isAdmin ? $counts->countedAmount($count) : null,
        ]);

        return view('livewire.pages.snooker-counts', [
            'saved' => $this->showModal ? $counts->counted($this->date) : null,
            'history' => $history,
            'isAdmin' => $isAdmin,
        ]);
    }
}
