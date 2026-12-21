<?php

namespace App\Livewire\Pages;

use App\Models\ActivityLogs;
use App\Models\Categories;
use App\Models\CoinRequest;
use App\Models\DailySales;
use App\Models\DailySalesSummary;
use App\Models\Product;
use App\Models\Stock;
use App\Services\CoinRequestService;
use App\Services\FoodSalesService;
use App\Services\OnlineSalesService;
use App\Services\PriceService;
use App\Services\SnookerCountService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

class Inventory extends Component
{
    public $showTakeInventoryModal = false;

    public $showDetailsModal = false;

    public $selectedRecord = null;

    public $currentStep = 1;

    public $salesDate;

    public $allProducts;

    public $allStocks;

    /** Categories whose products are stocked (only drinks). Everything else is never part of the end-of-day stock count. */
    public $stockedCategoryIds = [];

    // public $errors = [];
    public $dateError = null;

    public $stockErrors = [];

    private $productStockMap = [];

    public $isEditing = false;

    public $editingRecordId = null;

    public $editingOriginalRecord = null;

    public $selectedDate;

    // Form data

    public $snooker = '';

    public $cashAmount = '';

    public $momoAmount = '';

    public $foodTotal = '';

    public $hubtelAmount = '';

    public $productStocks = [];

    private $stocksCache = [];

    public function mount()
    {

        $this->selectedDate = $this->defaultRecordDate();
        $this->salesDate = $this->defaultRecordDate();

        // OPTIMIZATION: Preload ALL data in 2 queries instead of N queries
        $this->allProducts = DB::table('products')
            ->select('id', 'name', 'units_per_box', 'selling_price', 'is_active', 'category_id')
            ->where('is_active', true)
            ->get()
            ->keyBy('id');

        $this->stockedCategoryIds = Categories::stockedIds();

        $productIds = $this->allProducts->pluck('id')->toArray();

        // Get LATEST stock for each product (most recent created_at)
        $this->allStocks = DB::table('stocks as s1')
            ->select('s1.id', 's1.product_id', 's1.total_units', 's1.cost_price', 's1.cost_margin', 's1.supplier_id', 's1.total_cost', 's1.restock_date', 's1.created_at')
            ->whereIn('s1.product_id', $productIds)
            ->where('s1.total_units', '>', 0)
            ->whereRaw('s1.created_at = (SELECT MAX(s2.created_at) FROM stocks s2 WHERE s2.product_id = s1.product_id)')
            ->get()
            ->keyBy('product_id');

        // Create a fast lookup map
        foreach ($this->allStocks as $stock) {
            $this->productStockMap[$stock->product_id] = $stock->id;
        }
    }

    private const CLOSED_DAYS = [1]; // Carbon 'N': 1 = Monday (pub closed)

    /**
     * The business day the count is for by default: the day that is open now (it rolls over at
     * pricing.day_ends_at), so a bill taken today is on today's on-the-house figure. The date can be changed.
     */
    private function defaultRecordDate(): string
    {
        $date = app(PriceService::class)->businessDate()->copy();
        while (in_array((int) $date->format('N'), self::CLOSED_DAYS, true)) {
            $date = $date->subDay();
        }

        return $date->format('Y-m-d');
    }

    protected $rules = [
        'cashAmount' => 'required|numeric|min:0',
        'momoAmount' => 'required|numeric|min:0',
        'hubtelAmount' => 'required|numeric|min:0',
    ];

    public function updatedCashAmount($value)
    {
        if ($value < 0) {
            $this->cashAmount = 0;

            return;
        }
        $this->cashAmount = $value;
        $this->validateOnly('cashAmount');
    }

    public function updatedMomoAmount($value)
    {
        if ($value < 0) {
            $this->momoAmount = 0;

            return;
        }

        $this->momoAmount = $value;
        $this->validateOnly('momoAmount');
    }

    public function updatedSalesDate($value)
    {
        // Ensure sales date is not in the future
        if ($value && strtotime($value) > time()) {
            $this->salesDate = now()->format('Y-m-d');
            session()->flash('error', 'Sales date cannot be in the future');
        }
    }

    /**
     * Coins given for a sales date and the snooker money they brought in. Games have no stock; the
     * coin requests are the record, so the count never asks for a snooker amount: it is filled from
     * the coins the bar gave that day.
     *
     * @return array{coins: int, expected: float}
     */
    private function snookerCheck($date): array
    {
        $given = app(CoinRequestService::class)->givenOn($date ?: $this->defaultRecordDate());

        return ['coins' => $given['coins'], 'expected' => $given['amount']];
    }

    /**
     * What is stored on the day: the coin revenue, with its coins as the snapshot. The one exception
     * is correcting an old day recorded before coin requests existed (a typed amount and no snapshot):
     * if no coins were given that day, the amount it already had is kept instead of becoming 0.
     *
     * @return array{snooker: float, snooker_coins: ?int, snooker_expected: ?float}
     */
    private function snookerForSave($date): array
    {
        $check = $this->snookerCheck($date);
        $original = $this->isEditing ? $this->editingOriginalRecord : null;

        if ($original && $original['snooker_expected'] === null && $check['coins'] === 0) {
            return ['snooker' => (float) $original['snooker'], 'snooker_coins' => null, 'snooker_expected' => null];
        }

        return ['snooker' => $check['expected'], 'snooker_coins' => $check['coins'], 'snooker_expected' => $check['expected']];
    }

    /** What the form shows in place of a Snooker box for the chosen sales date. */
    /** The on-the-house amount for a sales date: the promo discounts on that day's online orders. */
    private function onTheHouseFor($date): float
    {
        return app(OnlineSalesService::class)->forDate($date ?: $this->defaultRecordDate())['discounts'];
    }

