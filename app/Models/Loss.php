<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Loss extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['abnormal' => 'boolean', 'storage_related' => 'boolean'];
    }

    public function event()
    {
        return $this->belongsTo(BatchEvent::class);
    }
}
