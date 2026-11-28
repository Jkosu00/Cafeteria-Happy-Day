<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class ReplacementAnalysis extends Model
{
    protected $guarded=['id'];
    protected function casts(): array { return ['inputs'=>'array','results'=>'array']; }
    public function evidence() { return $this->belongsTo(Evidence::class); }
}

