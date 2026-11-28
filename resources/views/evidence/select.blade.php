<label>{{ $fieldLabel ?? 'Evidencia disponible' }}
<select name="{{ $field }}" @required($required ?? false)><option value="">Selecciona un respaldo</option>
@foreach($files as $file)<option value="{{ $file->id }}" @selected(($selected ?? null)==$file->id)>#{{ $file->id }} · {{ $file->title }}</option>@endforeach
</select></label>

