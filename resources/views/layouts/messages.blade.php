@if(session('status'))
<div class="notice notice-good" role="status"><x-icon name="circle-check" /><span>{{ session('status') }}</span></div>
@endif
@if($errors->any())
<div class="notice notice-error" role="alert" data-error-summary tabindex="-1"><x-icon name="circle-alert" /><div><strong>Revisa los datos ingresados</strong><ul>@foreach(array_unique($errors->all()) as $error)<li>{{ $error }}</li>@endforeach</ul></div></div>
@endif

