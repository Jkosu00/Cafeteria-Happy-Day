<table><thead><tr><th scope="col">Alternativa</th><th class="num" scope="col">VPN USD</th><th class="num" scope="col">TIR %</th><th class="num" scope="col">CAUE USD/año</th><th class="num" scope="col">B/C</th><th class="num" scope="col">VPN fiscal USD</th></tr></thead><tbody>
@foreach($data['alternatives'] as $code=>$row)
<tr><th scope="row">{{ $row['name'] }}</th>
@foreach(['vpn','tir','caue','bc'] as $key)<td class="num">{{ isset($row['before'][$key]) || ($key==='caue' && isset($row['cost']['caue'])) ? number_format((float)($key==='caue' ? ($row['cost']['caue'] ?? $row['before']['caue']) : $row['before'][$key]),$key==='bc' ? 3 : 2) : ($row['before']===null ? 'Pendiente' : 'Indeterminado') }}</td>@endforeach
<td class="num">{{ isset($row['after']['vpn']) ? number_format((float)$row['after']['vpn'],2) : 'Pendiente' }}</td></tr>
@endforeach
</tbody></table>

