<div class="actions action-line no-print">
<a class="btn {{ request()->routeIs('periods.show') ? 'btn-primary' : 'btn-secondary' }}" href="{{ route('periods.show',[$case,$period]) }}"><x-icon name="book-open" /> Diario</a>
<a class="btn {{ request()->routeIs('periods.ledger') ? 'btn-primary' : 'btn-secondary' }}" href="{{ route('periods.ledger',[$case,$period]) }}"><x-icon name="columns-2" /> Cuenta T</a>
<a class="btn {{ request()->routeIs('periods.worksheet') ? 'btn-primary' : 'btn-secondary' }}" href="{{ route('periods.worksheet',[$case,$period]) }}"><x-icon name="table-2" /> Hoja y estados</a>
<a class="btn {{ request()->routeIs('periods.cost') ? 'btn-primary' : 'btn-secondary' }}" href="{{ route('periods.cost',[$case,$period]) }}"><x-icon name="calculator" /> Costos del periodo</a>
@can('account',$case)
@if($period->status==='open')<a class="btn btn-secondary" href="{{ route('imports.index',[$case,$period]) }}"><x-icon name="file-up" /> Importar</a>@endif
@endcan
</div>

