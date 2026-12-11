{{-- Smartsupp live chat, shown on every public page. Skipped on local and test runs, where its
     always-open connection would keep automated browser checks from finishing. --}}
@unless (app()->environment(['local', 'testing']))
<script type="text/javascript">
var _smartsupp = _smartsupp || {};
_smartsupp.key = '5af1be40f72f21b4a9b65190faf521f0effdab96';
window.smartsupp||(function(d) {
  var s,c,o=smartsupp=function(){ o._.push(arguments)};o._=[];
  s=d.getElementsByTagName('script')[0];c=d.createElement('script');
  c.type='text/javascript';c.charset='utf-8';c.async=true;
  c.src='https://www.smartsuppchat.com/loader.js?';s.parentNode.insertBefore(c,s);
})(document);
</script>
@endunless
