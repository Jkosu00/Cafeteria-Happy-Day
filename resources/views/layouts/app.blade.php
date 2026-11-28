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
@if(request()->routeIs('pos.*','stock.*')) @vite('resources/css/mostrador.css') @endif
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
                @if(auth()->user()->can('posSell',$case) || auth()->user()->can('posInspect',$case))
                <div class="nav-group"><span>OPERACIÓN</span>
                @can('posSell',$case)<a @class(['nav-item','active'=>request()->routeIs('pos.index','pos.ticket','pos.settings')]) href="{{ route('pos.index',$case) }}"><x-icon name="receipt" />Mostrador</a>@endcan
                @can('posInspect',$case)<a @class(['nav-item','active'=>request()->routeIs('pos.overview')]) href="{{ route('pos.overview',$case) }}"><x-icon name="layout-dashboard" />Control diario</a>@endcan
                </div>
                @endif
                @can('stockOperate',$case)
                <div class="nav-group"><span>COMPRAS E INVENTARIO</span>
                <a @class(['nav-item','active'=>request()->routeIs('stock.*') && !request()->routeIs('stock.suggestions')]) href="{{ route('stock.index',$case) }}"><x-icon name="folder-open" />{{ auth()->user()->can('posManage',$case) ? 'Compras e inventario' : 'Recepción y cocina' }}</a>
                @can('posManage',$case)<a @class(['nav-item','active'=>request()->routeIs('stock.suggestions')]) href="{{ route('stock.suggestions',$case) }}"><x-icon name="file-text" />Qué comprar</a>@endcan
                </div>
                @endcan
                @can('financialView',$case)
                <div class="nav-group"><span>FINANZAS</span>
                @foreach ([
                    ['Hoy','layout-dashboard','cases.show','cases.show,daily.form'],
                    ['Contabilidad','book-open','periods.index','periods.*,operations.*,entries.*,imports.*,daily.balances'],
                    ['Documentos','folder-open','evidence.index','evidence.*,inputs.*'],
                ] as [$label,$icon,$target,$active])
                    <a @class(['nav-item','active'=>request()->routeIs(...explode(',',$active))]) href="{{ route($target,$case) }}"><x-icon :name="$icon" />{{ $label }}</a>
                @endforeach
                </div>
                <div class="nav-group"><span>DECISIÓN Y RESPALDO</span>
                @foreach ([
                    ['Inversiones','chart-no-axes-combined','investment.compare','investment.*,decisions.*'],
                    ['Informes','files','reports.index','reports.*'],
                    ['Ficha del caso','building-2','cases.profile','cases.profile,cases.team'],
                ] as [$label,$icon,$target,$active])
                    <a @class(['nav-item','active'=>request()->routeIs(...explode(',',$active))]) href="{{ route($target,$case) }}"><x-icon :name="$icon" />{{ $label }}</a>
                @endforeach
                </div>
                @endcan
            @else
                <div class="nav-group"><span>ESPACIO DE TRABAJO</span><a class="nav-item active" href="{{ route('home') }}"><x-icon name="layout-dashboard" /> Expedientes</a></div>
            @endisset
        </nav>
        <div class="side-footer"><span class="small-emblem"><x-icon name="map-pin" /></span><span>Jocoro, Morazán<small>El Salvador</small></span></div>
    </aside>
    <div class="workspace-body">
        <header class="topbar">
           <div class="top-left"><span class="top-home"><x-icon name="panel-top" /></span><span>@isset($case){{ $case->name }}@else Expedientes @endisset</span></div>
           <div class="top-actions">
               <x-theme-toggle />
               @isset($case)
                   <a href="{{ route('home') }}" class="icon-button" title="Cambiar de expediente" aria-label="Cambiar de expediente"><x-icon name="repeat-2" /></a>
               @endisset
               <span class="avatar" title="{{ auth()->user()->name }}">{{ mb_strtoupper(mb_substr(auth()->user()->name,0,2)) }}</span>
               <form action="{{ route('logout') }}" method="post">@csrf<button class="icon-button" aria-label="Cerrar sesión" title="Cerrar sesión"><x-icon name="log-out" /></button></form>
           </div>
        </header>
        <main id="main" class="main">
            @include('layouts.messages')
            @yield('content')
            <footer class="main-footer"><span>Happy Day · Sistema contable y de inversión</span><span>@isset($case)@can('financialView',$case)<a href="{{ route('costs.index',$case) }}">Costeo histórico</a> · @endcan @endisset USD · Hora de El Salvador</span></footer>
        </main>
    </div>
</div>
@else
<main id="main">@yield('content')</main>
@endauth
</body>
</html>

