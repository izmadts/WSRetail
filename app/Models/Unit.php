<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A product unit (Settings > Units). products.unit stores the unit's
 * `name`, not its id, so the two are linked by that string.
 */
class Unit extends Model
{
    protected $fillable = [
        'name',
        'label',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function products()
    {
        return $this->hasMany(Product::class, 'unit', 'name');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Units for a product form's dropdown: the active ones, plus the
     * product's current unit if it has since been deactivated, so editing an
     * old product never silently drops its unit.
     */
    public static function forProductForm(?string $current = null)
    {
        return static::query()
            ->where(function ($q) use ($current) {
                $q->where('is_active', true);
                if ($current !== null && $current !== '') {
                    $q->orWhere('name', $current);
                }
            })
            ->orderBy('label')
            ->get();
    }
}