    /** What the form shows for On the House. It is worked out from the day's discounts, not typed in. */
    public function getOnTheHouseSummaryProperty(): float
    {
        return $this->onTheHouseFor($this->salesDate ?: null);
    }

    public function getSnookerSummaryProperty(): array
    {
        $date = $this->salesDate ?: $this->defaultRecordDate();
        $check = $this->snookerCheck($date);
        $save = $this->snookerForSave($date);

        return [
            'coins' => $check['coins'],
            'amount' => $save['snooker'],
            'recorded_earlier' => $save['snooker_expected'] === null,
            'waiting' => (int) CoinRequest::whereDate('business_date', Carbon::parse($date)->toDateString())->where('status', CoinRequest::STATUS_REQUESTED)->count(),
            // The second value: what the coins counted in the board stand for. Admin only (null for anyone else).
            'board' => $this->boardCountFor($date),
        ];
    }

    /**
     * What the snooker count of a day says: the coins counted in the board and the sales they stand for
     * (coins times the price of a coin). The count is taken after the stock count, by another attendant,
     * so it may not exist yet. Only the admin may see this, so anyone else gets null and nothing is worked out.
     *
     * @return array{counted: bool, coins?: int, amount?: float, price?: float, by?: string, at?: Carbon}|null
     */
    private function boardCountFor($date): ?array
    {
        /** @var \App\Models\User|null $user */
        $user = Auth::user();

        if (! $user?->isAdmin()) {
            return null;
        }

        $counts = app(SnookerCountService::class);
        $count = $counts->counted($date);

        if (! $count) {
            return ['counted' => false];
        }

        return [
            'counted' => true,
            'coins' => (int) $count->counted_coins,
            'amount' => $counts->countedAmount($count),
            'price' => $counts->unitPriceFor($count),
            'by' => $count->counted_by_name,
            'at' => $count->counted_at,
        ];
    }

    /**
     * The food revenue stored on the day: what the food orders for that sales date came to. The one
     * exception is correcting an old day recorded before food orders existed (a typed amount, no
     * food orders and no saved summary): it keeps the amount it already had.
     *
     * @return array{amount: float, record: bool} record = also save the day's food summary
     */
    private function foodForSave($date): array
    {
        $food = app(FoodSalesService::class);
        $date = $date ?: $this->defaultRecordDate();
        $day = $food->forDate($date);
        $original = $this->isEditing ? $this->editingOriginalRecord : null;

        if ($original && $day['orders'] === 0 && ! $food->recordedOn($date)) {
            return ['amount' => (float) $original['food_total'], 'record' => false];
        }

        return ['amount' => $day['revenue'], 'record' => true];
    }

    /** What the form shows in the Online Orders box for the chosen sales date. Read-only. */
    public function getOnlineSummaryProperty(): array
    {
        $date = $this->salesDate ?: $this->defaultRecordDate();
        $day = app(OnlineSalesService::class)->forDate($date);

        return ['amount' => $day['revenue'], 'orders' => $day['orders']];
    }

    /** What the form shows in place of a Food total box for the chosen sales date. */
    public function getFoodSummaryProperty(): array
    {
        $date = $this->salesDate ?: $this->defaultRecordDate();
        $day = app(FoodSalesService::class)->forDate($date);
        $save = $this->foodForSave($date);

        return [
            'amount' => $save['amount'],
            'orders' => $day['orders'],
            'items' => $day['items'],
            'unfinished' => $day['unfinished'],
            'breakdown' => $day['breakdown'],
            'recorded_earlier' => ! $save['record'],
            // The amount is the in-person food plus the online food; these are its two parts.
            'in_person' => $day['in_person_revenue'],
            'in_person_orders' => $day['in_person_orders'],
            'online' => $day['online_revenue'],
            'online_orders' => $day['online_orders'],
        ];
    }

    /** True for anything that is not a drink: food, games, snacks, services. They have no stock process. */
    private function isUnstocked($product): bool
    {
        return $product && ! in_array((int) ($product->category_id ?? 0), $this->stockedCategoryIds, true);
    }

    /**
     * Only drinks are counted at end of day. A new day never carries other products, even if a
     * request adds them; an old day being edited keeps the rows it already has, so editing never
     * erases history.
     */
    private function dropUnstockedStocks(): void
    {
        if ($this->isEditing) {
            return;
        }

        foreach (array_keys($this->productStocks) as $productId) {
            if ($this->isUnstocked($this->allProducts[$productId] ?? null)) {
                unset($this->productStocks[$productId]);
            }
        }
    }

    protected function validateStockInputs()
    {
        $this->dropUnstockedStocks();
        $this->stockErrors = [];
        $hasErrors = false;

        foreach ($this->productStocks as $productId => $stockData) {
            $product = $this->allProducts[$productId] ?? null;
            if (! $product) {
                continue;
            }

            $closingUnits = (float) ($stockData['closing_units'] ?? 0);

            // Check if closing units is empty
            if (! filled($stockData['closing_units'])) {
                $this->stockErrors[$productId] = 'Please enter closing stock';
                Log::debug("Closing units empty for product ID: {$productId}");
                $hasErrors = true;

                continue;
            }

            // Get opening stock based on edit mode
            if ($this->isEditing && isset($stockData['original_opening_stock'])) {
                $openingStock = $stockData['original_opening_stock'];
                Log::debug("Using original opening stock for product ID: {$productId} - Opening Stock: {$openingStock}");
            } else {
                $currentStock = $this->allStocks[$productId] ?? null;
                $openingStock = $currentStock ? $currentStock->total_units : 0;
                Log::debug("Using current stock for product ID: {$productId} - Opening Stock: {$openingStock}");
            }

            // Check if closing stock is greater than opening stock
            if ($closingUnits > $openingStock) {
                $this->stockErrors[$productId] = "Closing stock ({$closingUnits}) cannot exceed opening stock ({$openingStock})";
                Log::debug("Closing stock exceeds opening stock for product ID: {$productId}");
                $hasErrors = true;
            }
        }

        return ! $hasErrors;
    }

