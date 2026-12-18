@extends('base')

@section('content')
<div class="container">
    <div class="row">
        <div class="col-xs-12 col-md-8 col-md-offset-2">
            <div class="panel panel-default">
                <div class="panel-heading">{{ $mensa->title }}</div>
                <div class="panel-body">
                    <p><strong>Date:</strong> {{ $mensa->all_day ? $mensa->date->format('d-m-Y') : $mensa->date->format('d-m-Y H:i') }}</p>
                    @unless($mensa->all_day)<p><strong>Closing time:</strong> {{ $mensa->closing_time->format('d-m-Y H:i') }}</p>@endunless
                    @if($mensa->location)
                        <p><strong>Location:</strong> {{ $mensa->location }}</p>
                    @endif
                    @if($mensa->description)
                        <p>{{ $mensa->description }}</p>
                    @endif
                    @if($mensa->food_options)
                        <h4>Food options</h4>
                        <p>{!! nl2br(e($mensa->food_options)) !!}</p>
                    @endif
                    @if($mensa->menuItems->isNotEmpty())
                        <h4>Menu</h4>
                        <ul>
                            @foreach($mensa->menuItems as $item)
                                <li>{{ $item->text }}</li>
                            @endforeach
                        </ul>
                    @endif
                    @if($mensa->cancelled)
                        <div class="alert alert-danger">This Mensa has been cancelled.</div>
                    @elseif($mensa->isClosed())
                        <div class="alert alert-info">Registration is closed.</div>
                    @endif
                    <a class="btn btn-default" href="{{ route('mensa.calendar', ['publicId' => $mensa->public_id]) }}">Add to Google Calendar</a>
                    @auth
                        @php($myRegistration = $mensa->users()->where('user_id', Auth::id())->where('is_intro', false)->first())
                        <a class="btn btn-default" href="{{ route('mensa.my-signups', ['mensaId' => $mensa->id]) }}">My registrations</a>
                        @if((!$myRegistration || (!$myRegistration->cooks && !$myRegistration->cook_requested)) && !$mensa->isClosed())
                            <form method="POST" action="{{ route('mensa.cook.request', ['publicId' => $mensa->public_id]) }}" style="display:inline">
                                {{ csrf_field() }}
                                <button type="submit" class="btn btn-default">Request to cook</button>
                            </form>
                        @endif
                    @endauth
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
