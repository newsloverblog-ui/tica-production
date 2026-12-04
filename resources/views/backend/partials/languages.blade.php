@if (!empty($langs))
  <select name="language" class="form-control" onchange="window.location='{{ url()->current() . '?language=' }}' + this.value">
    <option selected disabled>{{ __('Select a Language') }}</option>
    @foreach ($langs as $lang)
      <option value="{{ $lang->code }}" @selected($lang->code === ($selectedLanguage ?? request()->input('language')))>
        {{ $lang->name }}
      </option>
    @endforeach
  </select>
@endif
