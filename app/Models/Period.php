<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Period extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date', 'review_required'=>'boolean'];
    }

    public function impacts() { return $this->hasMany(PeriodImpact::class); }

    public function entries()
    {
        return $this->hasMany(Entry::class);
    }

    public function reconciliations()
    {
        return $this->hasMany(Reconciliation::class);
    }

    public function label(): string
    {
        return $this->starts_on->locale('es')->translatedFormat('F Y');
    }
}
