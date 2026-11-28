<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ScenarioVersion extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['snapshot' => 'array'];
    }

    public function period()
    {
        return $this->belongsTo(Period::class);
    }
}
