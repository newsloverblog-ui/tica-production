@if(!empty($status))
  <p style="margin:0 0 12px;color:{{ $statusColor }};font-size:10px;font-weight:800;line-height:1.4;letter-spacing:1.4px;text-transform:uppercase">{{ $status }}</p>
@endif
<h1 class="email-heading" style="margin:0 0 12px;color:#0B2447;font-size:40px;font-weight:800;line-height:1.08;letter-spacing:-1.5px;overflow-wrap:anywhere">
  @foreach(explode('|', $headline) as $line)
    @unless($loop->first)<br>@endunless{{ $line }}
  @endforeach
</h1>
