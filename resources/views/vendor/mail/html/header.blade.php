@php
  $brand = \App\Support\TicaSite::get('branding');
  $brandName = $brand['site_name'] ?: 'TICA';
  $logoUrl = \App\Support\TicaSite::imageUrl($brand['logo'] ?: '/assets/tica-ui/img/tica-logo.png');
  $logoUrl = str_starts_with($logoUrl, '/') ? url($logoUrl) : $logoUrl;
@endphp
<tr>
<td class="header">
<a href="{{ $url }}" style="display:inline-block">
<img src="{{ $logoUrl }}" class="logo" alt="{{ $brandName }}" width="128" style="width:128px;height:auto;max-height:none">
</a>
</td>
</tr>
