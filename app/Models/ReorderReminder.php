<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReorderReminder extends Model
{
    protected $fillable = ['customer_id', 'sale_id', 'product_id', 'due_on', 'status', 'handled_by', 'handled_at'];

    protected $casts = [
        'due_on' => 'date',
        'handled_at' => 'datetime',
    ];

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function sale()
    {
        return $this->belongsTo(Sale::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}
