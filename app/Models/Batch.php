<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Batch extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['made_on' => 'date', 'planned_controls' => 'array'];
    }

    public function recipe()
    {
        return $this->belongsTo(Recipe::class);
    }

    public function period()
    {
        return $this->belongsTo(Period::class);
    }

    public function evidence()
    {
        return $this->belongsTo(Evidence::class);
    }

    public function lines()
    {
        return $this->hasMany(BatchLine::class)->orderBy('id');
    }

    public function events()
    {
        return $this->hasMany(BatchEvent::class)->orderBy('observed_at');
    }

    public function losses()
    {
        return $this->hasMany(Loss::class);
    }

    public static function stages(): array
    {
        return ['receive' => 'Recepción', 'storage' => 'Almacenamiento', 'thaw' => 'Descongelado', 'cook' => 'Cocción', 'hold' => 'Mantenimiento en caliente', 'serve' => 'Servicio'];
    }
}
