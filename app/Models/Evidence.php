<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Evidence extends Model
{
    protected $table = 'evidence';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['restricted' => 'boolean', 'document_date' => 'date'];
    }

    public static function kinds(): array
    {
        return ['sale' => 'Cierre o ticket', 'invoice' => 'Factura o cotización', 'book' => 'Registro contable', 'interview' => 'Entrevista formal', 'measurement' => 'Medición o fotografía', 'letter' => 'Carta de autorización', 'manual' => 'Memoria independiente', 'other' => 'Otro respaldo'];
    }
}
