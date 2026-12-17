<?php

namespace App\Livewire\Pages;

use App\Services\CoinRequestService;
use App\Services\SnookerCountService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/**
 * End-of-day snooker count: the coins on the table against the coins the bar gave out. The rules live in
 * SnookerCountService; this class only checks permissions and shapes the screen.
 */
class SnookerCounts extends Component
{
    /** The business day (Y-m-d) being counted. */
    public string $date = '';

    public string $counted = '';

    public string $note = '';

    public function mount(CoinRequestService $coins): void
    {
        $this->date = $coins->businessDate()->toDateString();
    }

    public function selectDay(string $date): void
    {
        $this->date = $date;
        $this->counted = '';
        $this->note = '';
        $this->resetErrorBag();
    }

    public function record(SnookerCountService $counts): void
    {
        abort_unless(Auth::user()?->hasPermission('modify', 'coin_requests'), 403);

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
        $day = $counts->forDate($this->date);

        return view('livewire.pages.snooker-counts', [
            'day' => $day,
            'days' => $counts->recent(),
            'canCount' => Auth::user()->hasPermission('modify', 'coin_requests'),
        ]);
    }
}
