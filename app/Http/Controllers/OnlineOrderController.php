<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\OnlineOrderService;
use App\Services\PromoCodeService;
use App\Support\Phone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;

/** The public ordering page (no login) and the customer's tracking page. */
class OnlineOrderController extends Controller
{
    public function __construct(private readonly OnlineOrderService $online) {}

    /** The public home page: what the app does, a link to the menu, and a way to find an existing order. */
    public function welcome(): View
    {
        // The slider shows foods the customer can order right now, with their prices.
        // Food only: drinks are on the menu, but the slider is for food.
        $featured = $this->online->menu()
            ->filter(fn (array $section) => $section['food'])
            ->flatMap(fn (array $section) => $section['items'])
            ->reject(fn (array $item) => $item['sold_out'])
            ->take(8)
            ->values();

        return view('public.welcome', [
            'enabled' => $this->online->isEnabled(),
            'featured' => $featured,
            'maxLines' => (int) config('online_orders.max_lines', 30),
        ]);
    }

    /**
     * Customers find their order by its number and the phone they ordered with, then go to its tracking page.
     * A wrong number and a wrong phone get the same message, so the form cannot be used to check who has ordered.
     */
    public function find(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:20'],
            'phone' => ['required', 'string', 'max:20'],
        ], [
            'code.required' => 'Enter your order number, for example ONL-2026-12001.',
            'phone.required' => 'Enter the mobile number you ordered with.',
        ]);

        $notFound = 'We could not find an order with that number and phone.';

        $code = strtoupper(trim($data['code']));

        $phone = Phone::normalize($data['phone']);

        $order = preg_match('/^ONL-\d{4}-\d{5}$/', $code) && $phone
            ? Order::where('code', $code)
                ->where('channel', Order::CHANNEL_ONLINE)
                ->where('customer_phone', $phone)
                ->first()
            : null;

        if (! $order || ! $order->tracking_token) {
            return back()->withInput()->withErrors(['track' => $notFound]);
        }

        return redirect()->route('online.track', ['code' => $order->code, 't' => $order->tracking_token]);
    }

    public function menu(Request $request): View
    {
        // Time the form was opened: a submit that comes back instantly is a bot.
        $request->session()->put('online_form_started', now()->timestamp);

        $deviceId = $request->cookie('online_device') ?: Str::random(40);
        cookie()->queue('online_device', $deviceId, 60 * 24 * 365);

        return view('public.order', [
            'enabled' => $this->online->isEnabled(),
            'menu' => $this->online->menu(),
            'minSeconds' => (int) config('online_orders.min_form_seconds', 3),
            'maxLines' => (int) config('online_orders.max_lines', 30),
            // Set by reorder(): the items of an earlier order, put in the cart when the page opens.
            'reorder' => session('reorder', []),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        // The honeypot field is hidden from people; a filled-in value means a bot wrote the form.
        if (filled($request->input('website'))) {
            abort(422);
        }

        $started = (int) $request->session()->get('online_form_started', 0);

        if ($started === 0 || now()->timestamp - $started < (int) config('online_orders.min_form_seconds', 3)) {
            return back()->withInput()->withErrors(['order' => 'Please check your order and press the button again.']);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'phone' => ['required', 'string', 'max:20'],
            'fulfilment' => ['required', 'in:pickup,delivery'],
            'address' => ['required_if:fulfilment,delivery', 'nullable', 'string', 'max:300'],
            'notes' => ['nullable', 'string', 'max:300'],
            'promo_code' => ['nullable', 'string', 'max:30'],
            // The form sends a quantity for every menu item, most of them 0. The line limit is checked below,
            // on the items actually ordered.
            'items' => ['required', 'array'],
            'items.*' => ['nullable', 'integer', 'min:0', 'max:200'],
        ], [
            'items.required' => 'Add at least one item to your order.',
            'name.required' => 'Enter your name.',
            'phone.required' => 'Enter your mobile number.',
            'fulfilment.required' => 'Choose pickup or delivery.',
            'address.required_if' => 'Enter the address for delivery.',
        ]);

        $items = collect($validated['items'])
            ->filter(fn ($qty) => (int) $qty > 0)
            ->mapWithKeys(fn ($qty, $productId) => [(int) $productId => (int) $qty])
            ->all();

        if ($items === []) {
            return back()->withInput()->withErrors(['order' => 'Add at least one item to your order.']);
        }

        if (count($items) > (int) config('online_orders.max_lines', 30)) {
            return back()->withInput()->withErrors(['order' => 'An online order can have at most '.config('online_orders.max_lines', 30).' different items. Remove some and try again.']);
        }

        try {
            $result = $this->online->placeAndStartPayment($validated, $items, $request->ip(), $request->cookie('online_device'));
        } catch (\DomainException $e) {
            return back()->withInput()->withErrors(['order' => $e->getMessage()]);
        }

        $request->session()->forget('online_form_started');

        // Paystack's checkout page takes over from here and returns the customer to the tracking page.
        // A fully discounted order has nothing to pay, so it goes straight to the tracking page.
        return redirect()->away($result['redirect_url']);
    }

    /** What the checkout shows while a customer types a promo code. The code is checked again when the order is placed. */
    public function promo(Request $request): JsonResponse
    {
        return response()->json(app(PromoCodeService::class)->preview((string) $request->input('code', '')));
    }

    public function track(Request $request, string $code): View
    {
        $order = $this->findForToken($request, $code);

        if ($order->status === Order::STATUS_AWAITING_PAYMENT) {
            $this->online->reconcile($order);
            $order = $order->fresh();
        }

        return view('public.order-track', [
            'order' => $order->load('items'),
            'token' => (string) $request->query('t'),
            'canPay' => $order->status === Order::STATUS_AWAITING_PAYMENT,
            'minutesToPay' => $this->online->minutesToPay($order),
            'canReorder' => in_array($order->status, [Order::STATUS_CLOSED, Order::STATUS_CANCELLED], true) && $this->online->isEnabled(),
        ]);
    }

    /** Order again: put the items of an earlier order in a new cart, at today's prices. */
    public function reorder(Request $request, string $code): RedirectResponse
    {
        $order = $this->findForToken($request, $code);
        $result = $this->online->reorderable($order);

        if ($result['items'] === []) {
            return redirect()->route('online.track', ['code' => $order->code, 't' => $order->tracking_token])
                ->withErrors(['reorder' => 'None of the items from this order are available right now.']);
        }

        return redirect()->route('online.menu')->with([
            'reorder' => $result['items'],
            'reorder_skipped' => $result['skipped'],
        ]);
    }

    public function pay(Request $request, string $code): RedirectResponse
    {
        $order = $this->findForToken($request, $code);

        try {
            return redirect()->away($this->online->startPayment($order));
        } catch (\DomainException $e) {
            return back()->withErrors(['pay' => $e->getMessage()]);
        }
    }

    /** The order is only shown to someone holding its secret tracking token. Anyone else gets a 404. */
    private function findForToken(Request $request, string $code): Order
    {
        $order = Order::where('code', $code)->where('channel', Order::CHANNEL_ONLINE)->first();
        $token = (string) ($request->query('t') ?? $request->input('t', ''));

        abort_unless($order && $order->tracking_token && hash_equals($order->tracking_token, $token), 404);

        return $order;
    }
}
