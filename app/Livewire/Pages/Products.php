<?php

namespace App\Livewire\Pages;

use App\Models\ActivityLogs;
use App\Models\Categories;
use App\Models\PriceEvent;
use App\Models\Product;
use App\Models\Stock;
use App\Services\PriceService;
use App\Support\SessionClock;
use Carbon\Carbon;
use Illuminate\Support\Facades\{Auth,Log,Storage};
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithoutUrlPagination;
use Livewire\WithPagination;

class Products extends Component
{
    use WithFileUploads,WithoutUrlPagination, WithPagination;

    public $product = null;          // currently viewed product

    public $showModal = false;       // single flag for modal

    public $searchTerm = '';

    public $showCreateModal = false;

    public $newProducts = [];

    public $importFile;

    public bool $showImportModal = false;

    public $showExportModal = false;

    public $productId;

    public $name = '';

    public $category_id = '';

    public $barcode = '';

    public $selling_price = '';

    public $units_per_box = '';

    public $stock_limit = '';

    /** Coins per day for a game product (snooker); not used for anything else. */
    public $daily_coins = '';

    public $is_active = true;

    /** Optional menu picture, uploaded from the edit form. */
    public $image;

    public $editModal = false;

    public $selectedCategory = 'all';

    public $stockHistory = [];

    // VIP list and VIP price days
    public bool $vipOnly = false;

    public bool $showVipModal = false;

    public string $vipName = '';

    /** Calendar moments as Y-m-d\TH:i (the browser's datetime-local value). */
    public string $vipStart = '';

    public string $vipEnd = '';

    /** The price day being changed, or null for a new one. */
    public ?int $vipEditingId = null;

    /** A running price day keeps its start; only its end, name and prices can change. */
    public bool $vipStartLocked = false;

    /** @var array<int, string> product id => custom price typed in the form */
    public array $customPrices = [];

    protected $listeners = ['editProduct'];

    protected $queryString = ['searchTerm', 'selectedCategory'];

    protected function rules()
    {
        return [
            'newProducts.*.name' => 'required|string|max:255',
            'newProducts.*.category_id' => 'required|exists:categories,id',
            'newProducts.*.sku' => 'nullable|string|max:255',
            'newProducts.*.barcode' => 'nullable|string|max:255',
            'newProducts.*.stock_limit' => 'nullable|integer|min:0',
            'newProducts.*.daily_coins' => 'nullable|integer|min:1|max:100000',
            'newProducts.*.selling_price' => 'required|numeric|min:0',
            'newProducts.*.units_per_box' => 'nullable|numeric|min:0',
        ];
    }

    protected array $messages = [
        'newProducts.*.name.required' => 'Product name is required',
        'newProducts.*.name.unique' => 'Product name must be unique',
        'newProducts.*.category_id.required' => 'Category selection is required',
        'newProducts.*.category_id.exists' => 'Selected category does not exist',
        'newProducts.*.sku.unique' => 'SKU must be unique',
        'newProducts.*.barcode.unique' => 'Barcode must be unique',
        'newProducts.*.selling_price.required' => 'Selling price is required',
        'newProducts.*.selling_price.numeric' => 'Selling price must be a valid number',
        'newProducts.*.units_per_box.numeric' => 'Units per box must be a valid number',
    ];

    public $exportFilters = [
        'category_id' => 'all',
        'price_min' => '',
        'price_max' => '',
        'stock_status' => 'all',
        'is_active' => 'all',
    ];

    // Add these methods to your Products class

    public function showCreateProductModal()
    {
        $this->showCreateModal = true;
        $this->resetNewProductForm();
    }

    public function resetProductForm()
    {
        $this->newProducts = [[
            'name' => '',
            'category_id' => '',
            'sku' => '',
            'barcode' => '',
            'stock_limit' => '',
            'daily_coins' => '',
            'selling_price' => '',
            'units_per_box' => '',
        ]];

        $this->resetErrorBag();
    }

    public function closeCreateModal()
    {
        $this->showCreateModal = false;
        $this->resetNewProductForm();
    }

    public function resetNewProductForm()
    {
        $this->newProducts = [[
            'name' => '',
            'category_id' => '',
            'sku' => '',
            'barcode' => '',
            'stock_limit' => '',
            'daily_coins' => '',
            'selling_price' => '',
            'units_per_box' => '',
        ]];
        $this->resetErrorBag();
    }

