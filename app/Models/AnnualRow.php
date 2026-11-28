<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AnnualRow extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['data' => 'array'];
    }

    public $timestamps = false;
}
