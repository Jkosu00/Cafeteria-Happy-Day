<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Asset extends Model
{
    protected $guarded = ['id'];

    public function evidence()
    {
        return $this->belongsTo(Evidence::class);
    }

    public function corroboratingEvidence()
    {
        return $this->belongsTo(Evidence::class);
    }

    public static function classifications(): array
    {
        return ['capital' => 'Bien capitalizable', 'first_use' => 'Insumo de primer uso', 'replacement' => 'Reposición periódica', 'available' => 'Equipo disponible', 'expense' => 'Gasto inicial'];
    }
}
