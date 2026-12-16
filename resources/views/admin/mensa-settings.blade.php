@extends('base')

@section('content')
<div class="container">
    <h2>Mensa-instellingen</h2>
    <form method="POST" action="{{ route('admin.mensa-settings.update') }}">
        @csrf
        @foreach($groups as $group => $settings)
            <div class="panel panel-default">
                <div class="panel-heading">{{ $group }}</div>
                <div class="panel-body">
                    @foreach($settings as $key => $setting)
                        <div class="form-group">
                            <label for="{{ $key }}">{{ $key }}</label>
                            <div class="input-group">
                                <input class="form-control" id="{{ $key }}" name="settings[{{ $key }}]"
                                    type="{{ in_array($setting['type'], ['number', 'integer', 'time', 'email']) ? ($setting['type'] === 'integer' ? 'number' : $setting['type']) : 'text' }}"
                                    value="{{ $setting['type'] === 'secret' ? '' : old('settings.'.$key, $setting['value']) }}"
                                    @if($setting['type'] === 'integer') step="1" min="0" @elseif($setting['type'] === 'number') step="0.01" min="0" @endif
                                    @if($setting['type'] === 'secret') placeholder="Leeg laten om huidige waarde te behouden" autocomplete="new-password" @endif>
                                <span class="input-group-addon" title="@foreach($setting['history'] as $entry){{ $entry['time']->format('Y-m-d H:i:s') }} — {{ $entry['user'] }} — {{ $entry['old'] }} → {{ $entry['value'] }}&#10;@endforeach">i</span>
                            </div>
                            @error('settings.'.$key)<span class="help-block text-danger">{{ $message }}</span>@enderror
                            @if($setting['history']->isNotEmpty())
                                <details>
                                    <summary>Wijzigingsgeschiedenis ({{ $setting['history']->count() }})</summary>
                                    <ul>
                                        @foreach($setting['history'] as $entry)
                                            <li>{{ $entry['time']->format('Y-m-d H:i:s') }} — {{ $entry['user'] }} — {{ $entry['old'] }} → {{ $entry['value'] }}</li>
                                        @endforeach
                                    </ul>
                                </details>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
        @endforeach

        <div class="panel panel-info">
            <div class="panel-heading">Berekeningsregels</div>
            <div class="panel-body">
                <p><strong>Netto bijdrage per betalende gast:</strong> €{{ number_format($calculation['netContribution'], 2, ',', '.') }} (standaardprijs minus keuken- en afwasaftrek).</p>
                <p><strong>Minimumregistraties:</strong> {{ $calculation['minimumGuests'] }} betalende gasten.</p>
                <p><strong>Consumpties bij minimum:</strong> {{ $calculation['cookConsumptions'] }} per kok en {{ $calculation['dishwasherConsumptions'] }} per afwasser (één afwasser als rekenvoorbeeld).</p>
                <p><strong>Basisbudget:</strong> aantal betalende gasten × netto bijdrage.</p>
                <p><strong>Kokconsumpties:</strong> min(basis + floor(betalende gasten / gasten per extra consumptie), maximum).</p>
                <p><strong>Afwasconsumpties:</strong> min(basis + floor(floor(betalende gasten / verdeelfactor) / aantal afwassers), maximum).</p>
                <p><strong>Minimum:</strong> minimaal aantal betalende inschrijvingen. Extra kok en afwasser volgen hun eigen ingestelde drempel.</p>
            </div>
        </div>

        <button type="submit" class="btn btn-primary">Instellingen opslaan</button>
    </form>
</div>
@endsection
