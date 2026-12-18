<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    /** @use HasFactory<\Database\Factories\ProductFactory> */
    use HasFactory;


    protected $fillable =[
        "image_path",
        "image_data",
        "image_mime",
        "name",
        "sku",
        "category_id",
        "barcode",
        "stock_limit",
        // "cost_price",    
        "selling_price",
        "units_per_box",
        "is_vip",
        "daily_coins",
    ];

    protected $table = 'products';

    protected function casts(): array
    {
        return ['is_vip' => 'boolean', 'sold_out_at' => 'datetime'];
    }


    public function category()
    {
        return $this->belongsTo(Categories::class, 'category_id');
    }

    /** Only drinks have a stock process. */
    public function scopeStocked($query)
    {
        return $query->whereIn('category_id', Categories::stockedIds() ?: [0]);
    }

    /** Games products (snooker) have coins per day instead of stock. */
    public function scopeGames($query)
    {
        return $query->whereIn('category_id', Categories::gamesIds() ?: [0]);
    }

    public function tracksStock(): bool
    {
        return (bool) $this->category?->isStocked();
    }

    /**
     * A drink whose latest stock figure is zero can't be ordered. Non-drinks have no stock process, so they never run out.
     * Load `category` and `currentStock` first when checking many products.
     */
    public function isOutOfStock(): bool
    {
        return $this->tracksStock() && ($this->currentStock?->total_units ?? 0) <= 0;
    }

    /** Switched off by the bar during service (see OrderService::setAvailability). */
    public function isSoldOut(): bool
    {
        return $this->sold_out_at !== null;
    }

    /** Cannot be ordered: no stock left (drinks) or switched off by the bar. */
    public function isUnavailable(): bool
    {
        return $this->isSoldOut() || $this->isOutOfStock();
    }

    public function isFood(): bool
    {
        return (bool) $this->category?->isFood();
    }

    /**
     * PostgreSQL (Supabase) hands a bytea column to PHP as a stream resource, while SQLite returns the
     * bytes. Also, a raw binary string written into bytea through PDO is cut off at its first NUL
     * byte (PostgreSQL reads the parameter as text), which destroys every WebP header. So the bytes
     * are stored base64-encoded (plain ASCII, no NULs) and decoded on the way out.
     */
    protected function imageData(): Attribute
    {
        return Attribute::make(
            get: function ($value) {
                if ($value === null) {
                    return null;
                }

                if (is_resource($value)) {
                    rewind($value);
                    $value = stream_get_contents($value);
                }

                if (! is_string($value) || $value === '') {
                    return $value;
                }

                // Rows written before this fix hold raw image bytes (still valid on SQLite).
                if (self::looksLikeImage($value)) {
                    return $value;
                }

                $decoded = base64_decode($value, true);

                return $decoded !== false ? $decoded : $value;
            },
            set: function ($value) {
                if ($value === null) {
                    return null;
                }

                if (is_resource($value)) {
                    rewind($value);
                    $value = stream_get_contents($value);
                }

                return is_string($value) ? base64_encode($value) : $value;
            },
        )->shouldCache();
    }

    private static function looksLikeImage(string $bytes): bool
    {
        return str_starts_with($bytes, 'RIFF')      // WebP
            || str_starts_with($bytes, "\x89PNG\r\n\x1a\n")
            || str_starts_with($bytes, "\xFF\xD8\xFF") // JPEG
            || str_starts_with($bytes, 'GIF8')
            || str_starts_with($bytes, 'BM');
    }

    /**
     * The menu picture's URL, or null when there is no picture to show. A picture counts when its
     * bytes are in the database or an older one is still on the disk; a missing file gives no URL,
     * so the menu shows no picture rather than a broken one. The URL is relative, so it works
     * whatever host or scheme the site is reached on.
     */
    public function imageUrl(): ?string
    {
        $stored = $this->image_mime !== null || $this->image_data !== null;
        $onDisk = ! $stored && $this->image_path && \Illuminate\Support\Facades\Storage::disk('public')->exists($this->image_path);

        if (! $stored && ! $onDisk) {
            return null;
        }

        return route('products.image', ['product' => $this->id, 'v' => $this->updated_at?->timestamp], absolute: false);
    }

    /** Leaves the picture bytes out of a query, for lists that only need to know a picture exists. */
    public function scopeWithoutImageData($query)
    {
        return $query->select(array_values(array_diff(
            \Illuminate\Support\Facades\Schema::getColumnListing($this->getTable()),
            ['image_data']
        )));
    }

    public function isGame(): bool
    {
        return (bool) $this->category?->isGames();
    }

    public function stocks(){
        return $this->hasMany(Stock::class)->orderBy('created_at', 'desc');
    }

    /** The catalog rows linking this product to the suppliers who sell it, with prices. */
    public function supplierProducts()
    {
        return $this->hasMany(SupplierProduct::class);
    }

    public function suppliers()
    {
        return $this->belongsToMany(Supplier::class, 'supplier_product')
            ->withPivot(['unit_cost', 'supplier_sku', 'units_per_box', 'is_preferred', 'is_active'])
            ->withTimestamps();
    }

    public function currentStock()
{
    return $this->hasOne(Stock::class)->latestOfMany('created_at');
}

    public function dailySales()
    {
        return $this->hasMany(DailySales::class);
    }

    public function dailySalesSummary(){
        return $this->hasMany(DailySalesSummary::class);
    }

    public function coinSales(){

        //add condition to check if product is a game product like snooker
        return $this->hasMany(CoinSales::class);
    }

}
