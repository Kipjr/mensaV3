@extends('base')

@section('content')
<div class="container">
    <div class="row">
        <div class="col-xs-12 col-md-8 col-md-offset-2">
            <div class="panel panel-default">
                <div class="panel-heading">Edit Mensa as cook</div>
                <div class="panel-body">
                    <form method="POST" action="{{ route('mensa.cook.edit', ['mensaId' => $mensa->id]) }}">
                        {{ csrf_field() }}
                        <div class="form-group">
                            <label for="title">Title</label>
                            <input id="title" name="title" class="form-control" required maxlength="191" value="{{ old('title', $mensa->title) }}">
                        </div>
                        <div class="form-group">
                            <label for="description">Description</label>
                            <textarea id="description" name="description" rows="4" class="form-control">{{ old('description', $mensa->description) }}</textarea>
                        </div>
                        <fieldset>
                            <legend>Menu</legend>
                            @foreach(old('menu', $mensa->menuItems->pluck('text')->all()) as $index => $item)
                                <div class="form-group">
                                    <input name="menu[{{ $index }}]" class="form-control" maxlength="191" value="{{ $item }}">
                                </div>
                            @endforeach
                            <div class="form-group">
                                <label for="menu-new">Add menu item</label>
                                <input id="menu-new" name="menu[]" class="form-control" maxlength="191">
                            </div>
                        </fieldset>
                        <button type="submit" class="btn btn-primary">Save</button>
                    </form>
                    <form method="POST" action="{{ route('mensa.cook.confirm', ['mensaId' => $mensa->id]) }}" class="top-buffer">
                        {{ csrf_field() }}
                        <button type="submit" class="btn btn-success">Confirm cook details and lock editing</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
