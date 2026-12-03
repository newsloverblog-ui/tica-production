@php($printFonts = public_path('assets/tica-ui/fonts/print'))
@font-face {
  font-family: 'Montserrat';
  src: url("{{ $printFonts }}/montserrat-regular.ttf") format('truetype');
  font-style: normal;
  font-weight: 400;
}
@font-face {
  font-family: 'Montserrat';
  src: url("{{ $printFonts }}/montserrat-semibold.ttf") format('truetype');
  font-style: normal;
  font-weight: 700;
}
body {
  font-family: 'Montserrat', 'DejaVu Sans', sans-serif;
  color: #102648;
  line-height: 1.45;
}
