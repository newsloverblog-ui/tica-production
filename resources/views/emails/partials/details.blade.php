@if($details)
  <p style="margin:0 0 14px">
    <strong>{{ $detailsTitle }}</strong>
    @foreach($details as $label => $value)
      <br>{{ $label }}: {{ $value }}
    @endforeach
  </p>
@endif
