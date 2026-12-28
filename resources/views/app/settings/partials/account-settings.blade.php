<div class="card mt-5">
    <div class="card-header">
        @lang('settings.account_settings')
    </div>
    <div class="card-body">

        <form action="{{ route('save-settings-account') }}" method="POST">
            @csrf

            <div class="mb-4">
                <label class="form-label" for="username">
                    @lang('user.username')
                </label>
                <input type="text" name="name" id="name" required
                    class="form-control{{ $errors->has('name') ? ' is-invalid' : '' }}"
                    placeholder="@lang('placeholder.username')" value="{{ old('name') ?: $user->name }}">
                @if ($errors->has('name'))
                    <p class="invalid-feedback" role="alert">
                        {{ $errors->first('name') }}
                    </p>
                @endif
            </div>

            <div class="mb-4">
                <label class="form-label" for="email">
                    @lang('user.email')
                </label>
                <input type="text" name="email" id="email" required
                    @if(env('APP_DEMO')) disabled @endif
                    @if(config('auth.sso.enabled') === true) readonly @endif
                    class="form-control{{ $errors->has('email') ? ' is-invalid' : '' }}"
                    placeholder="@lang('placeholder.email')" value="{{ config('auth.sso.enabled') === true ? $user->email : (old('email') ?: $user->email) }}">
                @if ($errors->has('email'))
                    <p class="invalid-feedback" role="alert">
                        {{ $errors->first('email') }}
                    </p>
                @endif
                @if(config('auth.sso.enabled') === true)
                    <p class="form-text text-pale small">@lang('settings.email_locked_by_sso')</p>
                @endif
            </div>

            <button type="submit" class="btn btn-primary">
                <x-icon.save class="me-2"/> @lang('settings.save_settings')
            </button>

        </form>

    </div>
</div>
