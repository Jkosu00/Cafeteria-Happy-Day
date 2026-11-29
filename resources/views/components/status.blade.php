@props(['value'])
@php
$labels = ['open'=>['good','Abierto','circle-check'],'review'=>['warm','En revisión','clock-3'],'closed'=>['good','Cerrado','lock-keyhole'],'draft'=>['warm','Borrador','file-pen-line'],'published'=>['good','Publicado','circle-check'],'discarded'=>['warm','Descartado','archive'],'pending'=>['warm','Pendiente','clock-3'],'documented'=>['good','Documentado','file-check-2'],'estimated'=>['warm','Estimado','flask-conical'],'verified'=>['good','Verificado','shield-check'],'preliminary'=>['warm','Preliminar','clock-3'],'pass'=>['good','Cumple','circle-check'],'fail'=>['bad','Incumple','circle-x']];
$labels += ['confirmed'=>['neutral','Confirmado','circle-check'],'preparing'=>['warm','En preparación','clock-3'],
    'ready'=>['good','Listo','circle-check'],'delivered'=>['neutral','Entregado','circle-check'],'cancelled'=>['bad','Cancelado','circle-x']];
foreach (\App\Services\Operacion\Kardex::LOT_STATES as $state=>$text) {
    $tone = match ($state) {'expired','blocked'=>'bad','soon','empty'=>'warm','available'=>'good',default=>'neutral'};
    $labels[$state] = [$tone,$text,$tone==='bad' || $tone==='warm' ? 'circle-alert' : 'circle'];
}
[$tone,$label,$icon] = $labels[$value] ?? ['neutral',$value,'circle'];
@endphp
<span {{ $attributes->class(['badge','badge-'.$tone]) }}><x-icon :name="$icon" />{{ $label }}</span>

