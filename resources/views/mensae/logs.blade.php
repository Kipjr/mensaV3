@extends('mensae.base')

@section('styles')
    @parent
    <link rel="stylesheet" href="{{ asset('css/logs.css') }}" />
@endsection

@section('overview.content')
    <table class="table table-striped responsive-table logs">
        <thead>
        <tr>
            <th>Door</th>
            <th style="width: 100%;">Beschrijving</th>
            <th>Datum</th>
        </tr>
        </thead>
        <tbody>
        @forelse($logs as $log)
            <tr>
                <td style="white-space: nowrap;">{{ ($log->user != null)?$log->user->name:'' }}</td>
                <td>{{ $log->description }}</td>
                <td style="white-space: nowrap;">{{ formatDate($log->created_at) }}</td>
            </tr>
        @empty
            <tr>
                <td colspan="3">Geen logs gevonden!</td>
            </tr>
        @endforelse
        </tbody>
    </table>
@endsection

@if(isset($auditLogs) && $auditLogs->isNotEmpty())
    <h3>Audit history</h3>
    <table class="table table-striped">
        <thead><tr><th>Time</th><th>Actor</th><th>Event</th><th>Before</th><th>After</th></tr></thead>
        <tbody>
        @foreach($auditLogs as $audit)
            <tr>
                <td>{{ $audit->created_at }}</td>
                <td>{{ $audit->actor?->name ?? 'System' }}</td>
                <td>{{ $audit->event }}</td>
                <td><pre>{{ json_encode($audit->before, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre></td>
                <td><pre>{{ json_encode($audit->after, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre></td>
            </tr>
        @endforeach
        </tbody>
    </table>
@endif
