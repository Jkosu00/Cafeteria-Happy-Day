<?php

namespace App\Services\Costos;

use App\Models\PeriodCost;

class CosteoPeriodo
{
    public function calculate(string $method,array $inputs): array
    {
        if ($method==='direct') {
            $unit=isset($inputs['unit_cost']) ? (float)$inputs['unit_cost'] : null;
            return ['unit'=>$unit,'total'=>null,'partial'=>null,'missing'=>$unit===null ? ['Costo por porción'] : [],
                'materials'=>null,'formula'=>'Costo unitario registrado en la fuente indicada.'];
        }
        $inventory=($inputs['material_method'] ?? 'direct')==='inventory';
        $materials=$inventory
            ? (isset($inputs['initial_material'],$inputs['purchases'],$inputs['final_material'])
                ? (float)$inputs['initial_material']+(float)$inputs['purchases']-(float)$inputs['final_material'] : null)
            : ($inputs['material'] ?? null);
        $parts=['Materia prima consumida'=>$materials,'Mano de obra directa'=>$inputs['labor'] ?? null,'Costos indirectos atribuibles'=>$inputs['overhead'] ?? null];
        if (($inputs['wip'] ?? 'no')==='yes') {
            $parts['Producción en proceso inicial']=$inputs['initial_wip'] ?? null;
            $parts['Producción en proceso final']=isset($inputs['final_wip']) ? -(float)$inputs['final_wip'] : null;
        }
        $missing=array_keys(array_filter($parts,fn($value)=>$value===null));
        $portions=$inputs['portions'] ?? null;
        $partial=array_filter($parts,fn($value)=>$value!==null)===[] ? null : array_sum($parts);
        $total=$missing ? null : $partial;
        if (!$portions) $missing[]='Porciones terminadas';
        return [
            'unit'=>$total!==null && $total>=0 && $portions ? $total/$portions : null,
            'total'=>$total,'partial'=>$partial,'missing'=>$missing,'materials'=>$materials,
            'formula'=>'(Materia prima consumida + mano de obra + indirectos + proceso inicial − proceso final) ÷ porciones terminadas.',
        ];
    }

    public function snapshot(?PeriodCost $record): ?array
    {
        if (!$record) return null;
        $file=$record->evidence;
        return [
            'id'=>$record->id,'period'=>$record->period->label(),'nature'=>$record->nature,'method'=>$record->method,'origin'=>$record->origin,
            'note'=>$record->note,'inputs'=>$record->inputs,'updated_at'=>$record->updated_at->toISOString(),
            'result'=>$this->calculate($record->method,$record->inputs),
            'evidence'=>$file ? $file->only(['id','kind','title','origin','locator','sha256']) : null,
        ];
    }
}

