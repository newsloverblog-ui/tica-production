/*
 * Action menus inside scrolling tables were clipped by the table's scroll box,
 * so items near the bottom (or on phones) could not be clicked. While a menu is
 * open it is lifted to <body> and placed next to its button, then put back.
 */
(function ($) {
  'use strict';
  if (!$) return;

  var SCROLLERS = '.table-responsive, .directory-table-wrap, .admin-events__list';

  function place($menu, button) {
    var rect = button.getBoundingClientRect();
    var width = $menu.outerWidth();
    var height = $menu.outerHeight();
    var alignRight = $menu.hasClass('dropdown-menu-right') || rect.left + width > window.innerWidth - 8;
    var left = alignRight ? rect.right - width : rect.left;
    left = Math.max(8, Math.min(left, window.innerWidth - width - 8));
    var top = rect.bottom + 4;
    if (top + height > window.innerHeight - 8 && rect.top - height - 4 > 8) top = rect.top - height - 4;
    $menu.css({ top: top + 'px', left: left + 'px' });
  }

  $(document).on('shown.bs.dropdown', function (event) {
    var $dropdown = $(event.target);
    if (!$dropdown.closest(SCROLLERS).length) return;
    var $menu = $dropdown.children('.dropdown-menu');
    var button = $dropdown.find('[data-toggle="dropdown"]').get(0);
    if (!$menu.length || !button) return;

    // Stop Bootstrap's positioning engine so it does not move the menu back.
    try {
      var instance = $(button).data('bs.dropdown');
      if (instance && instance._popper) { instance._popper.destroy(); instance._popper = null; }
    } catch (ignore) {}

    $dropdown.data('ticaFloatingMenu', $menu);
    $menu.detach().appendTo(document.body).addClass('show tica-floating-menu');
    var float = function () {
      $menu.css({
        position: 'fixed', transform: 'none', right: 'auto', bottom: 'auto', margin: 0, zIndex: 1060, display: 'block'
      });
      place($menu, button);
    };
    float();
    window.setTimeout(float, 0);
  });

  $(document).on('hide.bs.dropdown', function (event) {
    var $dropdown = $(event.target);
    var $menu = $dropdown.data('ticaFloatingMenu');
    if (!$menu) return;
    $dropdown.removeData('ticaFloatingMenu');
    $menu.removeClass('tica-floating-menu').removeAttr('style').detach().appendTo($dropdown);
  });

  // A floating menu would drift away from its button, so close it on scroll.
  $(window).on('resize', closeOpen);
  document.addEventListener('scroll', function (event) {
    if (event.target && event.target.closest && event.target.closest('.tica-floating-menu')) return;
    closeOpen();
  }, true);

  function closeOpen() {
    if (!$('.tica-floating-menu').length) return;
    $('[data-toggle="dropdown"][aria-expanded="true"]').dropdown('toggle');
  }
})(window.jQuery);
