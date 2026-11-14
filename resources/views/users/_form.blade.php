@if ($errors->any())
    <div class="alert alert-danger" role="alert">Please check the highlighted fields and try again.</div>
@endif
<div class="dash-field-grid">
    @foreach (['name' => 'Full name', 'email' => 'Email address'] as $field => $label)
        <div>
            <label class="form-label" for="{{ $field }}">{{ $label }}</label>
            <input id="{{ $field }}" name="{{ $field }}" type="{{ $field === 'email' ? 'email' : 'text' }}"
                   class="form-control @error($field) is-invalid @enderror" value="{{ old($field, $user->{$field}) }}" required maxlength="255"
                   autocomplete="{{ $field === 'email' ? 'email' : 'name' }}"
                   aria-invalid="{{ $errors->has($field) ? 'true' : 'false' }}"
                   @if ($errors->has($field)) aria-describedby="{{ $field }}-error" @endif>
            @error($field)<div id="{{ $field }}-error" class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
    @endforeach
    <div class="dash-field-wide">
        <label class="form-label" for="role">Staff role</label>
        <select class="form-select @error('role') is-invalid @enderror" name="role" id="role" required
                aria-describedby="role-help{{ $errors->has('role') ? ' role-error' : '' }}"
                aria-invalid="{{ $errors->has('role') ? 'true' : 'false' }}">
            @foreach ($user::STAFF_ROLE_LABELS as $value => $label)
                <option value="{{ $value }}" @selected(old('role', $user->role) === $value)
                        @disabled($user->exists && $user->is(auth()->user()) && $value !== 'admin')>{{ $label }}</option>
            @endforeach
        </select>
        <div id="role-help" class="form-text">
            @if ($user->exists && $user->is(auth()->user()))
                Your own administrator role must remain active.
            @else
                Administrators access all modules. Other roles access their assigned module. Access pending gives no module access.
            @endif
        </div>
        @error('role')<div class="invalid-feedback" id="role-error">{{ $message }}</div>@enderror
    </div>
    <div>
        <label class="form-label" for="password">{{ $user->exists ? 'New password (optional)' : 'Password' }}</label>
        <x-password-input class="@error('password') is-invalid @enderror" id="password" name="password"
               autocomplete="new-password" minlength="8" :required="! $user->exists"
               aria-describedby="password-help{{ $errors->has('password') ? ' password-error' : '' }}"
               aria-invalid="{{ $errors->has('password') ? 'true' : 'false' }}" />
        <div class="form-text" id="password-help">{{ $user->exists ? 'Leave both password fields blank to keep the current password.' : 'Use at least 8 characters.' }}</div>
        @error('password')<div class="invalid-feedback" id="password-error">{{ $message }}</div>@enderror
    </div>
    <div>
        <label class="form-label" for="password_confirmation">Confirm {{ $user->exists ? 'new password' : 'password' }}</label>
        <x-password-input id="password_confirmation" name="password_confirmation" label="password confirmation" autocomplete="new-password" :required="! $user->exists" />
    </div>
</div>