<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Control extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['within_tolerance' => 'boolean'];
    }

    public function evidence()
    {
        return $this->belongsTo(Evidence::class);
    }
}
