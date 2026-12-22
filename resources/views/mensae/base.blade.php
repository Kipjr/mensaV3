@extends('base')

@section('styles')
    @parent
    <link rel="stylesheet" href="{{ asset('css/admin.css') }}" />
@endsection

@section('content')
    <div class="container mensa-overview">
        <div class="row">
            <div class="col-xs-12 admin">
                <div class="panel panel-default">
                    <div class="panel-heading">Overzicht van de mensa op {{ formatDate($mensa->date) }}</div>
                    <div class="panel-body">
                        <div class="btn-group btn-group-justified">
                            @if(!$mensa->closed && $mensa->max_users > 0)
                                @if(Auth::user()->mensa_admin || Auth::user()->service_user)
                                    <a href="{{ route('mensa.newsignin', ['mensaId' => $mensa->id]) }}" class="btn btn-default">Iemand inschrijven</a>
                                    <a href="{{ route('mensa.edit', ['mensaId' => $mensa->id]) }}" class="btn btn-default">Mensagegevens wijzigen</a>
                                @endif
                            @else
                                @admin
                                    <a href="{{ route('mensa.open', ['mensaId' => $mensa->id]) }}" class="btn btn-default">Mensa openen voor wijzigingen</a>
                                @else
                                    <span class="btn btn-default disabled">Mensa is gesloten en kan niet meer gewijzigd worden!</span>
                                @endadmin
                            @endif
                            @admin
                                <a href="{{ route('mensa.printstate', ['mensaId' => $mensa->id]) }}" class="btn btn-default">Mensastaat printen</a>
                            @endadmin
                            @if(!$mensa->closed && $mensa->max_users > 0 && (Auth::user()->mensa_admin || Auth::user()->service_user))
                                <form method="POST" action="{{ route('mensa.workflow.cancel', ['mensaId' => $mensa->id]) }}" style="display:inline">
                                    {{ csrf_field() }}
                                    <button type="submit" class="btn btn-default">Mensa annuleren</button>
                                </form>
                            @endif
                        </div>
                    </div>
                    <div class="panel-body">
                        <ul class="nav nav-tabs">
                            <li{!! Route::is('mensa.overview') ? ' class="active"' : '' !!}>
                                <a href="{{ route('mensa.overview', ['mensaId' => $mensa->id]) }}">Samenvatting</a>
                            </li>
                            <li{!! Route::is('mensa.signins') ? ' class="active"' : '' !!}>
                                <a href="{{ route('mensa.signins', ['mensaId' => $mensa->id]) }}">Inschrijvingen</a>
                            </li>
                            @admin
                                <li{!! Route::is('mensa.logs') ? ' class="active"' : '' !!}>
                                    <a href="{{ route('mensa.logs', ['mensaId' => $mensa->id]) }}">Logs</a>
                                </li>
                            @endadmin
                        </ul>
                    </div>
                    <div class="panel-body">
                        @yield('overview.content')
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection