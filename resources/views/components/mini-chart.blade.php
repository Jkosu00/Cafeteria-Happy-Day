@props(['type'=>'bar','labels'=>[],'series'=>[],'title','units'=>'USD'])
<div class="hd-chart-frame" data-hd-chart='{{ json_encode(["type"=>$type,"labels"=>$labels,"series"=>$series,"units"=>$units],JSON_THROW_ON_ERROR) }}'>
<canvas role="img" aria-label="{{ $title }} · {{ $units }}"></canvas>
</div>
<details class="hd-chart-table"><summary>Ver datos de la gráfica</summary>
<div class="table-wrap"><table><thead><tr><th scope="col">Referencia</th>@foreach($series as $item)<th class="num" scope="col">{{ $item['label'] }} · {{ $units }}</th>@endforeach</tr></thead><tbody>
@foreach($labels as $i=>$label)<tr><th scope="row">{{ $label }}</th>@foreach($series as $item)<td class="num">{{ ($item['values'][$i] ?? null)===null ? 'Pendiente' : number_format($item['values'][$i],2) }}</td>@endforeach</tr>@endforeach
</tbody></table></div></details>

