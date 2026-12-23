@extends('layouts.app')

@section('content')

    @include('models.tags.partials.show.details')
    @include('models.tags.partials.show.links')
    @includeWhen($history !== null, 'models.tags.partials.show.history')

@endsection
