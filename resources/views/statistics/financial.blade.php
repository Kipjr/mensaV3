@extends('base')
@section('content')
<div class="container">
<h2>Financiële statistieken</h2>
<div class="panel panel-default"><div class="panel-heading">Totaal</div><div class="panel-body"><div class="row">
<div class="col-sm-4"><strong>In rekening gebracht:</strong> €{{ number_format($total['charged'], 2, ',', '.') }}</div>
<div class="col-sm-4"><strong>Ontvangen:</strong> €{{ number_format($total['paid'], 2, ',', '.') }}</div>
<div class="col-sm-4"><strong>Openstaand:</strong> €{{ number_format($total['outstanding'], 2, ',', '.') }}</div>
</div></div></div>
<table class="table table-striped"><thead><tr><th>Mensa</th><th>Datum</th><th>Inschrijvingen</th><th>In rekening gebracht</th><th>Ontvangen</th></tr></thead><tbody>
@forelse($byDinner as $dinner)
<tr><td>{{ $dinner['title'] }}</td><td>{{ formatDate($dinner['date']) }}</td><td>{{ $dinner['registrations'] }}</td><td>€{{ number_format($dinner['charged'], 2, ',', '.') }}</td><td>€{{ number_format($dinner['paid'], 2, ',', '.') }}</td></tr>
@empty
<tr><td colspan="5">Geen gegevens gevonden.</td></tr>
@endforelse
</tbody></table>
</div>
@endsection
