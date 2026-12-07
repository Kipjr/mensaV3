@extends('base')

@section('content')
    <div class="container">
        <div class="row">
            <div class="col-xs-12">
                <form method="POST" action="{{ $action }}" class="panel panel-warning">
                    <div class="panel-heading">{{ $title }}</div>
                    <div class="panel-body">
                        <p>{{ $message }}</p>
                        {{ csrf_field() }}
                        <button type="submit" class="btn btn-primary">{{ $button }}</button>
                        <a href="{{ route('home') }}" class="btn btn-default">Annuleren</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection
