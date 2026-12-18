<?php

namespace App\Livewire\Pages;

use App\Services\CoinRequestService;
use App\Services\SnookerCountService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/**
 * End-of-day snooker count. The person counting chooses the business day and enters the coins left on
 * the table. Expected coins are never shown here; the rules live in SnookerCountService.
 */
class SnookerCounts extends Component
{
    /** The business day (Y-m-d) being counted. */
    public string $date = '';

    public string $counted = '';

    public string $note = '';

    public function mount(CoinRequestService $coins, SnookerCountService $counts): void
    {
        $this->guard($counts);

        $this->date = $coins->businessDate()->toDateString();
    }

    /** Only people who may save a count can open this screen. */
    private function guard(SnookerCountService $counts): void
    {
        abort_unless(Auth::user() && $counts->canCount(Auth::user()), 403);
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

        try {
            $counts->record(Auth::user(), $this->date, $this->counted, $this->note);
        } catch (\DomainException $e) {
            $this->addError('counted', $e->getMessage());

            return;
        }

        session()->flash('message', 'Count saved for '.Carbon::parse($this->date)->format('D j M Y').'.');
        $this->counted = '';
        $this->note = '';
    }

    public function render(SnookerCountService $counts)
    {
        $this->guard($counts);

        return view('livewire.pages.snooker-counts', [
            'saved' => $counts->counted($this->date),
        ]);
    }
}