    public function addProductRow()
    {
        $this->newProducts[] = [
            'name' => '',
            'category_id' => '',
            'sku' => '',
            'barcode' => '',
            'stock_limit' => '',
            'daily_coins' => '',
            'selling_price' => '',
            'units_per_box' => '',
        ];
    }

    public function removeProductRow($index)
    {
        if (count($this->newProducts) > 1) {
            unset($this->newProducts[$index]);
            $this->newProducts = array_values($this->newProducts);
        }
    }

    public function saveNewProducts()
    {

        // dd('Method called!', $this->newProducts);
        if (! $this->validateProducts()) {
            return; // Stop if validation fails; the errors are shown under each field
        }

        Log::debug('Validated');

        $validProducts = array_filter($this->newProducts, function ($product) {
            return ! empty($product['name']) &&
                ! empty($product['category_id']) &&
                ! empty($product['selling_price']);
        });

        if (empty($validProducts)) {
            $this->addError('newProducts', 'At least one complete product is required');

            return;
        }

        $successCount = 0;
        $errors = [];

        foreach ($validProducts as $index => $productData) {
            try {
                foreach ($productData as $key => $value) {
                    if (is_string($value)) {
                        $productData[$key] = strtolower($value);
                    }
                }

                $cleanedData = array_filter($productData, function ($value) {
                    return $value !== '' && $value !== null;
                });

                // Coins per day belong to games only; stock limits to drinks only.
                $isGame = in_array((int) ($cleanedData['category_id'] ?? 0), Categories::gamesIds(), true);
                $isDrink = in_array((int) ($cleanedData['category_id'] ?? 0), Categories::stockedIds(), true);

                if (! $isGame) {
                    unset($cleanedData['daily_coins']);
                }

                if (! $isDrink) {
                    unset($cleanedData['stock_limit']);
                }

                $cleanedData['selling_price'] = $cleanedData['selling_price'] ?? 0.00;
                $cleanedData['units_per_box'] = $cleanedData['units_per_box'] ?? 0.00;

                Product::create($cleanedData);
                $successCount++;
            } catch (\Exception $e) {
                $errors[] = 'Product '.($index + 1).': '.$e->getMessage();
            }
        }

        if ($successCount > 0) {
            $this->closeCreateModal();

            $message = "Successfully created {$successCount} product(s)";
            if (! empty($errors)) {
                $message .= '. Errors: '.implode(', ', $errors);
            }

            session()->flash('message', $message);

            ActivityLogs::create([
                'user_id' => Auth::id(),
                'action_type' => 'create_product',
                'description' => "Created {$successCount} new product(s)",
                'entity_type' => 'product_creation',
                'metadata' => json_encode(['products' => $validProducts]),
                'entity_id' => null,
            ]);
        } else {
            foreach ($errors as $error) {
                $this->addError('newProducts', $error);
            }
        }
    }

    private function validateProducts()
    {
        // Validate structure first
        $this->validate();

        // Then check for duplicates within the form
        $names = [];
        $skus = [];
        $barcodes = [];
        $hasErrors = false;

        $gamesIds = Categories::gamesIds();

        foreach ($this->newProducts as $index => $product) {
            // A game (snooker) needs its coins per day; nothing else uses them.
            if (! empty($product['name']) && in_array((int) ($product['category_id'] ?? 0), $gamesIds, true) && (int) ($product['daily_coins'] ?? 0) < 1) {
                $this->addError("newProducts.{$index}.daily_coins", 'Enter the coins per day for this game');
                $hasErrors = true;
            }

            if (! empty($product['name'])) {
                if (in_array(strtolower($product['name']), $names)) {
                    $this->addError("newProducts.{$index}.name", 'Duplicate product name in form');
                    $hasErrors = true;
                }
                $names[] = strtolower($product['name']);
            }

            if (! empty($product['sku'])) {
                if (in_array($product['sku'], $skus)) {
                    $this->addError("newProducts.{$index}.sku", 'Duplicate SKU in form');
                    $hasErrors = true;
                }
                $skus[] = $product['sku'];
            }

            if (! empty($product['barcode'])) {
                if (in_array($product['barcode'], $barcodes)) {
                    $this->addError("newProducts.{$index}.barcode", 'Duplicate barcode in form');
                    $hasErrors = true;
                }
                $barcodes[] = $product['barcode'];
            }
        }

        return ! $hasErrors;
    }

