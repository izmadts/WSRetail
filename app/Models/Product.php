<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use App\Traits\AccountingTrait;

class Product extends Model
{
    use AccountingTrait;


    protected $fillable = [
        'code', 'name', 'slug', 'legacy_slug', 'category_id', 'unit',
        'purchase_price', 'sale_price', 'compare_at_price', 'course_days', 'wholesale_price',
        'current_stock', 'min_stock_level', 'max_stock_level',
        'barcode', 'description', 'short_description', 'brand',
        'benefits', 'ingredients', 'how_to_use', 'precautions', 'urdu_description', 'faqs', 'pack_offers',
        'weight', 'length', 'width', 'height',
        'image', 'is_active',
        'is_retail', 'is_wholesale', 'has_variants', 'use_shared_stock',
    ];

    protected $casts = [
        'purchase_price' => 'decimal:2',
        'sale_price' => 'decimal:2',
        'compare_at_price' => 'decimal:2',
        'wholesale_price' => 'decimal:2',
        'current_stock' => 'decimal:2',
        'min_stock_level' => 'decimal:2',
        'max_stock_level' => 'decimal:2',
        'weight' => 'decimal:3',
        'length' => 'decimal:2',
        'width' => 'decimal:2',
        'height' => 'decimal:2',
        'is_active' => 'boolean',
        'is_retail' => 'boolean',
        'is_wholesale' => 'boolean',
        'has_variants' => 'boolean',
        'use_shared_stock' => 'boolean',
        'faqs' => 'array',
        'pack_offers' => 'array',
    ];

