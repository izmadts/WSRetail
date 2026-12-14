<?php

namespace App\Models;

use App\Support\Phone;
use Illuminate\Database\Eloquent\Model;

class BlockedPhone extends Model
{
    protected $fillable = ['phone', 'reason', 'created_by'];

    public static function isBlocked(?string $phone): bool
    {
        $phone = Phone::normalize($phone);

        return $phone !== null && static::where('phone', $phone)->exists();
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
