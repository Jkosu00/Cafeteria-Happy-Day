<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DailyOperation extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['amount'=>'decimal:2','due_on'=>'date'];
    }

    public function movement() { return $this->belongsTo(Movement::class); }
    public function original() { return $this->belongsTo(self::class,'original_id'); }
    public function settlements() { return $this->hasMany(self::class,'original_id'); }

    public static function labels(): array
    {
        return ['sale'=>'Venta','purchase'=>'Compra','expense'=>'Gasto','collect'=>'Cobro','pay'=>'Pago','loan'=>'Préstamo recibido'];
    }

    public function posted(): bool
    {
        return $this->movement->entries->contains(fn($entry)=>
            $entry->status==='published' && !$entry->reverses_id && !$entry->reversal
        );
    }

    public function balance(): string
    {
        $paid = '0.00';
        foreach ($this->settlements as $settlement) {
            if ($settlement->posted()) $paid=bcadd($paid,$settlement->amount,2);
        }
        return bcsub($this->amount,$paid,2);
    }
}

