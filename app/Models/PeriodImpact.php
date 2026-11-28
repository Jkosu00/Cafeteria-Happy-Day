<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class PeriodImpact extends Model
{
    protected $guarded=['id'];
    public function entry() { return $this->belongsTo(Entry::class); }
    public function period() { return $this->belongsTo(Period::class); }
}