    public function updatingSearchTerm()
    {
        $this->resetPage();
    }

    public function updatingSelectedCategory()
    {
        $this->resetPage();
    }

    public function viewProduct($productId)
    {
        $this->product = Product::with(['category', 'stocks'])->find((int) $productId);

        if ($this->product) {
            $this->stockHistory = Stock::where('product_id', $this->product->id)
                ->orderBy('created_at', 'desc')
                ->limit(10)
                ->get();

            $this->showModal = true;
        }
    }

    public function closeModal()
    {
        $this->reset(['showModal', 'product', 'stockHistory']);
    }

    public function exportProducts()
    {
        $query = Product::with('category');

        // Apply filters
        if ($this->exportFilters['category_id'] !== 'all') {
            $query->where('category_id', $this->exportFilters['category_id']);
        }

        if (! empty($this->exportFilters['price_min'])) {
            $query->where('selling_price', '>=', $this->exportFilters['price_min']);
        }

        if (! empty($this->exportFilters['price_max'])) {
            $query->where('selling_price', '<=', $this->exportFilters['price_max']);
        }

        if ($this->exportFilters['is_active'] !== 'all') {
            $query->where('is_active', $this->exportFilters['is_active'] === 'active');
        }

        $products = $query->get();

        // dd($products);

        // Filter by stock status if needed
        if ($this->exportFilters['stock_status'] !== 'all') {
            $products = $products->filter(function ($product) {
                $stockStatus = $this->getStockStatus($product->id, $product->stock_limit, $product);

                return match ($this->exportFilters['stock_status']) {
                    'low' => $stockStatus['text'] === 'Low Stock',
                    'out' => $stockStatus['text'] === 'No Stock',
                    'good' => $stockStatus['text'] === 'Good Stock',
                    default => true
                };
            });
        }

        $filePath = storage_path('app/products_export_'.now()->format('Y-m-d_His').'.csv');

        $header = [
            'name',
            'category_id',
            'sku',
            'stock_limit',
            'barcode',
            'selling_price',
            'units_per_box',
            'is_active',
        ];

        $file = fopen($filePath, 'w');
        fputcsv($file, $header);

        foreach ($products as $product) {
            fputcsv($file, [
                $product->name,
                $product->category->name,
                $product->sku ?? '',
                $product->stock_limit ?? '',
                $product->barcode ?? '',
                $product->selling_price,
                $product->units_per_box ?? '',
                $product->is_active ? 'True' : 'False',
            ]);
        }

        fclose($file);

        $this->showExportModal = false;
        $this->reset('exportFilters');

        return response()->download($filePath)->deleteFileAfterSend(true);
    }

    public function resetExportFilters()
    {
        $this->exportFilters = [
            'category_id' => 'all',
            'price_min' => '',
            'price_max' => '',
            'stock_status' => 'all',
            'is_active' => 'all',
        ];
    }

    public function exportTemplate()
    {
        $filePath = storage_path('app/products_import_template.csv');

        $header = [
            'name',
            'category',
            'sku',
            'stock_limit',
            'barcode',
            'selling_price',
            'units_per_box',
            'is_active',
        ];

        $file = fopen($filePath, 'w');
        fputcsv($file, $header);

        // Add example row
        fputcsv($file, [
            'example',
            'drinks',
            'SKU123',
            '1234567890',
            '100',
            '5.50',
            '24',
            '1',
        ]);

        fclose($file);

        return response()->download($filePath)->deleteFileAfterSend(true);
    }

