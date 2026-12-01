<!doctype html>
<html lang="es-SV">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#f7f7f1">
@include('layouts.theme-head')
<title>@yield('title', 'Inicio') · Happy Day</title>
@vite(['resources/css/happy-day.css','resources/css/jornada.css','resources/js/happy-day.js'])
@isset($case)
@if(request()->routeIs('pos.*','stock.*','accounting.home')) @vite('resources/css/mostrador.css') @endif
@endisset
</head>
<body>
<a class="skip" href="#main">Saltar al contenido</a>
@auth
<div class="workspace">
    <aside class="sidebar hd-workspace-nav" aria-label="Menú de trabajo">
        <a class="brand" href="{{ isset($case) ? route('cases.show',$case) : route('home') }}">
            <span class="brand-symbol"><x-icon name="coffee" /></span><span><strong>Happy Day</strong><small>CAFETERÍA</small></span>
        </a>
        <button class="nav-toggle btn btn-secondary" type="button" data-bs-toggle="collapse" data-bs-target="#app-navigation" aria-expanded="false" aria-controls="app-navigation"><x-icon name="menu" /> Menú</button>
        <nav class="app-navigation collapse" id="app-navigation">
            @isset($case)
                @php($groups = [
                    'Operación' => [
                        ['posSell','Mostrador','receipt','pos.index','pos.index,pos.ticket'],
                        [auth()->user()->can('posSell',$case) ? 'posSell' : 'kitchenWork','Pedidos de clientes','clock-3','orders.index','orders.*'],
                    ],
                    'Inventario y cocina' => [
                        ['stockRead','Compras e inventario','folder-open','stock.index','stock.index,stock.order,stock.trace,stock.history,stock.preparation'],
                        [auth()->user()->can('posSell',$case) ? 'posSell' : 'stockRead','Consignaciones','file-text','stock.consignments','stock.consignments'],
                        ['posManage','Qué comprar','file-text','stock.suggestions','stock.suggestions'],
                        ['posManage','Catálogo y proveedores','folder-open','stock.catalog','stock.catalog'],
                    ],
                    'Administración' => [
                        ['stockValue','Panel gerencial','chart-no-axes-combined','management.index','management.index'],
                        ['posManage','Resumen del negocio','layout-dashboard','pos.overview','pos.overview'],
                        ['posManage','Configurar cajas','panel-top','pos.settings','pos.settings'],
                        ['manage','Accesos del equipo','building-2','cases.team','cases.team'],
                    ],
                    'Contabilidad' => [
                        ['account','Pendientes de conciliación','layout-dashboard','accounting.home','accounting.home'],
                        ['bookRead','Libros y períodos','book-open','periods.index','periods.*,operations.*,entries.*,imports.*'],
                        ['account','Saldos y proveedores','file-text','daily.balances','daily.balances'],
                        ['account','Archivo y documentos','files','evidence.index','evidence.*,inputs.*'],
                    ],
                    'Inversión y revisión' => [
                        ['evaluate','Decisiones de inversión','chart-no-axes-combined','investment.index','investment.index,decisions.*'],
                        ['decisionRead','Comparar alternativas','chart-no-axes-combined','investment.compare','investment.compare'],
                        ['costRead','Costos por lote','book-open','costs.index','costs.*'],
                        ['reportRead',auth()->user()->can('review',$case) ? 'Expediente de defensa' : 'Informes','files','reports.index','reports.*'],
                        ['review','Evidencias de revisión','folder-open','evidence.index','evidence.*'],
                        ['profileRead','Datos del negocio','building-2','cases.profile','cases.profile'],
                    ],
                ])
                @foreach($groups as $group=>$links)
                    @php($allowed=collect($links)->filter(fn ($link) => auth()->user()->can($link[0],$case)))
                    @if($allowed->isNotEmpty())
                    <div class="nav-group"><span>{{ mb_strtoupper($group) }}</span>
                    @foreach($allowed as [$ability,$label,$icon,$target,$active])
                    <a @if(request()->routeIs(...explode(',',$active))) aria-current="page" @endif @class(['nav-item','active'=>request()->routeIs(...explode(',',$active))]) href="{{ route($target,$case) }}"><x-icon :name="$icon" />{{ $label }}</a>
                    @endforeach
                    </div>
                    @endif
                @endforeach
            @endisset
        </nav>
        <div class="side-footer"><span class="small-emblem"><x-icon name="map-pin" /></span><span>Jocoro, Morazán<small>El Salvador</small></span></div>
    </aside>
    <div class="workspace-body">
        <header class="topbar">
           <div class="top-left"><span class="top-home"><x-icon name="panel-top" /></span><span>Cafetería Happy Day</span>
               @if(config('happyday.instance_label'))
                   <span class="instance-label">{{ config('happyday.instance_label') }}</span>
               @endif
           </div>
           <div class="top-actions">
               <x-theme-toggle />
               @isset($case)
                   <a href="{{ route('asistente.index',$case) }}" class="btn btn-secondary" @if(request()->routeIs('asistente.*')) aria-current="page" @endif>Ayuda</a>
                   @if(\App\Support\BusinessWorkspace::technical())<a href="{{ route('home') }}" class="icon-button" title="Cambiar espacio" aria-label="Cambiar espacio"><x-icon name="repeat-2" /></a>@endif
                   <a href="{{ route('account.password.form',$case) }}" class="icon-button" title="Mi contraseña" aria-label="Mi contraseña"><x-icon name="lock-keyhole" /></a>
               @endisset
               <span class="avatar" title="{{ auth()->user()->name }}">{{ mb_strtoupper(mb_substr(auth()->user()->name,0,2)) }}</span>
               <form action="{{ route('logout') }}" method="post">@csrf<button class="icon-button" aria-label="Cerrar sesión" title="Cerrar sesión"><x-icon name="log-out" /></button></form>
           </div>
        </header>
        <main id="main" class="main">
            @include('layouts.messages')
            @yield('content')
            <footer class="main-footer"><span>Cafetería Happy Day</span><span>USD · Hora de El Salvador</span></footer>
        </main>
    </div>
</div>
@else
<main id="main">@yield('content')</main>
@endauth
</body>
</html>

