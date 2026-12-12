<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Order {{ $order->code }}</title>
    @vite('resources/css/app.css')
    @unless (in_array($order->status, [\App\Models\Order::STATUS_CLOSED, \App\Models\Order::STATUS_CANCELLED], true))
        <meta http-equiv="refresh" content="10">
    @endunless
</head>
<body class="font-sans antialiased bg-gray-50 text-gray-900 min-h-screen">
@php
    $steps = [
        ['Payment received', $order->isPaid()],
        ['Being prepared', in_array($order->status, [\App\Models\Order::STATUS_PENDING, \App\Models\Order::STATUS_READY, \App\Models\Order::STATUS_CLOSED], true) && $order->isPaid()],
        ['Ready', in_array($order->status, [\App\Models\Order::STATUS_READY, \App\Models\Order::STATUS_CLOSED], true)],
        ['Handed over', $order->status === \App\Models\Order::STATUS_CLOSED],
    ];
@endphp

<header class="bg-white border-b border-gray-200 px-4 py-4">
    <div class="max-w-xl mx-auto">
        <p class="text-xs text-gray-500">Your order</p>
        <h1 class="text-xl font-bold" data-testid="order-code">{{ $order->code }}</h1>
    </div>
</header>

<main class="max-w-xl mx-auto px-4 py-6 space-y-6">
    @if ($order->status === \App\Models\Order::STATUS_AWAITING_PAYMENT)
        <div class="rounded-lg bg-amber-50 border border-amber-300 text-amber-900 px-4 py-3 text-sm" data-testid="awaiting-payment">
            Waiting for your MoMo payment of GH₵ {{ number_format((float) $order->total, 2) }}. Approve the prompt on your phone within {{ $minutesToPay }} {{ $minutesToPay === 1 ? 'minute' : 'minutes' }}, or this order is cancelled. This page updates on its own.
        </div>
        @if ($canPay)
            <form method="POST" action="{{ route('online.pay', ['code' => $order->code]) }}" class="space-y-2">
                @csrf
                <input type="hidden" name="t" value="{{ $token }}">
                <button class="w-full px-4 py-3 rounded-lg bg-gray-900 text-white font-semibold">Pay now</button>
                @error('pay')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
            </form>
        @endif
    @elseif ($order->status === \App\Models\Order::STATUS_CANCELLED)
        <div class="rounded-lg bg-red-50 border border-red-300 text-red-800 px-4 py-3 text-sm" data-testid="order-cancelled">
            This order was cancelled{{ $order->cancel_reason ? ': '.$order->cancel_reason : '.' }}
        </div>
    @else
        <ol class="space-y-3" data-testid="order-steps">
            @foreach ($steps as [$label, $done])
                <li class="flex items-center gap-3">
                    <span class="h-6 w-6 rounded-full flex items-center justify-center text-xs {{ $done ? 'bg-green-600 text-white' : 'bg-gray-200 text-gray-500' }}">{{ $done ? '✓' : '' }}</span>
                    <span class="{{ $done ? 'font-semibold' : 'text-gray-500' }}">{{ $label }}</span>
                </li>
            @endforeach
        </ol>
    @endif

    <section class="bg-white rounded-xl border border-gray-200 p-4 space-y-2">
        <p class="text-sm text-gray-600">{{ $order->fulfilment === 'delivery' ? 'Delivery to: '.$order->delivery_address : 'Pickup at the bar' }}</p>
        <ul class="divide-y divide-gray-100">
            @foreach ($order->items as $item)
                <li class="py-2 flex justify-between capitalize text-sm">
                    <span>{{ $item->quantity }} × {{ $item->product_name }}</span>
                    <span>GH₵ {{ number_format((float) $item->line_total, 2) }}</span>
                </li>
            @endforeach
        </ul>
        @if ((float) $order->discount_amount > 0)
            <div class="flex justify-between text-sm text-gray-600 pt-2 border-t border-gray-100">
                <span>Subtotal</span>
                <span>GH₵ {{ number_format((float) $order->subtotal, 2) }}</span>
            </div>
            <div class="flex justify-between text-sm text-emerald-700" data-testid="track-discount">
                <span>Promo {{ $order->promo_code }} ({{ rtrim(rtrim(number_format((float) $order->discount_percent, 2), '0'), '.') }}% off)</span>
                <span>− GH₵ {{ number_format((float) $order->discount_amount, 2) }}</span>
            </div>
        @endif
        <div class="flex justify-between font-bold pt-2 border-t border-gray-100">
            <span>Total</span>
            <span>GH₵ {{ number_format((float) $order->total, 2) }}</span>
        </div>
        <p class="text-xs text-gray-500">Paid by mobile money{{ $order->paid_at ? ' on '.$order->paid_at->format('j M, H:i') : '' }}.</p>
    </section>

    @if ($canReorder)
        <form method="POST" action="{{ route('online.reorder', ['code' => $order->code]) }}" class="space-y-2" data-testid="reorder-form">
            @csrf
            <input type="hidden" name="t" value="{{ $token }}">
            <button class="w-full px-4 py-3 rounded-lg bg-gray-900 text-white font-semibold">Order again</button>
            <p class="text-xs text-gray-500">Puts these items in a new order at today's prices. You can change it before you pay.</p>
            @error('reorder')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
        </form>
    @endif

    <p class="text-xs text-gray-500">Keep this page open or bookmark it. Quote {{ $order->code }} if you need help.</p>
</main>
</body>
</html>
