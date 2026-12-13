{{-- Flash messages are plain text and always escaped, as they may contain user input like names or URLs --}}
@foreach (session('flash_notification', []) as $message)
    <div class="alert alert-{{ $message['level'] }}" role="alert">
        {{ $message['message'] }}
    </div>
@endforeach
@php(session()->forget('flash_notification'))

@if (session('duplicate_links'))
    <div class="alert alert-warning" role="alert">
        {{ trans('link.duplicates_found') }}
        @foreach (session('duplicate_links') as $duplicate)
            <a href="{{ $duplicate['url'] }}">{{ $duplicate['label'] }}</a>{{ $loop->last ? '' : ',' }}
        @endforeach
    </div>
@endif

@if ($errors->any())
    <div class="alert alert-danger">
        <ul class="mb-0 list-unstyled">
            @foreach (array_unique($errors->all()) as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif
