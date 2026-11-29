<?php

namespace App\Services\Operacion;

use Illuminate\Support\Collection;

final class AnalisisMenu
{
    public function evaluate(Collection $catalog, Collection $activity): array
    {
        $byItem = $activity->keyBy('id');
        $rows = $catalog->map(function ($product) use ($byItem) {
            $line = $byItem->get($product->id);
            $revenue = (int) ($line->revenue ?? 0);
            $cost = (int) ($line->cost ?? 0);
            $waste = (int) ($line->waste ?? 0);
            $covered = $line && $line->covered == $line->lines;
            $gross = $revenue-$cost;
            return (object) [
                'id'=>$product->id,'name'=>$product->name,'family'=>$product->family,'sold'=>(string)($line->sold ?? '0'),
                'revenue'=>$revenue,'cost'=>$cost,'discount'=>(int)($line->discount ?? 0),'refund'=>(int)($line->refunds ?? 0),
                'share'=>null,'perUnit'=>null,
                'gross'=>$gross,'waste'=>$waste,'contribution'=>$gross-$waste,'covered'=>$covered,
                'percent'=>$covered && $revenue>0 ? bcdiv(bcmul((string)$gross,'100'),(string)$revenue,2) : null,
                'class'=>$line ? 'Base insuficiente' : 'Sin ventas',
            ];
        });
        $eligible = $rows->filter(fn ($r) => $r->covered && bccomp($r->sold,'0',4)>0 && $r->revenue>0);
        $units = $eligible->reduce(fn ($sum,$r)=>bcadd($sum,$r->sold,4),'0');
        $contribution = (string)$eligible->sum('contribution');
        $size = $eligible->count()+$rows->where('class','Sin ventas')->count();
        $enough = $eligible->count() >= 2;
        foreach ($eligible as $r) {
            $r->share = bcdiv(bcmul($r->sold,'100',4),$units,2);
            $r->perUnit = bcdiv((string)$r->contribution,bcmul($r->sold,'100',4),4);
            if (!$enough) continue;
            $popular = bccomp(bcmul($r->sold,(string)(10*$size),4),bcmul($units,'7',4),4)>=0;
            $high = bccomp(bcmul((string)$r->contribution,$units,4),bcmul($contribution,$r->sold,4),4)>=0;
            $r->class = $popular ? ($high ? 'Estrellas' : 'Caballos de batalla') : ($high ? 'Enigmas' : 'Perros');
        }
        return ['rows'=>$rows,'average'=>$enough ? bcdiv($contribution,bcmul($units,'100',4),4) : null,
            'threshold'=>$enough ? bcdiv('70',(string)$size,2) : null];
    }

    public function scenario(string $units, int $income, int $variable, int $fixed, array $input): array
    {
        $factor = fn ($key)=>bcdiv(bcadd('100',(string)($input[$key] ?? 0),2),'100',4);
        $sales = bcmul((string)$income,$factor('price'),4);
        $cost = bcmul((string)$variable,$factor('cost'),4);
        $margin = bcsub($sales,$cost,4);
        $result = ['money'=>null,'units'=>null,'points'=>[],'status'=>'Falta una mezcla con ventas positivas.'];
        if ($income<=0 || bccomp($units,'0',4)<=0) return $result;
        if ($fixed<0 || $variable<0) return array_replace($result,['status'=>'Revisa los costos negativos del período.']);
        $result['unitMargin'] = bcdiv($margin,bcmul($units,'100',4),4);
        $result['ratio'] = bccomp($sales,'0',4)>0 ? bcdiv(bcmul($margin,'100',4),$sales,2) : null;
        $result['status'] = 'El margen de contribución es cero o negativo.';
        if (bccomp($margin,'0',4)>0) {
            // Round both thresholds upwards so the published target covers fixed costs.
            $ceilRatio = static function (string $numerator,string $denominator): string {
                $whole = bcdiv($numerator,$denominator,0);
                return bccomp(bcmul($whole,$denominator,4),$numerator,4)<0 ? bcadd($whole,'1',0) : $whole;
            };
            $result['money'] = $ceilRatio(bcmul((string)$fixed,$sales,4),$margin);
            $result['units'] = $ceilRatio(bcmul((string)$fixed,$units,4),$margin);
            $result['status'] = 'Equilibrio con mezcla constante';
        }
        foreach (['Sin ventas'=>'0','Mitad del volumen'=>bcdiv($factor('volume'),'2',5),'Volumen simulado'=>$factor('volume')] as $label=>$volume) {
            $revenue = Dinero::rounded(bcmul($sales,$volume,9));
            $total = $fixed + Dinero::rounded(bcmul($cost,$volume,9));
            $result['points'][] = ['label'=>$label,'units'=>bcmul($units,$volume,4),'income'=>$revenue,'total'=>$total,'result'=>$revenue-$total];
        }
        return $result;
    }
}