    public function updatedHubtelAmount($value)
    {
        $this->hubtelAmount = $value;
    }

    public function updateFoodTotal($value)
    {
        $this->foodTotal = $value;
    }

    public function openTakeInventoryModal()
    {
        $this->showTakeInventoryModal = true;
        $this->resetForm();
        $this->loadProductStocks();
    }

    public function openEditModal($recordId)
    {
        $this->isEditing = true;
        $this->editingRecordId = $recordId;
        $this->editingOriginalRecord = $this->getDailySalesRecord($recordId);

        // dd($this->editingOriginalRecord);
        if (! $this->editingOriginalRecord) {
            session()->flash('error', 'Record not found');

            return;
        }

        $this->salesDate = $this->editingOriginalRecord['date'];
        // Pre-fill form with existing data
        $this->cashAmount = $this->editingOriginalRecord['total_cash'];
        $this->momoAmount = $this->editingOriginalRecord['total_momo'];
        $this->hubtelAmount = $this->editingOriginalRecord['total_hubtel'];
        $this->foodTotal = $this->editingOriginalRecord['food_total'];
        $this->snooker = $this->editingOriginalRecord['snooker'];

        // Load existing product stocks
        $this->loadEditingProductStocks();

        $this->showTakeInventoryModal = true;
        // $this->currentStep = auth()->user()->role === 'admin' ? 1 : 4; // Start at money step for admin, stock step for others
        $this->currentStep = Auth::user() ? 1 : 2;
    }

    public function getOriginalOpeningStock($productId)
    {
        return $this->productStocks[$productId]['original_opening_stock'] ?? 0;
    }

    private function loadEditingProductStocks()
    {
        $salesDate = $this->editingOriginalRecord['date'];

        Log::debug('Loading editing product stocks for date: '.$salesDate);

        $dailySales = DB::table('daily_sales')
            ->where('sales_date', $salesDate)
            ->get()
            ->keyBy('product_id');

        $productIdsWithSales = $dailySales->pluck('product_id')->toArray();

        Log::debug('Product IDs with sales on that date: ', $productIdsWithSales);

        $products = Product::whereIn('id', $productIdsWithSales)->get();

        Log::debug('Total products to load for editing: '.$products->count());

        foreach ($products as $product) {
            $existingProduct = collect($this->editingOriginalRecord['products'])
                ->firstWhere('product_name', $product->name);

            $dailySale = $dailySales[$product->id] ?? null;
            $openingStockForDisplay = $dailySale ? $dailySale->opening_stock : 0;

            if ($existingProduct) {
                $this->productStocks[$product->id] = [
                    'closing_boxes' => '',
                    'closing_units' => (string) $existingProduct->closing_stock,
                    'product' => $product,
                    'original_opening_stock' => $openingStockForDisplay,
                ];
            } else {
                $this->productStocks[$product->id] = [
                    'closing_boxes' => '',
                    'closing_units' => '',
                    'product' => $product,
                    'original_opening_stock' => $openingStockForDisplay,
                ];
            }
        }
    }

    public function closeTakeInventoryModal()
    {
        $this->showTakeInventoryModal = false;
        $this->isEditing = false;
        $this->editingRecordId = null;
        $this->editingOriginalRecord = null;
        $this->resetForm();
    }

