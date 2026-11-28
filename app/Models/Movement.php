<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Movement extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['occurred_on' => 'date', 'accrued_on' => 'date', 'paid_on' => 'date', 'amount' => 'decimal:2'];
    }

    public function evidence()
    {
        return $this->belongsTo(Evidence::class);
    }

    public function evidences()
    {
        return $this->belongsToMany(Evidence::class, 'movement_sources', 'movement_id', 'evidence_id');
    }

    public function dailyOperation() { return $this->hasOne(DailyOperation::class); }

    public function scopeUnresolved($query)
    {
        return $query->whereNull('excluded_at')->whereDoesntHave('entries',fn($entries)=>$entries->whereIn('status',['draft','published']));
    }

    public function entries()
    {
        return $this->hasMany(Entry::class);
    }
}
