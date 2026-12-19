@extends('base')

@section('content')
<div class="container">
    <div class="row">
        <div class="col-xs-12 col-md-8 col-md-offset-2">
            <div class="panel panel-default">
                <div class="panel-heading">Mensa settings</div>
                <div class="panel-body">
                    <form method="POST" action="{{ route('mensa.settings.update') }}">
                        {{ csrf_field() }}
                        <div class="form-group">
                            <label for="default_food_options">Default food options</label>
                            <textarea id="default_food_options" name="default_food_options" rows="4" class="form-control">{{ old('default_food_options', $settings['default_food_options']) }}</textarea>
                        </div>
                        <div class="form-group">
                            <label for="default_location">Default location</label>
                            <input id="default_location" name="default_location" value="{{ old('default_location', $settings['default_location']) }}" class="form-control">
                        </div>
                        <div class="form-group">
                            <label for="cancellation_visibility_days">Cancellation visibility (days)</label>
                            <input id="cancellation_visibility_days" name="cancellation_visibility_days" type="number" min="0" max="30" value="{{ old('cancellation_visibility_days', $settings['cancellation_visibility_days']) }}" class="form-control">
                        </div>
                        <div class="form-group">
                            <label for="cfo_email">CFO email</label>
                            <input id="cfo_email" name="cfo_email" type="email" value="{{ old('cfo_email', $settings['cfo_email']) }}" class="form-control">
                        </div>
                        <button type="submit" class="btn btn-primary">Save settings</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
