<table><thead><tr><th>Alternativa</th><th class="num">VPN USD</th><th class="num">TIR %</th><th class="num">CAUE USD/año</th><th class="num">B/C</th><th class="num">VPN fiscal USD</th></tr></thead><tbody>
@foreach($data['alternatives'] as $code=>$row)
<tr><th>{{ $row['name'] }}</th>
@foreach(['vpn','tir','caue','bc'] as $key)<td class="num">{{ isset($row['before'][$key]) || ($key==='caue' && isset($row['cost']['caue'])) ? number_format((float)($key==='caue' ? ($row['cost']['caue'] ?? $row['before']['caue']) : $row['before'][$key]),$key==='bc' ? 3 : 2) : ($row['before']===null ? 'Pendiente' : 'Indeterminado') }}</td>@endforeach
<td class="num">{{ isset($row['after']['vpn']) ? number_format((float)$row['after']['vpn'],2) : 'Pendiente' }}</td></tr>
@endforeach
</tbody></table>

