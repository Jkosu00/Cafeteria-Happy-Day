@if($items->hasPages())
<nav class="actions form-section" aria-label="Páginas">
@if($items->previousPageUrl())<a class="btn btn-secondary" href="{{ $items->previousPageUrl() }}">Anterior</a>@endif
<span class="meta">Página {{ $items->currentPage() }} de {{ $items->lastPage() }}</span>
@if($items->nextPageUrl())<a class="btn btn-secondary" href="{{ $items->nextPageUrl() }}">Siguiente</a>@endif
</nav>
@endif

