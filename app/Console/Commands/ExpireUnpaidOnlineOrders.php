<?php

namespace App\Console\Commands;

use App\Services\OnlineOrderService;
use Illuminate\Console\Command;

/** Cancels online orders whose mobile-money payment was not completed in time. The menu and tracking page also do this on the fly. */
class ExpireUnpaidOnlineOrders extends Command
{
    protected $signature = 'online-orders:expire';

    protected $description = 'Cancel online orders that were not paid within the payment window';

    public function handle(OnlineOrderService $online): int
    {
        $cancelled = $online->expireUnpaid();

        $this->info("Cancelled {$cancelled} unpaid online ".($cancelled === 1 ? 'order' : 'orders').'.');

        return self::SUCCESS;
    }
}
