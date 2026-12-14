<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrderContactLog extends Model
{
    public const OUTCOMES = [
        'no_answer' => 'No answer',
        'call_back' => 'Call back later',
        'whatsapp_sent' => 'WhatsApp sent',
        'note' => 'Note',
        'confirmed' => 'Confirmed',
        'cancelled' => 'Cancelled',
        'fake' => 'Marked fake',
    ];

    protected $fillable = ['sale_id', 'user_id', 'outcome', 'note'];

    public static function record(Sale $sale, string $outcome, ?string $note = null): self
    {
        return static::create([
            'sale_id' => $sale->id,
            'user_id' => auth()->id(),
            'outcome' => $outcome,
            'note' => ($note = trim((string) $note)) !== '' ? mb_substr($note, 0, 500) : null,
        ]);
    }

    public function sale()
    {
        return $this->belongsTo(Sale::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function label(): string
    {
        return self::OUTCOMES[$this->outcome] ?? ucfirst(str_replace('_', ' ', $this->outcome));
    }
}