    public function updateInventory()
    {
        if (! $this->isEditing || ! $this->editingRecordId) {
            session()->flash('error', 'Invalid edit operation');

            return;
        }

        Log::debug('Updating inventory - Record ID: '.$this->editingRecordId);

        // Validate based on user role
        if (Auth::user()) {
            try {
                $this->validate([
                    'cashAmount' => 'required|numeric|min:0',
                    'momoAmount' => 'required|numeric|min:0',
                    'hubtelAmount' => 'required|numeric|min:0',
                ]);
            } catch (ValidationException $e) {
                Log::debug('Validation failed', $e->errors());
                throw $e;
            }
        }

        Log::debug('Product stocks before validation:', [
            'count' => count($this->productStocks),
            'sample' => array_slice($this->productStocks, 0, 2, true), // Log first 2 products
        ]);
        // Validate stock inputs
        if (! $this->validateStockInputs()) {

            Log::debug('Stock validation failed', $this->stockErrors);
            session()->flash('error', 'Please correct the stock errors before updating.');

            return;
        }

        Log::debug('Validated stock inputs successfully');

        DB::transaction(function () {
            $summary = DailySalesSummary::find($this->editingRecordId);

            if (! $summary) {
                throw new \Exception('Summary record not found');
            }

            $salesDate = $this->salesDate ?? $summary->sales_date;

            Log::debug('Editing sales for date: '.$salesDate);

            // Get all existing daily_sales records for this date BEFORE deletion
            $existingDailySales = DB::table('daily_sales')
                ->where('sales_date', $salesDate)
                ->get()
                ->keyBy('product_id');

            // Delete old daily_sales records for this date
            DailySales::where('sales_date', $salesDate)->delete();

            $drinksTotal = 0;
            $totalItemsSold = 0;
            $totalProfit = 0;
            $mostSoldProductId = null;
            $maxUnitsSold = 0;

            $salesRows = [];
            $newStockRows = [];
            $stockIdsToKeep = []; // Track which stock IDs should be preserved

            $prices = app(PriceService::class);

            foreach ($this->productStocks as $productId => $stockData) {
                if (! filled($stockData['closing_units'])) {
                    continue;
                }

                $product = $this->allProducts[$productId] ?? null;

                if (! $product) {
                    Log::warning("Product not found: $productId");

                    continue;
                }

                $closingUnits = (float) ($stockData['closing_units'] ?? 0);

                // Get the ORIGINAL opening stock from the existing record
                $openingStock = $stockData['original_opening_stock'] ?? 0;

                Log::debug("Product $product->name - Opening: $openingStock, Closing: $closingUnits");

                if ($closingUnits > $openingStock) {
                    throw new \Exception("Closing stock for $product->name cannot exceed opening stock.");
                }

                $openingBoxes = $product->units_per_box > 0
                    ? floor($openingStock / $product->units_per_box)
                    : 0;

                $closingBoxes = $product->units_per_box > 0
                    ? floor($closingUnits / $product->units_per_box)
                    : 0;

                // Calculate units sold
                $unitsSold = max(0, $openingStock - $closingUnits);

                // Revenue and profit use the price on the day (VIP price on a price day); stock margins keep the normal price.
                $basePrice = $product->selling_price ?? 0;
                $sellingPrice = $prices->priceOn((int) $productId, $basePrice, $salesDate);
                $productRevenue = $unitsSold * $sellingPrice;

                // Get the stock entry that was used for the ORIGINAL sale
                $existingSale = $existingDailySales[$productId] ?? null;
                $originalStockId = $existingSale ? $existingSale->stock_id : null;

                // Get cost margin from the ORIGINAL stock used
                $originalStock = $originalStockId
                    ? DB::table('stocks')->find($originalStockId)
                    : null;

                $costMargin = $originalStock ? $originalStock->cost_margin : 0;
                $costPrice = $originalStock ? $originalStock->cost_price : 0;
                // Profit per unit follows the price charged that day: the stock's margin plus any VIP price change.
                $priceChange = $originalStock ? $sellingPrice - $basePrice : 0;
                $unitProfit = $unitsSold * ($costMargin + $priceChange);

                Log::debug("Product $product->name - Units Sold: $unitsSold, Profit: $unitProfit");

                $drinksTotal += $productRevenue;
                $totalItemsSold += $unitsSold;
                $totalProfit += $unitProfit;

                if ($unitsSold > $maxUnitsSold) {
                    $maxUnitsSold = $unitsSold;
                    $mostSoldProductId = $productId;
                }

                // Check if we need to create a NEW stock entry or reuse existing
                // We need a new stock ONLY if the closing units changed
                $stockIdToUse = $originalStockId;

                // Only update stock if the original inventory stock record is STILL the latest
                // one for this product (i.e. no restock or later inventory has happened since)
                $newerStockExists = $originalStock
                    ? DB::table('stocks')
                        ->where('product_id', $productId)
                        ->where('created_at', '>', $originalStock->created_at)
                        ->exists()
                    : false;

                if (! $newerStockExists) {
                    // Safe to update: this is still the current stock, correct it
                    if ($originalStock && $originalStock->total_units != $closingUnits) {
                        // Update the existing stock record in place — no new row needed,
                        // we just fix the value that was wrong
                        DB::table('stocks')
                            ->where('id', $originalStock->id)
                            ->update([
                                'total_units' => $closingUnits,
                                'cost_margin' => $basePrice - ($originalStock->cost_price ?? 0),
                                'notes' => 'Corrected via inventory edit - '.$salesDate,
                                'updated_at' => now(),
                            ]);

                        // Keep the ledger in sync: replace (not add to) the correction for this
                        // stock row each time it's edited, relative to its original recorded
                        // delta, so re-editing the same record stays idempotent.
                        $originalMovementDelta = (float) DB::table('stock_movements')
                            ->where('reference_type', 'stock')
                            ->where('reference_id', $originalStock->id)
                            ->sum('quantity_delta');

                        $correctedDelta = ($closingUnits - $openingStock) - $originalMovementDelta;

                        $existingCorrection = DB::table('stock_movements')
                            ->where('reference_type', 'stock_correction')
                            ->where('reference_id', $originalStock->id)
                            ->first();

                        $correctionPayload = [
                            'product_id' => $productId,
                            'type' => 'correction',
                            'quantity_delta' => $correctedDelta,
                            'occurred_at' => Carbon::parse($salesDate),
                            'metadata' => json_encode([
                                'corrected_closing' => $closingUnits,
                                'original_opening' => $openingStock,
                                'edited_by' => Auth::id(),
                            ]),
                            'created_by' => Auth::id(),
                            'updated_at' => now(),
                        ];

                        if ($existingCorrection) {
                            DB::table('stock_movements')
                                ->where('id', $existingCorrection->id)
                                ->update($correctionPayload);
                        } else {
                            DB::table('stock_movements')->insert($correctionPayload + [
                                'reference_type' => 'stock_correction',
                                'reference_id' => $originalStock->id,
                                'created_at' => now(),
                            ]);
                        }
                    } elseif (! $originalStock) {
                        // Original sale had no stock record at all — create one
                        $newStockRows[] = [
                            'product_id' => $productId,
                            'total_units' => $closingUnits,
                            'supplier_id' => null,
                            'total_cost' => 0,
                            'cost_price' => 0,
                            'cost_margin' => $basePrice,
                            'free_units' => 0,
                            'notes' => 'Created via inventory edit - '.$salesDate,
                            'restock_date' => null,
                            'occurred_at' => Carbon::parse($salesDate),
                            'metadata' => json_encode([
                                'source' => 'inventory_edit',
                                'sales_date' => $salesDate,
                                'opening_stock' => $openingStock,
                                'created_by' => Auth::id(),
                            ]),
                            'created_at' => now(),
                            'updated_at' => now(),
                        ];
                        $stockIdToUse = null;
                    }
                    // else: stock unchanged, keep $stockIdToUse = $originalStockId
                } else {
                    // Newer stock exists — do not touch stocks table, only fix sales numbers
                    Log::debug("Skipping stock update for product $productId — newer stock exists after $salesDate");
                }

                $salesRows[$productId] = [
                    'product_id' => $productId,
                    'stock_id' => $stockIdToUse,
                    'sales_date' => $salesDate,
                    'opening_stock' => $openingStock,
                    'closing_stock' => $closingUnits,
                    'opening_boxes' => $openingBoxes,
                    'closing_boxes' => $closingBoxes,
                    'total_amount' => $productRevenue,
                    'unit_profit' => $unitProfit,
                    'metadata' => json_encode([
                        'edited_by' => Auth::id(),
                        'selling_price' => $sellingPrice,
                        'cost_margin' => $costMargin,
                        'is_edited' => true,
                    ]),
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }

            // Insert new stock entries if needed
            if (! empty($newStockRows)) {
                DB::table('stocks')->insert($newStockRows);
                Log::info('Created new stock entries', ['count' => count($newStockRows)]);

                // Get newly created stock IDs
                $newStockIds = DB::table('stocks')
                    ->whereIn('product_id', array_column($newStockRows, 'product_id'))
                    ->where('created_at', '>=', now()->subSeconds(5))
                    ->orderBy('created_at', 'desc')
                    ->get()
                    ->keyBy('product_id');

                // Update sales rows with new stock IDs
                foreach ($salesRows as $productId => &$salesRow) {
                    if ($salesRow['stock_id'] === null) {
                        $newStock = $newStockIds[$productId] ?? null;
                        $salesRow['stock_id'] = $newStock ? $newStock->id : null;
                    }
                }
                unset($salesRow);

                // Record the ledger movement for each newly created stock row.
                $editMovementRows = [];
                foreach ($newStockRows as $stockRow) {
                    $insertedStock = $newStockIds[$stockRow['product_id']] ?? null;

                    if (! $insertedStock) {
                        continue;
                    }

                    $stockMetadata = json_decode($stockRow['metadata'], true) ?? [];
                    $delta = (float) $stockRow['total_units'] - (float) ($stockMetadata['opening_stock'] ?? 0);

                    $editMovementRows[] = [
                        'product_id' => $stockRow['product_id'],
                        'type' => 'edit',
                        'quantity_delta' => $delta,
                        'reference_type' => 'stock',
                        'reference_id' => $insertedStock->id,
                        'occurred_at' => $stockRow['occurred_at'],
                        'metadata' => json_encode([
                            'opening_stock' => $stockMetadata['opening_stock'] ?? null,
                            'closing_stock' => $stockRow['total_units'],
                            'edited_by' => Auth::id(),
                        ]),
                        'created_by' => Auth::id(),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                }

                if (! empty($editMovementRows)) {
                    DB::table('stock_movements')->insert($editMovementRows);
                }
            }

            if (! empty($salesRows)) {
                DB::table('daily_sales')->insert(array_values($salesRows));
                Log::debug('Inserted updated sales records', ['count' => count($salesRows)]);
            }
            // total_money is the revenue the app records: cash, momo and Hubtel counted at the bar, plus the online sales.
            $online = (float) app(OnlineSalesService::class)->forDate($salesDate)['revenue'];
            $totalMoney = $this->cashAmount + $this->momoAmount + $this->hubtelAmount + $online;

            Log::info('Total money calculated: '.$totalMoney);

            // Update summary with correct calculations
            $updateData = [
                'drinks_total' => $drinksTotal,
                'items_sold' => $totalItemsSold,
                'total_profit' => $totalProfit,
                'total_cash' => (float) $this->cashAmount,
                'total_momo' => (float) $this->momoAmount,
                'total_hubtel' => (float) $this->hubtelAmount,
                'total_online' => $online,
                'food_total' => $this->foodForSave($salesDate)['amount'],
                ...$this->snookerForSave($salesDate),
                'on_the_house' => $this->onTheHouseFor($salesDate),
                'total_money' => $totalMoney,
                'sales_date' => $salesDate, // Update date if changed
            ];

            if ($mostSoldProductId) {
                $updateData['product_id'] = $mostSoldProductId;
            }

            $summary->update($updateData);

            if ($this->foodForSave($salesDate)['record']) {
                app(FoodSalesService::class)->record($salesDate, Auth::user());
            }

            Log::info('Summary updated', $updateData);

            ActivityLogs::create([
                'user_id' => Auth::id(),
                'action_type' => 'daily_sales_edit',
                'description' => 'Daily Sales record edited for '.$salesDate,
                'entity_type' => 'inventory',
                'entity_id' => $this->editingRecordId,
                'metadata' => json_encode([
                    'updated_fields' => array_keys($updateData),
                    'drink_sales' => $drinksTotal,
                    'items_sold' => $totalItemsSold,
                    'total_profit' => $totalProfit,
                ]),
            ]);
        });

        $this->closeTakeInventoryModal();
        session()->flash('success', 'Sales record updated successfully!');
    }

    public function resetForm()
    {
        $this->currentStep = 1;
        $this->salesDate = $this->defaultRecordDate();
        $this->productStocks = [];
    }

    public function resetAllFormData()
    {
        $this->currentStep = 1;
        $this->cashAmount = '';
        $this->momoAmount = '';
        $this->hubtelAmount = '';
        $this->foodTotal = '';
        $this->productStocks = [];
    }

    public function loadProductStocks()
    {
        foreach ($this->allStocks as $stock) {
            $product = $this->allProducts[$stock->product_id] ?? null;

            Log::debug('Loading stock for product ID '.$stock->product_id.': '.($product ? $product->name : 'not found'));
            if (! $product || $stock->total_units <= 0 || $this->isUnstocked($product)) {
                continue;
            }

            $this->productStocks[$stock->product_id] = [
                'closing_boxes' => '',
                'closing_units' => '',
                'product' => $stock,  // Stock object
                'stock' => $product,  // Product object
            ];
        }
    }

    public function nextStep()
    {
        if ($this->currentStep == 1) {
            // Validate money inputs
            $this->validate([
                'cashAmount' => 'required|numeric|min:0',
                'momoAmount' => 'required|numeric|min:0',
                'hubtelAmount' => 'required|numeric|min:0',
            ]);
        }

        $this->currentStep++;
    }

    public function previousStep()
    {
        $this->currentStep--;
    }

    public function calculateTotalUnits($productId)
    {
        $stock = $this->productStocks[$productId] ?? null;

        if (! $stock) {
            return 0;
        }

        $product = $this->allProducts[$productId] ?? null;
        if (! $product) {
            return 0;
        }

        $boxes = (int) ($stock['closing_boxes'] ?? 0);
        $units = (int) ($stock['closing_units'] ?? 0);
        $unitsPerBox = $product->units_per_box ?? 1;

        return $boxes * $unitsPerBox + $units;
    }

    public function calculateExpectedRevenue($productId)
    {
        $entry = $this->productStocks[$productId] ?? null;
        if (! $entry) {
            return 0;
        }

        $product = $this->allProducts[$productId] ?? null;
        $stock = $this->allStocks[$productId] ?? null;

        if (! $product || ! $stock) {
            return 0;
        }

        if ($this->isEditing && isset($entry['original_opening_stock'])) {
            $openingStock = $entry['original_opening_stock'];
        } else {
            $stock = $this->allStocks[$productId] ?? null;
            if (! $stock) {
                return 0;
            }
            $openingStock = $stock->total_units;
        }

        // $openingStock = $stock->total_units;
        $closingStock = $this->calculateTotalUnits($productId);

        $unitsSold = max(0, $openingStock - $closingStock);

        // The price on the day being recorded: the VIP price if a price day covers it.
        $sellingPrice = app(PriceService::class)->priceOn((int) $productId, $product->selling_price ?? 0, $this->salesDate ?: now()->format('Y-m-d'));

        return $unitsSold * $sellingPrice;
    }

    public function submitInventory()
    {
        Log::debug('submitting inventory');
        $this->dateError = null;
        $this->stockErrors = [];

        $this->validate([
            'cashAmount' => 'required|numeric|min:0',
            'momoAmount' => 'required|numeric|min:0',
            'hubtelAmount' => 'required|numeric|min:0',
        ]);

        Log::debug('validated');

        $this->actuallySubmitInventory();
    }

    public function actuallySubmitInventory()
    {
        $this->dropUnstockedStocks();

        $recordDate = $this->salesDate ?: now()->format('Y-m-d');

        Log::debug('fetched record date: '.$recordDate);

        // Check for existing record using DB facade
        $existingRecord = DB::table('daily_sales_summaries')
            ->where('sales_date', $recordDate)
            ->exists();

        Log::debug('existing record: '.$existingRecord);

        if ($existingRecord) {
            session()->flash('error', 'A sales record already exists for '.Carbon::parse($this->salesDate)->format('M j, Y').'. Please edit the existing record instead.');

            return;
        }

        if (! $this->validateStockInputs()) {
            session()->flash('error', 'Please correct the stock errors below before submitting.');

            return;
        }

        DB::transaction(function () {
            $recordDate = $this->salesDate ?: now()->format('Y-m-d');
            $drinksTotal = 0;
            $totalItemsSold = 0;
            $totalProfit = 0;
            $mostSoldProductId = null;
            $maxUnitsSold = 0;

            $productIds = array_keys($this->productStocks);
            $products = Product::select('id', 'units_per_box', 'selling_price')
                ->whereIn('id', $productIds)
                ->get()
                ->keyBy('id');

            Log::debug('Retrieved Products: '.$products);

            $stocks = Stock::whereIn('product_id', $productIds)
                ->where('total_units', '>', 0)
                ->get()->keyBy('product_id');

            $salesRows = [];
            $newStockRows = [];
            $stockUpdates = [];

            $prices = app(PriceService::class);

            foreach ($this->productStocks as $productId => $stockData) {
                if (! filled($stockData['closing_units'])) {
                    continue;
                }

                $product = $this->allProducts[$productId] ?? null;
                $currentStock = $this->allStocks[$productId] ?? null;

                Log::debug('log current stock for product', [
                    'currentStock' => $currentStock,
                    'product' => $product,
                ]);

                Log::debug('Current stock for product '.$productId.': '.($currentStock ? $currentStock->total_units : 'not found'));

                if (! $currentStock || ! $product) {
                    continue;
                }

                $closingBoxes = (float) ($stockData['closing_boxes'] ?? 0);
                $closingUnits = (float) ($stockData['closing_units'] ?? 0);

                Log::debug('Processing product ID: '.$productId);
                Log::debug('Closing Units: '.$closingUnits);

                $openingStock = $currentStock->total_units;

                if ($closingUnits > $openingStock) {
                    throw new \Exception('Closing stock for product '.$product->name.' cannot be greater than opening stock.');
                }

                $openingBoxes = $product->units_per_box > 0 ?
                    floor($openingStock / $product->units_per_box) : 0;

                $unitsSold = max(0, $openingStock - $closingUnits);

                Log::debug('Units Sold: '.$unitsSold);
                // Revenue and profit use the price on the day (VIP price on a price day); stock margins keep the normal price.
                $basePrice = $product->selling_price ?? 0;
                $sellingPrice = $prices->priceOn((int) $productId, $basePrice, $recordDate);
                $productRevenue = $unitsSold * $sellingPrice;

                // Profit per unit follows the price charged that day: the stock's margin plus any VIP price change.
                $unitProfit = $unitsSold * ($currentStock->cost_margin + ($sellingPrice - $basePrice));

                Log::debug('Stock Cost Margin: '.$currentStock->cost_margin);
                Log::debug('unitProfit: '.$unitProfit);

                $drinksTotal += $productRevenue;
                $totalItemsSold += $unitsSold;
                $totalProfit += $unitProfit;

                if ($unitsSold > $maxUnitsSold) {
                    $maxUnitsSold = $unitsSold;
                    $mostSoldProductId = $productId;
                }

                Log::info('calculated sales');

                // Replace the existing $newStockRows[] assignment with:
                $salesRows[$productId] = [
                    'product_id' => $productId,
                    'stock_id' => $currentStock->id ?? null,  // will be overwritten after stock insert
                    'sales_date' => $recordDate,                 // $recordDate not $salesDate
                    'opening_stock' => $openingStock,
                    'closing_stock' => $closingUnits,
                    'opening_boxes' => $openingBoxes,
                    'closing_boxes' => $closingBoxes,
                    'total_amount' => $productRevenue,
                    'unit_profit' => $unitProfit,
                    'metadata' => json_encode([
                        'selling_price' => $sellingPrice,
                        'cost_margin' => $currentStock->cost_margin,
                    ]),
                    'created_at' => now(),
                    'updated_at' => now(),
                ];

                $newStockRows[] = [
                    'product_id' => $productId,
                    'total_units' => $closingUnits,
                    'supplier_id' => $currentStock->supplier_id,
                    'total_cost' => $currentStock->total_cost,
                    'cost_price' => $currentStock->cost_price,
                    'cost_margin' => $basePrice - ($currentStock->cost_price),
                    'free_units' => 0,
                    'notes' => 'End of day inventory - '.$recordDate,
                    'restock_date' => $currentStock->restock_date,
                    'occurred_at' => Carbon::parse($recordDate),
                    'metadata' => json_encode([
                        'source' => 'daily_inventory',
                        'previous_stock_date' => $currentStock->created_at,
                        'opening_stock' => $openingStock,
                        'units_sold' => $unitsSold,
                        'created_by' => Auth::id(),
                    ]),
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
                // log the entire array
                Log::debug('Prepared sales row for product '.$productId, $salesRows);

                Log::debug('checked new sales for product: '.$productId);
            }
            Log::debug('prepared all sales rows');

            // 1. Insert closing-stock records and link their IDs back to salesRows
            if (! empty($newStockRows)) {
                DB::table('stocks')->insert($newStockRows);

                $insertedStocks = DB::table('stocks')
                    ->whereIn('product_id', array_column($newStockRows, 'product_id'))
                    ->where('created_at', '>=', now()->subSeconds(5))
                    ->orderBy('created_at', 'desc')
                    ->get()
                    ->keyBy('product_id');

                foreach ($salesRows as $productId => &$row) {
                    if (isset($insertedStocks[$productId])) {
                        $row['stock_id'] = $insertedStocks[$productId]->id;
                    }
                }
                unset($row);

                // Record the corresponding ledger movement for each closing-stock row.
                $movementRows = [];
                foreach ($newStockRows as $stockRow) {
                    $insertedStock = $insertedStocks[$stockRow['product_id']] ?? null;

                    if (! $insertedStock) {
                        continue;
                    }

                    $stockMetadata = json_decode($stockRow['metadata'], true) ?? [];
                    $delta = (float) $stockRow['total_units'] - (float) ($stockMetadata['opening_stock'] ?? 0);

                    $movementRows[] = [
                        'product_id' => $stockRow['product_id'],
                        'type' => 'inventory',
                        'quantity_delta' => $delta,
                        'reference_type' => 'stock',
                        'reference_id' => $insertedStock->id,
                        'occurred_at' => $stockRow['occurred_at'],
                        'metadata' => json_encode([
                            'units_sold' => $stockMetadata['units_sold'] ?? null,
                            'opening_stock' => $stockMetadata['opening_stock'] ?? null,
                            'closing_stock' => $stockRow['total_units'],
                        ]),
                        'created_by' => Auth::id(),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                }

                if (! empty($movementRows)) {
                    DB::table('stock_movements')->insert($movementRows);
                }
            }

            // 2. Insert daily sales — ONCE
            if (! empty($salesRows)) {
                DB::table('daily_sales')->insert(array_values($salesRows));
                Log::debug('Submitted new sales', ['count' => count($salesRows)]);
            }

            Log::debug('updated all stocks');

            if ($mostSoldProductId && $drinksTotal > 0) {
                // Online orders are paid through Paystack, so they are not in the cash, momo or Hubtel counted at the bar.
                $online = (float) app(OnlineSalesService::class)->forDate($recordDate)['revenue'];

                // Replace the DB::table('daily_sales_summaries')->insert with:
                DB::table('daily_sales_summaries')->insert([
                    'drinks_total' => $drinksTotal,
                    // The revenue the app records: what was counted at the bar plus the online sales.
                    'total_money' => $this->cashAmount + $this->momoAmount + $this->hubtelAmount + $online,
                    'items_sold' => $totalItemsSold,
                    'total_profit' => $totalProfit,
                    'sales_date' => $recordDate,
                    'total_cash' => (float) $this->cashAmount,
                    'total_momo' => (float) $this->momoAmount,
                    'total_hubtel' => (float) $this->hubtelAmount,
                    'total_online' => $online,
                    'food_total' => $this->foodForSave($recordDate)['amount'], // food orders for the day, online ones included
                    'on_the_house' => $this->onTheHouseFor($recordDate), // discounted amounts from the promo codes used
                    ...$this->snookerForSave($recordDate),
                    'product_id' => $mostSoldProductId,
                    'metadata' => json_encode([
                        'recorded_by' => Auth::id(),
                        'products_count' => count($salesRows),
                    ]),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                if ($this->foodForSave($recordDate)['record']) {
                    app(FoodSalesService::class)->record($recordDate, Auth::user());
                }

                DB::table('activity_logs')->insert([
                    'user_id' => Auth::id(),
                    'action_type' => 'daily_sales',
                    'description' => 'Daily Sales recorded for '.$recordDate,
                    'entity_type' => 'inventory',
                    'entity_id' => 'inventory',
                    'metadata' => json_encode([
                        'drinks_total' => $drinksTotal,
                        'items_sold' => $totalItemsSold,
                        'total_profit' => $totalProfit,
                    ]),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            Log::debug('created summary record');
        });

        $this->closeTakeInventoryModal();
        session()->flash('success', 'Inventory recorded successfully!');
    }

    public function openDetailsModal($recordId)
    {
        $this->selectedRecord = $this->getDailySalesRecord($recordId);
        $this->showDetailsModal = true;
    }

    public function closeDetailsModal()
    {
        $this->showDetailsModal = false;
        $this->selectedRecord = null;
        $this->resetAllFormData();
    }

    public function getDailySalesRecords()
    {
        $records = DB::table('daily_sales_summaries')
            ->select(
                'sales_date as date',
                'total_cash',
                'total_momo',
                'total_hubtel',
                'total_online',
                'snooker',
                'snooker_expected',
                'drinks_total',
                'food_total',
                'on_the_house',
                'total_money',
                'items_sold as total_products',
                'id as first_id'
            )
            ->orderBy('sales_date', 'desc')
            ->paginate(15);

        // Each day's food holds its online food; show how much of it that was beneath the total.
        $onlineFood = app(FoodSalesService::class)->onlineRevenueByDay($records->pluck('date')->all());

        // The snooker count of each day (what its coins stand for) is worked out for the admin only.
        $snooker = app(SnookerCountService::class);
        /** @var \App\Models\User|null $authUser */
        $authUser = Auth::user();
        $boardCounts = $authUser?->isAdmin() ? $snooker->countsOn($records->pluck('date')->all()) : collect();

        $records->getCollection()->each(function ($record) use ($onlineFood, $boardCounts, $snooker) {
            $day = Carbon::parse($record->date)->toDateString();

            $record->food_online = min((float) $record->food_total, $onlineFood[$day] ?? 0.0);
            $record->food_in_person = (float) $record->food_total - $record->food_online;

            $count = $boardCounts->get($day);
            $record->board_amount = $count ? $snooker->countedAmount($count) : null;
        });

        return $records;
    }

    public function getDailySalesRecord($recordId)
    {
        $summary = DB::table('daily_sales_summaries')
            ->where('id', $recordId)
            ->first();

        if (! $summary) {
            return null;
        }

        $targetDate = $summary->sales_date;

        // Single query with all joins
        $dailySales = DB::table('daily_sales as ds')
            ->join('products as p', 'ds.product_id', '=', 'p.id')
            ->leftJoin('categories as c', 'p.category_id', '=', 'c.id')
            ->select(
                'p.name as product_name',
                'c.name as category',
                'ds.opening_stock',
                'ds.closing_stock',
                'ds.opening_boxes',
                'ds.closing_boxes',
                'ds.total_amount',
                DB::raw('(ds.opening_stock - ds.closing_stock) as units_sold'),
                DB::raw('(ds.opening_boxes - ds.closing_boxes) as boxes_sold'),
                'ds.total_amount as revenue'
            )
            ->where('ds.sales_date', $targetDate)
            ->get();

        // The day's food is its in-person orders plus its online orders. A day recorded by hand before
        // food orders existed has no online part.
        $foodOnline = min((float) $summary->food_total, app(FoodSalesService::class)->forDate($targetDate)['online_revenue']);

        return [
            'id' => $recordId,
            'date' => $targetDate,
            'total_cash' => $summary->total_cash,
            'total_momo' => $summary->total_momo,
            'total_hubtel' => $summary->total_hubtel,
            'total_online' => $summary->total_online,
            'drinks_total' => $summary->drinks_total,
            'snooker' => $summary->snooker,
            'snooker_expected' => $summary->snooker_expected,
            'total_money' => $summary->total_money,
            'on_the_house' => $summary->on_the_house,
            'food_total' => $summary->food_total,
            'snooker_board' => $this->boardCountFor($targetDate),
            'food_online' => $foodOnline,
            'food_in_person' => (float) $summary->food_total - $foodOnline,
            'total_profit' => $summary->total_profit,
            'products' => $dailySales,
        ];
    }

    public function render()
    {
        $dailySalesRecords = $this->getDailySalesRecords();

        // Use cached products instead of querying again
        $products = collect($this->allProducts->values())
            ->filter(function ($product) {
                $stock = $this->allStocks[$product->id] ?? null;

                // Only drinks are listed for a new count; a day being edited keeps the rows it already has.
                if ($this->isUnstocked($product) && ! ($this->isEditing && isset($this->productStocks[$product->id]))) {
                    return false;
                }

                return $stock && $stock->total_units > 0;
            })
            ->map(function ($product) {
                $stock = $this->allStocks[$product->id];
                // Convert stdClass to object with stocks property for Blade compatibility
                $product->stocks = $stock;

                return $product;
            });

        return view('livewire.pages.inventory', [
            'dailySalesRecords' => $dailySalesRecords,
            'products' => $products,
        ]);
    }
}
