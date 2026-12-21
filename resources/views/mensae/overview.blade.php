@extends('mensae.base')

@section('overview.content')
    @if($mensa->cancelled)
        <div class="alert alert-danger">
            Deze mensa is geannuleerd.
            @if($mensa->visible_until)
                Zichtbaar tot {{ $mensa->visible_until->format('d-m-Y H:i') }}.
            @endif
        </div>
    @endif

    <p>
        <a class="btn btn-default" href="{{ route('mensa.calendar', ['publicId' => $mensa->public_id]) }}">Add to Google Calendar</a>
        <a class="btn btn-default" href="{{ route('mensa.public', ['publicId' => $mensa->public_id]) }}">Share Mensa</a>
        <a class="btn btn-default" href="{{ route('mensa.my-signups', ['mensaId' => $mensa->id]) }}">My registrations</a>
        <a class="btn btn-default" href="{{ route('mensa.date', ['date' => $mensa->date->format('Y-m-d')]) }}">Date link</a>
    </p>

    @if($mensa->food_options)
        <div class="alert alert-info"><strong>Food options:</strong><br>{{ $mensa->food_options }}</div>
    @endif

    @if($mensa->description)
        <div class="panel panel-default"><div class="panel-body">{{ $mensa->description }}</div></div>
    @endif

    @if($mensa->closed_snapshot_at)
        <div class="alert alert-info">
            Financial state at closing: &euro;{{ number_format($mensa->closed_budget_snapshot, 2) }}
            ({{ $mensa->closed_signup_snapshot }} registrations).
            Current budget: &euro;{{ number_format($mensa->budget(), 2) }}.
        </div>
    @endif

    @if(Auth::user()->mensa_admin || Auth::user()->service_user)
        <div class="btn-group">
            @if($mensa->cancelled)
                <form method="POST" action="{{ route('mensa.workflow.uncancel', ['mensaId' => $mensa->id]) }}" style="display:inline">
                    {{ csrf_field() }}
                    <button type="submit" class="btn btn-success">Undo cancellation</button>
                </form>
            @else
                <form method="POST" action="{{ route('mensa.workflow.cancel', ['mensaId' => $mensa->id]) }}" style="display:inline">
                    {{ csrf_field() }}
                    <button type="submit" class="btn btn-danger">Cancel Mensa</button>
                </form>
            @endif
        </div>
    @endif
    @if(Auth::user()->mensa_admin)
        <form method="POST" action="{{ route('mensa.archive', ['mensaId' => $mensa->id]) }}" style="display:inline">
            {{ csrf_field() }}
            <button type="submit" class="btn btn-default">Hide Mensa</button>
        </form>
    @endif

    @php($myRegistration = $mensa->users()->where('user_id', Auth::id())->where('is_intro', false)->first())
    @if((!$myRegistration || (!$myRegistration->cooks && !$myRegistration->cook_requested)) && !$mensa->isClosed())
        <form method="POST" action="{{ route('mensa.cook.request', ['publicId' => $mensa->public_id]) }}">
            {{ csrf_field() }}
            <button type="submit" class="btn btn-default">Request to cook</button>
        </form>
    @elseif($myRegistration && $myRegistration->cook_requested)
        <div class="alert alert-info">Your cook request is awaiting admin approval.</div>
    @elseif($myRegistration && $myRegistration->cooks && $myRegistration->cook_approved_at)
        <a class="btn btn-default" href="{{ route('mensa.cook.edit', ['mensaId' => $mensa->id]) }}">Edit Mensa as cook</a>
    @endif

    <div class="alert alert-{{ $payingUsers >= config('mensa.minimum.paying_signins') ? 'success':'danger' }}">
        Er {{ ($users!=1)?'zijn':'is' }} in totaal {{ $users }} eter{{ ($users!=1)?'s':'' }}
        waarvan {{ $intros }} introduc&eacute;{{ ($intros != 1)?'s':'' }}.<br />
        {{ $vegetarians }} hiervan {{ ($vegetarians == 1)?'is':'zijn' }} vegetarisch.

        <br />
        @if($payingUsers < $mensa->settingValue('minimum.paying_signins'))
            Minimaal {{ $mensa->settingValue('minimum.paying_signins') }} (betalende) gasten zijn nodig om de mensa mogelijk te maken. Op dit moment {{ $payingUsers==1?'is':'zijn' }} het er {{ $payingUsers }}.
        @elseif($dishwashers > 1 || $payingUsers < $mensa->settingValue('minimum.second_dishwasher'))
            Het budget bedraagt &euro;{{ number_format($budget, 2) }}.<br />
            Netto bijdrage per betalende gast: &euro;{{ number_format($netPricePerPayingUser, 2) }}.
        @else
            Het budget bedraagt &euro;{{ number_format($budget, 2) }}.
            Wanneer er geen tweede afwasser gekozen wordt,
            is het budget &euro;{{ number_format($budget + $mensa->defaultBudgetPerPayingUser(), 2) }}
        @endif


        @if($mensa->extraOptions->count() > 0 && $payingUsers >= $mensa->settingValue('minimum.paying_signins'))
            <br /><br />
            <i>De hieronder genoemde prijzen zijn slechts een <u>indicatie</u> om je een idee te geven wat je budget is per optie!</i>
            @foreach($mensa->extraOptions as $extraOption)
                <br />
                Extra optie <i>{{ $extraOption->description }}</i>
                is {{ $extraOption->users()->count() }}x gekozen
                (budget van &euro;{{ number_format($extraOption->users()->whereNotIn('id', $staffIds)->count() * $extraOption->price, 2) }})
            @endforeach
            <br />
            @if($dishwashers > 1 || $payingUsers < $mensa->settingValue('minimum.second_dishwasher'))
                Dan is er nog &euro;{{ number_format($mensa->defaultBudget(), 2) }} over voor de rest.
            @else
                Dan is er nog &euro;{{ number_format($mensa->defaultBudget() - ($mensa->price - $mensa->settingValue('price_reduction.kitchen')), 2) }} over voor de rest.
                <i><small>(mits er geen tweede afwasser wordt gekozen)</small></i>
            @endif
        @endif

    </div>

    @if(count($unconfirmedUsers) > 0)
        <div class="alert alert-warning">
            Er zijn leden die hun inschrijving nooit bevestigd hebben en derhalve vanzelf uitgeschreven zijn:<br />
            @foreach($unconfirmedUsers as $unconfirmedUser)
                {{ $unconfirmedUser->user->name }}<br />
            @endforeach
        </div>
    @endif
    <div class="alert alert-info">
        Totaal aantal consumpties voor deze mensa: {{ $totalConsumptions }}.
    </div>

    <div class="alert alert-{{ $cooks ? 'success' : 'danger' }}">
        @if($cooks != 1)
            Er zijn {{ $cooks }} kokers.
        @else
            Er is {{ $cooks }} koker.
        @endif
        Huidig maximum: {{ $mensa->maxCooks() }}
    </div>


    <div class="alert alert-{{ ($dishwashers < $mensa->maxDishwashers())?'warning':'success' }}">
        @if($dishwashers != 1)
            Er zijn {{ $dishwashers }} afwassers.
        @else
            Er is {{ $dishwashers }} afwasser.
        @endif
        Huidig maximum: {{ $mensa->maxDishwashers() }}
    </div>
@endsection
