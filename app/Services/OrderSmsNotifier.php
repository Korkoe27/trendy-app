<?php

namespace App\Services;

use App\Models\Order;
use App\Sms\SmsSender;
use Illuminate\Support\Facades\Log;

/**
 * Text messages to an online customer at two points: payment received, and the order is ready.
 * A text that fails is logged and never fails the order.
 */
class OrderSmsNotifier
{
    public function __construct(private readonly SmsSender $sender) {}

    public function received(Order $order): void
    {
        $this->send($order, "Trendy: payment received for order {$order->code} (GH₵ ".number_format((float) $order->total, 2)."). We are preparing it and will text you when it is ready.");
    }

    public function ready(Order $order): void
    {
        $this->send($order, $order->fulfilment === 'delivery'
            ? "Trendy: order {$order->code} is ready and is on its way for delivery."
            : "Trendy: order {$order->code} is ready for pickup. Show this message or the order code at the bar.");
    }

    private function send(Order $order, string $message): void
    {
        try {
            $this->sender->send((string) $order->customer_phone, $message);
        } catch (\Throwable $e) {
            // The order is fine either way; staff can see the status on the tracking page.
            Log::warning('Order text not sent', ['order' => $order->code, 'error' => $e->getMessage()]);
        }
    }
}
