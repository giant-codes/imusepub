@props(['countries', 'id' => 'signup-country', 'name' => 'country_code', 'value' => null, 'label' => 'Country'])
@php
    $selectedCode = is_string($value) ? strtoupper($value) : '';
    $countryError = $errors->first($name);
@endphp
<div class="dq-field dq-country-field" data-country-picker>
  <label for="{{ $id }}" id="{{ $id }}-label" data-country-label>{{ $label }}</label>
  <div class="dq-input-wrap dq-select-wrap dq-country-native" data-country-native>
    <i class="bi bi-globe2" aria-hidden="true"></i>
    <select id="{{ $id }}" name="{{ $name }}" required data-country-select @if($countryError) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif>
      <option value="">Select your country</option>
      @foreach($countries as $code => $countryName)
        <option value="{{ $code }}" data-flag="{{ app_url('assets/img/country-flags/'.strtolower($code).'.svg') }}" @selected($selectedCode === $code)>{{ $countryName }}</option>
      @endforeach
    </select>
    <i class="bi bi-chevron-down dq-select-arrow" aria-hidden="true"></i>
  </div>
  <div data-country-ui hidden>
    <button class="dq-country-trigger" id="{{ $id }}-trigger" type="button" role="combobox" aria-haspopup="listbox" aria-expanded="false" aria-required="true" aria-controls="{{ $id }}-list" aria-labelledby="{{ $id }}-label {{ $id }}-value" aria-keyshortcuts="Delete Backspace" @if($countryError) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif data-country-trigger>
      <span class="dq-country-symbol" data-country-symbol aria-hidden="true"><i class="bi bi-globe2"></i></span>
      <span class="dq-country-value" id="{{ $id }}-value" data-country-value>Select your country</span>
      <i class="bi bi-chevron-down dq-country-chevron" aria-hidden="true"></i>
    </button>
    <div class="dq-country-panel" id="{{ $id }}-panel" data-country-panel hidden>
      <div class="dq-country-search-header" data-country-header>
        <div class="dq-country-search-box">
          <i class="bi bi-search" aria-hidden="true"></i>
          <input class="dq-country-search" type="search" placeholder="Search country..." autocomplete="off" spellcheck="false" aria-label="Search country" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="{{ $id }}-list" aria-describedby="{{ $id }}-status" data-country-search>
          <button class="dq-country-clear" type="button" aria-label="Clear selected country" title="Clear selected country" data-country-clear hidden><i class="bi bi-x-lg" aria-hidden="true"></i></button>
        </div>
      </div>
      <div class="dq-country-list" id="{{ $id }}-list" role="listbox" aria-label="Countries" data-country-list></div>
      <p class="dq-country-empty" data-country-empty hidden>No countries found. Try another name or country code.</p>
      <p class="sr-only" role="status" aria-live="polite" id="{{ $id }}-status" data-country-status></p>
    </div>
  </div>
  <small class="dq-field-error dq-country-error" id="{{ $id }}-error" data-country-error @if(!$countryError) hidden @endif>{{ $countryError }}</small>
</div>
