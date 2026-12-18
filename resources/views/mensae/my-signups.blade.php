@extends('base')

@section('content')
<div class="container">
    <h2>My registrations: {{ $mensa->title }}</h2>
    @if($mensa->isClosed())
        <div class="alert alert-info">This Mensa is closed. Registration details can no longer be changed.</div>
    @endif
    @forelse($registrations as $registration)
        <div class="panel panel-default">
            <div class="panel-body">
                <strong>{{ $registration->is_intro ? 'Introduction' : 'My registration' }}</strong>
                <p>Allergies: {{ $registration->allergies ?: 'None' }}</p>
                <p>Extra information: {{ $registration->extra_info ?: 'None' }}</p>
                @if(!$mensa->isClosed())
                    <a class="btn btn-default" href="{{ route('mensa.editsignin', ['mensaId' => $mensa->id, 'userId' => $registration->id]) }}">Edit</a>
                @endif
            </div>
        </div>
    @empty
        <p>You have no active registrations for this Mensa.</p>
    @endforelse
</div>
@endsection