    public function importProducts()
    {
        $this->validate([
            'importFile' => 'required|file|mimes:csv,txt|max:2048',
            // 'importFile' => 'required|file|mimes:xlsx,xls,csv|max:2048'
        ]);

        try {
            $path = $this->importFile->getRealPath();

            Log::debug('file path: '.$path);

            $file = fopen($path, 'r');

            Log::debug('file name: '.$file);
            // Read and validate header
            $expectedHeader = ['name', 'category', 'sku', 'stock_limit', 'barcode', 'selling_price', 'units_per_box', 'is_active'];

            $header = fgetcsv($file);
            Log::debug('headers: '.json_encode($header));

            if ($header !== $expectedHeader) {
                $this->addError('importFile', 'Invalid file format. Please use the correct template.');
                fclose($file);

                return;
            }

            $successCount = 0;
            $errorCount = 0;
            $errors = [];
            $rowNumber = 1;

            while (($row = fgetcsv($file)) !== false) {
                $rowNumber++;

                // try {
                // Skip empty rows
                if (empty(array_filter($row))) {
                    continue;
                }

                // Prepare data
                $name = strtolower(trim($row[0]));
                $categoryName = strtolower(trim($row[1]));
                $sku = ! empty($row[2]) ? strtolower(trim($row[2])) : null;
                $stockLimit = ! empty($row[4]) ? (int) $row[3] : null;
                $barcode = ! empty($row[3]) ? trim($row[4]) : null;
                $sellingPrice = ! empty($row[5]) ? (float) $row[5] : 0.00;
                $unitsPerBox = ! empty($row[6]) ? (int) $row[6] : 0;
                $isActive = isset($row[7]) && in_array(strtolower(trim($row[7])), ['1', 'true', 'yes', 'y']);

                // Validate required fields
                if (empty($name) || empty($categoryName)) {
                    $errors[] = "Row {$rowNumber}: Name and Category are required";
                    $errorCount++;

                    continue;
                }

                // Check if category exists
                // if (! Categories::find($productData['category_id'])) {
                //     $errors[] = "Row {$rowNumber}: Category ID {$productData['category_id']} does not exist";
                //     $errorCount++;

                //     continue;
                // }

                $category = Categories::firstOrCreate(
                    ['name' => $categoryName],
                    ['pricing_model' => 'per_unit']

                );

                // Create product
                try {
                    Product::create([
                        'name' => $name,
                        'category_id' => $category->id,
                        'sku' => $sku,
                        'barcode' => $barcode,
                        'stock_limit' => $stockLimit,
                        'selling_price' => $sellingPrice,
                        'units_per_box' => $unitsPerBox,
                        'is_active' => $isActive,
                    ]);
                    $successCount++;
                } catch (\Exception $e) {
                    $errorCount++;
                    $errors[] = "Row {$rowNumber}: ".$e->getMessage();
                }
            }

            fclose($file);

            // Log activity
            ActivityLogs::create([
                'user_id' => Auth::id(),
                'action_type' => 'import_products',
                'description' => "Imported {$successCount} products from CSV/Excel",
                'entity_type' => 'product_import',
                'metadata' => json_encode([
                    'success_count' => $successCount,
                    'error_count' => $errorCount,
                    'errors' => $errors,
                ]),
                'entity_id' => null,
            ]);

            // Show results
            if ($successCount > 0) {
                $message = "Successfully imported {$successCount} product(s)";
                if ($errorCount > 0) {
                    $message .= " with {$errorCount} error(s)";
                    session()->flash('import_errors', array_slice($errors, 0, 10));
                }
                session()->flash('message', $message);

                if (! empty($errors)) {
                    session()->flash('import_errors', array_slice($errors, 0, 10)); // Show first 10 errors
                }
            } else {
                $this->addError('importFile', 'No products were imported. '.implode(', ', array_slice($errors, 0, 5)));
            }

            $this->showImportModal = false;
            $this->reset('importFile');

        } catch (\Exception $e) {
            $this->addError('importFile', 'Import failed: '.$e->getMessage());
            Log::error('Product import error', ['error' => $e->getMessage()]);
        }
    }

    public function getFilteredProductsProperty()
    {
        $query = Product::withoutImageData()->with(['category', 'stocks'])
            ->when($this->searchTerm, fn ($q) => $q->where(function ($qq) {
                $qq->where('name', 'like', '%'.$this->searchTerm.'%')
                    ->orWhere('sku', 'like', '%'.$this->searchTerm.'%');
            })
            )
            ->when($this->selectedCategory !== 'all', fn ($q) => $q->whereHas('category', fn ($qq) => $qq->where('name', $this->selectedCategory)
            )
            )
            ->when($this->vipOnly, fn ($q) => $q->where('is_vip', true))
            ->orderBy('name');

        Log::debug('Filtered products query: '.$query->toSql());

        return $query->paginate(10);
    }

    public function getCategoriesProperty()
    {
        return Categories::orderBy('name')->get();
    }

    // ----- Helpers -----
    public function getCurrentStock(int $productId): int
    {
        $stock = Stock::where('product_id', $productId)->latest('created_at')->first();

        return $stock?->total_units ?? 0;
    }

