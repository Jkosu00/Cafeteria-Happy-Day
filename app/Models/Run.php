<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Run extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['comparison' => 'array'];
    }

    public function scenarioVersion()
    {
        return $this->belongsTo(ScenarioVersion::class);
    }

    public function indicators()
    {
        return $this->hasMany(Indicator::class);
    }

    public function annualRows()
    {
        return $this->hasMany(AnnualRow::class)->orderBy('year');
    }

    public function replacements() { return $this->hasMany(ReplacementAnalysis::class)->latest('id'); }

    public function controls()
    {
        return $this->hasMany(Control::class);
    }
}
