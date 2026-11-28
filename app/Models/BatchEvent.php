<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BatchEvent extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['observed_at' => 'datetime'];
    }

    public function evidence()
    {
        return $this->belongsTo(Evidence::class);
    }

    public function loss()
    {
        return $this->hasOne(Loss::class, 'event_id');
    }

    public function successor()
    {
        return $this->hasOne(self::class, 'correction_of');
    }
}