    public function getStockStatus(int $productId, ?int $stockLimit, ?Product $product = null): array
    {
        // Only drinks have a stock process. Games work on coins per day; everything else is not stocked.
        $product ??= Product::with('category')->find($productId);

        if ($product && ! $product->tracksStock()) {
            return $product->isGame()
                ? ['text' => 'Coins reset daily', 'color' => 'text-indigo-700 bg-indigo-100', 'current' => 0, 'tracked' => false, 'coins' => (int) $product->daily_coins]
                : ['text' => 'Not stocked', 'color' => 'text-gray-600 bg-gray-100', 'current' => 0, 'tracked' => false, 'coins' => null];
        }

        $currentStock = $this->getCurrentStock($productId);

        if ($currentStock <= 0) {
            return ['text' => 'No Stock', 'color' => 'text-red-600 bg-red-100', 'current' => $currentStock];
        }

        if ($stockLimit && $currentStock <= $stockLimit) {
            return ['text' => 'Low Stock', 'color' => 'text-yellow-600 bg-yellow-100', 'current' => $currentStock];
        }

        return ['text' => 'Good Stock', 'color' => 'text-green-600 bg-green-100', 'current' => $currentStock];
    }

    public function calculateMargin(float $sellingPrice, int $productId): float
    {
        $stock = Stock::where('product_id', $productId)->latest('created_at')->first();
        $costPrice = $stock?->cost_price ?? 0;
        if ($costPrice <= 0) {
            return 0;
        }

        return $sellingPrice - $costPrice;
    }

    public function toggleProductStatus($productId)
    {
        $product = Product::find((int) $productId);
        if ($product) {
            $product->update(['is_active' => ! $product->is_active]);
            session()->flash('message', 'Product status updated successfully!');
        }
    }

    public function editProduct($productId)
    {
        $this->productId = $productId;
        $product = Product::find($productId);

        if ($product) {
            $this->name = $product->name;
            $this->category_id = $product->category_id;
            $this->units_per_box = $product->units_per_box;
            $this->barcode = $product->barcode;
            $this->selling_price = $product->selling_price;
            $this->stock_limit = $product->stock_limit;
            $this->daily_coins = $product->daily_coins;
            $this->is_active = $product->is_active;
            $this->image = null;
            $this->editModal = true;
        }
    }

    public function updateProduct()
    {
        $this->validate();
        $this->validate(['daily_coins' => 'nullable|integer|min:1|max:100000']);
        $this->validate(['image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:10240']);

        $isGame = in_array((int) $this->category_id, Categories::gamesIds(), true);
        $isDrink = in_array((int) $this->category_id, Categories::stockedIds(), true);

        if ($isGame && (int) $this->daily_coins < 1) {
            $this->addError('daily_coins', 'Enter the coins per day for this game');

            return;
        }

        $product = Product::find($this->productId);

        if ($product) {
            $data = [
                'name' => $this->name,
                'category_id' => $this->category_id,
                'barcode' => $this->barcode,
                'units_per_box' => $this->units_per_box,
                'selling_price' => $this->selling_price,
                'stock_limit' => $isDrink && $this->stock_limit !== '' ? $this->stock_limit : null,
                'daily_coins' => $isGame ? (int) $this->daily_coins : null,
                'is_active' => $this->is_active,
            ];

            if ($this->image) {
                try {
                    $picture = \App\Support\ProductImage::fromFile($this->image->getRealPath());
                } catch (\RuntimeException) {
                    $this->addError('image', 'This picture could not be read. Save it again as a JPG or PNG, or try another photo.');

                    return;
                }

                $this->deleteImageFile($product->image_path);
                $data['image_data'] = $picture['data'];
                $data['image_mime'] = $picture['mime'];
                $data['image_path'] = null;
            }

            $product->update($data);

            $this->closeEditModal();
            $this->dispatch('productUpdated');
            session()->flash('message', 'Product updated successfully!');
        }
        $metadata = [
            'product_id' => $this->productId,
            'name' => $this->name,
            'category_id' => $this->category_id,
            'barcode' => $this->barcode,
            'units_per_box' => $this->units_per_box,
            'selling_price' => $this->selling_price,
            'stock_limit' => $this->stock_limit,
            'is_active' => $this->is_active,
        ];
        $description = "Product ID {$this->productId} updated by ".Auth::id();
        ActivityLogs::create([
            'user_id' => Auth::id(),
            // 'user_id'=>1,
            'action_type' => 'create_product',
            'description' => $description,
            'entity_type' => 'product_update',
            'metadata' => json_encode($metadata),
            'entity_id' => null,
        ]);
    }

