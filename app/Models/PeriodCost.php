<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class PeriodCost extends Model
{
    protected $guarded=['id'];
    protected function casts(): array { return ['inputs'=>'array']; }
    public function period() { return $this->belongsTo(Period::class); }
    public function evidence() { return $this->belongsTo(Evidence::class); }
}

