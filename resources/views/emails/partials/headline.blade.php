@if(!empty($status))
  <p style="margin:0 0 10px;color:{{ $statusColor }};font-size:12px;font-weight:600;line-height:1.45;letter-spacing:.04em;text-transform:uppercase">{{ $status }}</p>
@endif
<h1 class="email-heading" style="margin:0 0 12px;color:#0B2447;font-size:30px;font-weight:650;line-height:1.2;letter-spacing:-.015em;overflow-wrap:break-word">
  @foreach(explode('|', $headline) as $line)
    @unless($loop->first)<br>@endunless{{ $line }}
  @endforeach
</h1>
