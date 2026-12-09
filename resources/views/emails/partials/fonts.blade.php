{{--
  Email clients that load web fonts often cannot apply a variable font's
  weight axis and fall back to its default instance, which for Montserrat is
  Thin. These faces are static cuts of the same Montserrat at the weights the
  emails use, so every client that loads them draws the intended weight.
  Clients that block web fonts use the Arial stack in each font-family.
--}}
@foreach ([400, 600, 700] as $weight)
@font-face {
  font-family: Montserrat;
  src: url('{{ asset("assets/tica-ui/fonts/email/montserrat-latin-{$weight}.woff2") }}') format('woff2'),
       url('{{ asset("assets/tica-ui/fonts/email/montserrat-latin-{$weight}.woff") }}') format('woff');
  font-style: normal;
  font-weight: {{ $weight }};
  unicode-range: U+0000-00FF, U+2000-206F, U+20AC, U+2122, U+2212;
}
@font-face {
  font-family: Montserrat;
  src: url('{{ asset("assets/tica-ui/fonts/email/montserrat-currency-{$weight}.woff2") }}') format('woff2'),
       url('{{ asset("assets/tica-ui/fonts/email/montserrat-currency-{$weight}.woff") }}') format('woff');
  font-style: normal;
  font-weight: {{ $weight }};
  unicode-range: U+0100-02FF, U+1D00-1DFF, U+1E00-1EFF, U+20A0-20AB, U+20AD-20C0, U+2113;
}
@endforeach
