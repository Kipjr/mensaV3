@extends('base')
@section('content')
<div class="container">
<h2>Statistieken</h2>
<div class="panel panel-default"><div class="panel-heading">Mijn statistieken</div><div class="panel-body">
<div class="row">
<div class="col-sm-4"><strong>Inschrijvingen:</strong> {{ $personal['registrations'] }}</div>
<div class="col-sm-4"><strong>Bevestigd:</strong> {{ $personal['confirmed'] }}</div>
<div class="col-sm-4"><strong>In rekening gebracht:</strong> €{{ number_format($personal['charged'], 2, ',', '.') }}</div>
<div class="col-sm-4"><strong>Betaald:</strong> €{{ number_format($personal['paid'], 2, ',', '.') }}</div>
<div class="col-sm-4"><strong>Openstaand:</strong> €{{ number_format($personal['outstanding'], 2, ',', '.') }}</div>
<div class="col-sm-4"><strong>Consumpties:</strong> {{ $personal['consumptions'] }}</div>
<div class="col-sm-4"><strong>Kok:</strong> {{ $personal['cook_count'] }} keer</div>
<div class="col-sm-4"><strong>Afwasser:</strong> {{ $personal['dishwasher_count'] }} keer</div>
</div>

</div></div>
<div class="panel panel-default"><div class="panel-heading">Algemene statistieken</div><div class="panel-body"><div class="row">
<div class="col-sm-4"><strong>Aantal mensa's:</strong> {{ $public['dinners'] }}</div>
<div class="col-sm-4"><strong>Inschrijvingen:</strong> {{ $public['registrations'] }}</div>
<div class="col-sm-4"><strong>Gemiddelde deelname:</strong> {{ $public['average_attendance'] }}</div>
<div class="col-sm-4"><strong>Vegetarisch:</strong> {{ $public['vegetarian_registrations'] }}</div>
<div class="col-sm-4"><strong>Kokregistraties:</strong> {{ $public['cook_registrations'] }}</div>
<div class="col-sm-4"><strong>Afwasregistraties:</strong> {{ $public['dishwasher_registrations'] }}</div>
</div></div></div>
@if(auth()->user()->mensa_admin || auth()->user()->service_user)
<a class="btn btn-primary" href="{{ route('statistics.financial') }}">Financiële statistieken</a>
@endif
</div>
@endsection
