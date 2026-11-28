<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AlternativeCheck extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['checked_on' => 'date'];
    }

    public function evidence()
    {
        return $this->belongsTo(Evidence::class);
    }
}
