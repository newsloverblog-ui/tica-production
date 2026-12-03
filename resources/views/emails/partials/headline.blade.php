@if(!empty($status))
  <p style="margin:0 0 12px;color:{{ $statusColor }};font-size:10px;font-weight:{{ !empty($isConfirmation) ? 600 : 800 }};line-height:1.4;letter-spacing:1px;text-transform:uppercase">{{ $status }}</p>
@endif
<h1 class="email-heading{{ !empty($isConfirmation) ? ' email-heading--confirmation' : '' }}" style="margin:0 0 12px;color:#0B2447;{{ !empty($isConfirmation) ? 'font-size:32px;font-weight:600;line-height:1.2;letter-spacing:-.5px' : 'font-size:40px;font-weight:800;line-height:1.08;letter-spacing:-1.5px' }};overflow-wrap:anywhere">
  @foreach(explode('|', $headline) as $line)
    @unless($loop->first)<br>@endunless{{ $line }}
  @endforeach
</h1>
