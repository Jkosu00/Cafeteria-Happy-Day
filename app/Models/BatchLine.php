<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BatchLine extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['avoidable' => 'boolean', 'fixed' => 'boolean'];
    }

    public function evidence()
    {
        return $this->belongsTo(Evidence::class);
    }

    public static function categories(): array
    {
        return ['mp' => 'Materia prima', 'mod' => 'Mano de obra directa', 'cif' => 'CIF aplicado', 'cif_real' => 'CIF real (control)', 'package' => 'Empaque', 'period' => 'Gasto del periodo'];
    }
}