    /** Take the menu picture off a product (the menu shows a placeholder instead). */
    public function removeImage(int $productId): void
    {
        abort_unless(Auth::user()?->hasPermission('modify', 'products'), 403);

        $product = Product::find($productId);

        if ($product && ($product->image_data !== null || $product->image_path)) {
            $this->deleteImageFile($product->image_path);
            $product->update(['image_path' => null, 'image_data' => null, 'image_mime' => null]);
            session()->flash('message', 'Picture removed.');
        }
    }

    private function deleteImageFile(?string $path): void
    {
        // Only files inside products/ are ever deleted; anything else in the path column is left alone.
        if ($path && str_starts_with($path, 'products/')) {
            Storage::disk('public')->delete($path);
        }
    }

    public function closeEditModal()
    {
        $this->editModal = false;
        $this->reset(['name', 'units_per_box', 'category_id', 'barcode', 'selling_price', 'stock_limit', 'daily_coins', 'is_active', 'image']);
        $this->resetValidation();
    }

    public function deleteProduct($productId)
    {
        $product = Product::find((int) $productId);
        if ($product) {
            $product->delete();
            session()->flash('message', 'Product deleted successfully!');
            $this->resetPage();
        }

        $metadata = [
            'product_id' => $this->productId,
            'name' => $product->name,
            'category_id' => $this->category_id,
            'barcode' => $this->barcode,
            'selling_price' => $this->selling_price,
            'stock_limit' => $this->stock_limit,
            'is_active' => $this->is_active,
        ];
        $description = "Product ID {$this->productId} updated by ".Auth::id();
        ActivityLogs::create([
            'user_id' => Auth::id(),
            // 'user_id'=>1,
            'action_type' => 'delete_product',
            'description' => $description,
            'entity_type' => 'product_delete',
            'metadata' => json_encode($metadata),
            'entity_id' => null,
        ]);
    }

    public function updatingVipOnly()
    {
        $this->resetPage();
    }

    // ------------------------------------------------------------------ VIP list and price days

    private function authorizeVip(): void
    {
        abort_unless(Auth::user()?->hasPermission('modify', 'products'), 403);
    }

    public function toggleVip($productId)
    {
        $this->authorizeVip();

        $product = Product::find((int) $productId);

        if ($product) {
            app(PriceService::class)->setVip(Auth::user(), $product, ! $product->is_vip);
            session()->flash('message', $product->is_vip
                ? $product->name.' is now on the VIP list.'
                : $product->name.' was removed from the VIP list.');
        }
    }

    public function openVipModal()
    {
        $this->authorizeVip();

        $this->resetErrorBag();
        $this->resetVipForm();
        $window = app(PriceService::class)->defaultWindow();
        $this->vipStart = $window['from'];
        $this->vipEnd = $window['to'];
        $this->showVipModal = true;
    }

    public function closeVipModal()
    {
        $this->showVipModal = false;
        $this->resetErrorBag();
        $this->resetVipForm();
    }

    private function resetVipForm(): void
    {
        $this->vipName = '';
        $this->customPrices = [];
        $this->vipEditingId = null;
        $this->vipStartLocked = false;
    }

    /** Load a scheduled price day into the form to change its name, times or prices. */
    public function editVipEvent($eventId)
    {
        $this->authorizeVip();
        $this->resetErrorBag();

        $event = PriceEvent::with('products')->find((int) $eventId);

        if (! $event) {
            return;
        }

        $prices = app(PriceService::class);
        $now = now();
        $status = $event->statusOn($prices->businessDate($now)->toDateString(), SessionClock::minuteOf($now));

        if (! in_array($status, [PriceEvent::STATUS_ACTIVE, PriceEvent::STATUS_UPCOMING], true) || ! $event->isCustom()) {
            $this->addError('vipEvents', 'Only running or upcoming price days with custom prices can be changed.');

            return;
        }

        $window = $prices->formWindow($event);
        $this->vipEditingId = $event->id;
        $this->vipName = (string) $event->name;
        $this->vipStart = $window['from'];
        $this->vipEnd = $window['to'];
        $this->vipStartLocked = $status === PriceEvent::STATUS_ACTIVE;
        $this->customPrices = $event->products
            ->mapWithKeys(fn ($product) => [$product->id => (string) (int) round((float) $product->pivot->custom_price)])
            ->all();
        $this->showVipModal = true;
    }

