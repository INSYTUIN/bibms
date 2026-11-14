@if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first('expected_version') ?: 'Please check the highlighted fields and try again.' }}</div>@endif
@if ($budget->exists)<input type="hidden" name="expected_version" value="{{ $budget->version }}">@endif
<p class="dash-form-intro">Create a distinct budget name for each year. Amounts are in Philippine pesos.</p>
<div class="dash-field-grid">
    <div class="dash-field-wide">
        <label class="form-label" for="name">Budget / program name</label>
        <input class="form-control @error('name') is-invalid @enderror" id="name" name="name" value="{{ old('name', $budget->name) }}" maxlength="150" required aria-invalid="{{ $errors->has('name') ? 'true' : 'false' }}" @if ($errors->has('name')) aria-describedby="name-error" @endif>
        @error('name')<div class="invalid-feedback" id="name-error">{{ $message }}</div>@enderror
    </div>
    <div>
        <label class="form-label" for="fiscal_year">Budget year</label>
        <input class="form-control @error('fiscal_year') is-invalid @enderror" id="fiscal_year" name="fiscal_year" type="number" min="1900" max="9999" value="{{ old('fiscal_year', $budget->fiscal_year) }}" required aria-invalid="{{ $errors->has('fiscal_year') ? 'true' : 'false' }}" @if ($errors->has('fiscal_year')) aria-describedby="year-error" @endif>
        @error('fiscal_year')<div class="invalid-feedback" id="year-error">{{ $message }}</div>@enderror
    </div>
    <div>
        <label class="form-label" for="allocated_amount">Allocated amount (₱)</label>
        <input class="form-control @error('allocated_amount') is-invalid @enderror" id="allocated_amount" name="allocated_amount" inputmode="decimal" value="{{ old('allocated_amount', $budget->exists ? \App\Money::decimal($budget->allocated_cents) : '') }}" placeholder="10000.00" maxlength="20" required aria-invalid="{{ $errors->has('allocated_amount') ? 'true' : 'false' }}" aria-describedby="amount-help{{ $errors->has('allocated_amount') ? ' amount-error' : '' }}">
        <div class="form-text" id="amount-help">Use up to two decimal places, without commas.</div>
        @error('allocated_amount')<div class="invalid-feedback" id="amount-error">{{ $message }}</div>@enderror
    </div>
    <div class="dash-field-wide">
        <label class="form-label" for="notes">Budget notes (optional)</label>
        <textarea class="form-control @error('notes') is-invalid @enderror" id="notes" name="notes" rows="4" maxlength="3000">{{ old('notes', $budget->notes) }}</textarea>
        @error('notes')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
</div>