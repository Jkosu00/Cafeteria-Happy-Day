<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class InvestmentDecision extends Model
{
    protected $guarded=['id'];
    public function alternatives() { return $this->hasMany(Alternative::class,'decision_id'); }

    public static function criteria(): array
    {
        return ['vpn_before'=>'Mayor VPN antes de impuestos','vpn_after'=>'Mayor VPN después de impuestos','cost'=>'Menor costo anual para servicio equivalente'];
    }
}