    public function updatedVipStart()
    {
        // Keep the end after the start: when the start moves to or past it, the end becomes the
        // close of the session that start falls in (a one-session price day).
        if ($this->vipEnd === '' || $this->vipEnd <= $this->vipStart) {
            $this->vipEnd = app(PriceService::class)->sessionEndFor($this->vipStart) ?? $this->vipEnd;
        }
    }

    /** A price day takes an exact whole-cedi price per product; there are no percentages. */
    public function scheduleVipPrices()
    {
        $this->authorizeVip();

        $this->validate([
            'vipName' => ['nullable', 'string', 'max:255'],
            'vipStart' => ['required', 'date_format:Y-m-d\TH:i'],
            'vipEnd' => ['required', 'date_format:Y-m-d\TH:i'],
            'customPrices' => ['array'],
            'customPrices.*' => ['nullable', 'regex:/^\s*\d+(\.0+)?\s*$/', 'gt:0'],
        ], [
            'vipStart.required' => 'Pick when the price day starts.',
            'vipEnd.required' => 'Pick when the price day ends.',
            'vipStart.date_format' => 'Pick a date and time for the start.',
            'vipEnd.date_format' => 'Pick a date and time for the end.',
            'customPrices.*.regex' => 'Every price must be a whole number of cedis, for example 12.',
            'customPrices.*.gt' => 'A price must be more than 0.',
        ]);

        $from = Carbon::createFromFormat('Y-m-d\TH:i', $this->vipStart);
        $to = Carbon::createFromFormat('Y-m-d\TH:i', $this->vipEnd);
        $prices = app(PriceService::class);

        try {
            if ($this->vipEditingId) {
                $existing = PriceEvent::find($this->vipEditingId);

                if (! $existing) {
                    $this->addError('customPrices', 'This price day no longer exists. Close this window and open it again.');

                    return;
                }

                $event = $prices->updateCustomAt(Auth::user(), $existing, $from, $to, $this->customPrices, $this->vipName);
                $message = 'Price day updated: '.$prices->describeDays($event).'.';
            } else {
                $event = $prices->scheduleCustomAt(Auth::user(), $from, $to, $this->customPrices, $this->vipName);
                $count = $event->products()->count();
                $message = 'Prices for '.$count.' '.\Illuminate\Support\Str::plural('product', $count).' scheduled for '.$prices->describeDays($event).'.';
            }
        } catch (\DomainException $e) {
            $this->addError('customPrices', $e->getMessage());

            return;
        }

        $this->showVipModal = false;
        $this->resetVipForm();
        session()->flash('message', $message);
    }

    public function cancelVipEvent($eventId)
    {
        $this->authorizeVip();

        $event = PriceEvent::find((int) $eventId);

        if (! $event) {
            return;
        }

        try {
            app(PriceService::class)->cancel(Auth::user(), $event);
        } catch (\DomainException $e) {
            $this->addError('vipEvents', $e->getMessage());

            return;
        }

        session()->flash('message', 'The VIP price day was cancelled. Prices are back to normal.');
    }

    public function render()
    {
        $products = $this->filteredProducts;
        $prices = app(PriceService::class);

        $vipEvents = collect();
        $customProducts = collect();

        if ($this->showVipModal) {
            // Every active product is listed so any of them can be given its own price.
            $customProducts = Product::where('is_active', true)->with('category:id,name')->orderBy('name')->get(['id', 'name', 'category_id', 'selling_price']);
            $vipEvents = PriceEvent::withCount('products')->orderByDesc('starts_on')->orderByDesc('id')->limit(15)->get();
        }

        return view('livewire.pages.products', [
            'products' => $products,
            'categories' => $this->categories,
            'vipPrices' => $prices->upcomingFor($products),
            'customProducts' => $customProducts,
            'stockedCategoryIds' => \App\Models\Categories::stockedIds(),
            'gamesCategoryIds' => \App\Models\Categories::gamesIds(),
            'vipEvents' => $vipEvents,
            'today' => $prices->businessDate()->toDateString(),
            'nowMinute' => SessionClock::minuteOf(now()),
        ]);
    }
}