    // Auto generate code and slug
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($product) {
            $product->slug = static::uniqueSlug($product->name);
            if (empty($product->code)) {
                // Temporary placeholder, unique on its own - swapped for the
                // real id-based code right after insert (see created()
                // below), matching Sale::invoice_no's pattern. Two rows can
                // never share an id, so this can never collide - unlike a
                // pure random-suffix (the old scheme) or a timestamp-only
                // code, neither of which is safe against two products being
                // created in the same second/request.
                $product->code = 'PROD-TMP-' . (string) Str::uuid();
            }
        });

        static::created(function ($product) {
            if (str_starts_with($product->code, 'PROD-TMP-')) {
                $product->code = 'PROD-' . $product->created_at->format('ymd') . '-' . str_pad($product->id, 5, '0', STR_PAD_LEFT);
                $product->saveQuietly();
            }
        });

        static::updating(function ($product) {
            // Only a rename changes the URL; any other edit keeps it.
            if ($product->isDirty('name') || empty($product->slug)) {
                $product->slug = static::uniqueSlug($product->name, $product->id);
            }
        });
    }

    /**
     * slug is unique, but names need not be (a WooCommerce store can have
     * several products with the same name; importing the second one used
     * to fail on the duplicate slug). A taken slug gets -2, -3, ...
     */
    public static function uniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'product';
        $slug = $base;
        $n = 2;
        while (static::where('slug', $slug)->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists()) {
            $slug = $base . '-' . $n++;
        }
        return $slug;
    }

    // Relationships
    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function stockMovements()
    {
        return $this->hasMany(StockMovement::class);
    }

    // The single 'image' column stays the primary/thumbnail everything
    // already reads; this is the rest of the gallery (see product_images
    // migration - most e-commerce CMSs expose multiple product images).
    public function reviews()
    {
        return $this->hasMany(ProductReview::class);
    }

    public function images()
    {
        return $this->hasMany(ProductImage::class)->orderBy('sort_order');
    }

    // Old-store URLs (e.g. WooCommerce permalinks) that now 301 to this
    // product's WSRetail storefront page - see UrlRedirect.
    public function redirects()
    {
        return $this->hasMany(UrlRedirect::class);
    }

    public function saleItems()
    {
        return $this->hasMany(SaleItem::class);
    }

    public function purchaseItems()
    {
        return $this->hasMany(PurchaseItem::class);
    }

    public function variants()
    {
        return $this->hasMany(ProductVariant::class);
    }

    public function activeVariants()
    {
        return $this->variants()->where('is_active', true);
    }

    /**
     * For a use_shared_stock product (bulk stock bought/tracked only at
     * this product level, then repacked into sale-size variants - e.g. a
     * bag of loose coriander powder sold as 100g/200g/1kg packets): each
     * variant's own current_stock isn't independently stocked, it's a
     * materialized "how many of this packet size can currently be
     * fulfilled from the remaining bulk stock" figure, kept in sync here
     * so every existing read path (scopeInStock, admin views,
     * ProductResource...) keeps working unchanged. Call this any time
     * $this->current_stock changes for a shared-stock product - see
     * SaleService/PurchaseService's updateStock()/reverseStock().
     */
    public function syncSharedStockVariants(): void
    {
        if (!$this->use_shared_stock) {
            return;
        }

        foreach ($this->variants()->whereNotNull('conversion_factor')->get() as $variant) {
            $factor = (float) $variant->conversion_factor;
            $variant->current_stock = $factor > 0 ? (float) $this->current_stock / $factor : 0;
            $variant->saveQuietly();
        }
    }

    // Scopes
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeRetail($query)
    {
        return $query->where('is_retail', true);
    }

    public function scopeWholesale($query)
    {
        return $query->where('is_wholesale', true);
    }

    /**
     * "Has something to sell" - a variant product's own current_stock is
     * always 0 (unused, see ProductVariant), so it needs at least one
     * variant with stock instead of the plain column check a non-variant
     * product uses.
     */
    public function scopeInStock($query)
    {
        // Grouped in one where(), so the OR stays inside these brackets and
        // can't cancel out conditions chained before it (active, is_retail...).
        return $query->where(function ($outer) {
            $outer->where(function ($q) {
                $q->where('has_variants', false)->where('current_stock', '>', 0);
            })->orWhere(function ($q) {
                $q->where('has_variants', true)->whereHas('variants', function ($vq) {
                    $vq->where('is_active', true)->where('current_stock', '>', 0);
                });
            });
        });
    }

    /**
     * Orderable at all: a plain product, or a variant product with at least
     * one active variant (a variant product has no price of its own).
     */
    public function scopeSellable($query)
    {
        return $query->where(function ($q) {
            $q->where('has_variants', false)
                ->orWhereHas('variants', fn ($vq) => $vq->where('is_active', true));
        });
    }

    /**
     * A variant product's own current_stock/min_stock_level columns are
     * unused (each variant tracks its own - see ProductVariant), so this
     * checks the variants directly for those rather than the always-zero
     * parent row.
     */
    public function scopeLowStock($query)
    {
        return $query->where(function ($q) {
            $q->where('has_variants', false)
                ->whereColumn('current_stock', '<=', 'min_stock_level');
        })->orWhere(function ($q) {
            $q->where('has_variants', true)
                ->whereHas('variants', function ($vq) {
                    $vq->whereColumn('current_stock', '<=', 'min_stock_level');
                });
        });
    }

    /**
     * max_stock_level of 0 means "no ceiling set" (that's the default for
     * every product, both in the DB and the create/edit forms), so it's
     * excluded here the same way a 0 credit_limit means "no limit" - a
     * product left at the default never gets flagged.
     */
    public function scopeOverStock($query)
    {
        return $query->where(function ($q) {
            $q->where('has_variants', false)
                ->where('max_stock_level', '>', 0)
                ->whereColumn('current_stock', '>', 'max_stock_level');
        })->orWhere(function ($q) {
            $q->where('has_variants', true)
                ->whereHas('variants', function ($vq) {
                    $vq->where('max_stock_level', '>', 0)
                        ->whereColumn('current_stock', '>', 'max_stock_level');
                });
        });
    }

    // Helper methods
    public function isLowStock()
    {
        if ($this->has_variants) {
            return $this->variants->contains(fn ($v) => $v->isLowStock());
        }

        return $this->current_stock <= $this->min_stock_level;
    }

    /**
     * Display/reporting figure only - never written to directly. A variant
     * product's real stock lives on each ProductVariant row; this just
     * rolls them up on demand so the products list/dashboard can show one
     * number without a separate synced column to keep consistent.
     */
    public function totalStock()
    {
        return $this->has_variants
            ? $this->variants->sum('current_stock')
            : (float) $this->current_stock;
    }

    public function isOverStock()
    {
        if ($this->has_variants) {
            return $this->variants->contains(fn ($v) => (float) $v->max_stock_level > 0 && $v->current_stock > $v->max_stock_level);
        }

        return (float) $this->max_stock_level > 0 && $this->current_stock > $this->max_stock_level;
    }

    /**
     * Record the stock this product was created with as a proper 'opening'
     * StockMovement and a ledger entry (debit Inventory 1030, credit
     * Opening Balance Equity 3020), instead of the value just silently
     * sitting in current_stock with nothing behind it. Idempotent: skips if
     * an opening movement already exists for this product.
     */
    public function postOpeningStock()
    {
        if ((float) $this->current_stock <= 0) {
            return;
        }

        if (StockMovement::where('reference_type', 'opening')->where('reference_id', $this->id)->exists()) {
            return;
        }

        StockMovement::create([
            'product_id' => $this->id,
            'type' => 'in',
            'reference_type' => 'opening',
            'reference_id' => $this->id,
            'quantity' => $this->current_stock,
            'unit_price' => $this->purchase_price,
            'total_price' => round((float) $this->current_stock * (float) $this->purchase_price, 2),
            'stock_before' => 0,
            'stock_after' => $this->current_stock,
            'notes' => "Opening stock for {$this->name}",
        ]);

        $amount = round((float) $this->current_stock * (float) $this->purchase_price, 2);
        if ($amount <= 0) {
            return;
        }

        $inventoryAccount = Account::where('code', '1030')->first();
        $openingEquityAccount = Account::where('code', '3020')->first();

        if (!$inventoryAccount || !$openingEquityAccount) {
            return;
        }

        $this->postDoubleEntry([
            [
                'account_id' => $inventoryAccount->id,
                'type' => 'debit',
                'amount' => $amount,
                'description' => "Opening stock - {$this->name}",
            ],
            [
                'account_id' => $openingEquityAccount->id,
                'type' => 'credit',
                'amount' => $amount,
                'description' => "Opening stock - {$this->name}",
            ],
        ], 'opening', $this->id);
    }

    /**
     * For AccountReconciliationService: repost ONLY the 'opening' journal
     * entries, without touching stock. postOpeningStock()'s own
     * idempotency guard checks StockMovement, not JournalEntry, so it
     * can't repair a product whose opening StockMovement exists but whose
     * journal entries were lost - it would just see "already applied" and
     * no-op. This method guards on JournalEntry directly instead.
     */
    public function repostOpeningLedgerOnly(): bool
    {
        if (JournalEntry::where('reference_type', 'opening')->where('reference_id', $this->id)->exists()) {
            return false;
        }

        // The value recorded when the opening stock came in - not today's
        // stock x cost, which has moved with every sale and purchase since.
        $move = StockMovement::where('reference_type', 'opening')->where('reference_id', $this->id)->first();
        $amount = $move
            ? round((float) $move->total_price, 2)
            : round((float) $this->current_stock * (float) $this->purchase_price, 2);
        if ($amount <= 0) {
            return false;
        }

        $inventoryAccount = Account::where('code', '1030')->first();
        $openingEquityAccount = Account::where('code', '3020')->first();
        if (!$inventoryAccount || !$openingEquityAccount) {
            return false;
        }

        $this->postDoubleEntry([
            [
                'account_id' => $inventoryAccount->id,
                'type' => 'debit',
                'amount' => $amount,
                'description' => "Opening stock - {$this->name}",
            ],
            [
                'account_id' => $openingEquityAccount->id,
                'type' => 'credit',
                'amount' => $amount,
                'description' => "Opening stock - {$this->name}",
            ],
        ], 'opening', $this->id);

        return true;
    }
}