<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Entry extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['posted_on' => 'date', 'published_at' => 'datetime'];
    }

    public function lines()
    {
        return $this->hasMany(Line::class)->orderBy('id');
    }

    public function movement()
    {
        return $this->belongsTo(Movement::class);
    }

    public function reversal()
    {
        return $this->hasOne(self::class, 'reverses_id');
    }

    public static function kinds(): array
    {
        return ['opening' => 'Apertura', 'regular' => 'Operación', 'adjustment' => 'Ajuste', 'reversal' => 'Reversión'];
    }
}
