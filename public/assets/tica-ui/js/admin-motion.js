/*
 * TICA admin motion and small interactions (plain JS, no libraries).
 * - Fade-up for .adm-reveal elements as they scroll into view (40ms stagger).
 * - Count-up for dashboard numbers ([data-count], [data-count-text]).
 * - Settings control center: search, scroll-spy and smooth jump links.
 * - Sidebar: one active indicator that slides between items.
 * Everything settles instantly when the visitor prefers reduced motion.
 */
(function () {
  'use strict';

  var root = document.documentElement;
  // Automated browsers (QA and contrast checks) get the settled page with no motion.
  var reduced = !!navigator.webdriver || !!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
  var canObserve = 'IntersectionObserver' in window;

  /* ---------- Tag shared page parts ----------
   * Pages built before the motion layer get the same fade, lift and count-up
   * without editing every template: cards, stat tiles and plan cards. */
  var REVEAL = [
    '.page-inner > .card', '.page-inner > .row > [class*="col"] > .card', '.bk-grid > [class*="col"] > .card',
    '.t-page-head', '.in-summary > span', '.in-section-head', '.in-connection', '.in-card',
    '.directory-stats > article', '.organizer-summary__metric', '.directory-surface',
    '.tpa-card', '.tpa-tabs', '.po-statistics', '.po-plan-card', '.at-stats > article', '.at-panel:not(.at-issue)'
  ].join(',');
  var LIFT = [
    '.in-connection', '.in-card', '.in-summary > span', '.directory-stats > article', '.organizer-summary__metric',
    '.po-plan-card', '.po-metric', '.at-stats > article'
  ].join(',');
  var COUNT = ['.directory-stats > article > strong', '.organizer-summary__metric > dd', '.at-stats > article > strong', '.po-metric > dd', '.in-summary > span > b'].join(',');

  function initAutoTag() {
    if (!document.body.classList.contains('tica-admin')) return;
    [].forEach.call(document.querySelectorAll(LIFT), function (el) { el.classList.add('adm-lift'); });
    if (reduced) return;
    [].forEach.call(document.querySelectorAll(REVEAL), function (el) { el.classList.add('adm-reveal'); });
    [].forEach.call(document.querySelectorAll(COUNT), function (el) {
      if (!el.children.length && !el.hasAttribute('data-count')) el.setAttribute('data-count-text', '');
    });
  }

  /* ---------- Fade up ---------- */
  function initReveal() {
    var items = [].slice.call(document.querySelectorAll('.adm-reveal'));
    if (!items.length) return;
    if (reduced || !canObserve) {
      items.forEach(function (el) { el.classList.add('is-in'); });
      return;
    }
    var observer = new IntersectionObserver(function (entries) {
      var batch = entries.filter(function (entry) { return entry.isIntersecting; });
      batch.forEach(function (entry, index) {
        var el = entry.target;
        el.style.setProperty('--d', Math.min(index * 40, 400) + 'ms');
        el.classList.add('is-in');
        observer.unobserve(el);
      });
    }, {rootMargin: '0px 0px -40px 0px', threshold: 0.05});
    items.forEach(function (el) { observer.observe(el); });
  }

  /* ---------- Count up ---------- */
  function parseCount(el) {
    if (el.hasAttribute('data-count')) {
      var target = parseInt(el.getAttribute('data-count'), 10);
      return isNaN(target) ? null : {prefix: '', suffix: '', value: target, decimals: 0};
    }
    var text = el.textContent;
    var match = text.match(/-?\d[\d,]*(\.\d+)?/);
    if (!match) return null;
    var value = parseFloat(match[0].replace(/,/g, ''));
    if (isNaN(value)) return null;
    return {
      prefix: text.slice(0, match.index),
      suffix: text.slice(match.index + match[0].length),
      value: value,
      decimals: match[1] ? match[1].length - 1 : 0
    };
  }

  function format(value, decimals) {
    return value.toLocaleString('en-US', {minimumFractionDigits: decimals, maximumFractionDigits: decimals});
  }

  function countUp(el) {
    var spec = parseCount(el);
    if (!spec || spec.value === 0) return;
    var final = el.textContent;
    var start = null;
    var duration = 600;
    function frame(now) {
      if (start === null) start = now;
      var t = Math.min((now - start) / duration, 1);
      var eased = 1 - Math.pow(1 - t, 3);
      el.textContent = t < 1 ? spec.prefix + format(spec.value * eased, spec.decimals) + spec.suffix : final;
      if (t < 1) window.requestAnimationFrame(frame);
    }
    window.requestAnimationFrame(frame);
  }

  function initCountUp() {
    if (reduced) return;
    var items = [].slice.call(document.querySelectorAll('[data-count], [data-count-text]'));
    if (!items.length) return;
    if (!canObserve) { items.forEach(countUp); return; }
    var observer = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        if (!entry.isIntersecting) return;
        countUp(entry.target);
        observer.unobserve(entry.target);
      });
    });
    items.forEach(function (el) { observer.observe(el); });
  }

  /* ---------- Settings: search, scroll-spy, jump links ---------- */
  function initSettings() {
    var nav = document.querySelector('.cr-jump');
    var groups = [].slice.call(document.querySelectorAll('.cr-group'));
    var input = document.getElementById('cr-search-input');
    var empty = document.getElementById('cr-empty');
    var links = nav ? [].slice.call(nav.querySelectorAll('a[data-spy]')) : [];

    function setActive(id) {
      links.forEach(function (link) {
        var on = link.getAttribute('data-spy') === id;
        link.classList.toggle('is-active', on);
        if (on) link.setAttribute('aria-current', 'true'); else link.removeAttribute('aria-current');
      });
    }

    // The admin scrolls the window on desktop but an inner panel on small screens.
    function scroller() {
      for (var node = groups[0] && groups[0].parentNode; node && node !== document.body; node = node.parentNode) {
        var overflow = window.getComputedStyle(node).overflowY;
        if ((overflow === 'auto' || overflow === 'scroll') && node.scrollHeight > node.clientHeight) return node;
      }
      return document.scrollingElement || document.documentElement;
    }

    function spy() {
      var visible = groups.filter(function (group) { return !group.hidden; });
      if (!visible.length) return;
      var offset = Math.max(160, window.innerHeight * 0.3);
      var current = visible[0];
      visible.forEach(function (group) {
        if (group.getBoundingClientRect().top - offset <= 0) current = group;
      });
      var box = scroller();
      if (box.scrollHeight > box.clientHeight + 4 && box.scrollTop + box.clientHeight >= box.scrollHeight - 4) {
        current = visible[visible.length - 1];
      }
      setActive(current.id);
    }

    if (links.length) {
      var ticking = false;
      document.addEventListener('scroll', function () {
        if (ticking) return;
        ticking = true;
        window.requestAnimationFrame(function () { ticking = false; spy(); });
      }, {passive: true, capture: true});

      links.forEach(function (link) {
        link.addEventListener('click', function (event) {
          var target = document.getElementById(link.getAttribute('data-spy'));
          if (!target) return;
          event.preventDefault();
          target.scrollIntoView({behavior: reduced ? 'auto' : 'smooth', block: 'start'});
          setActive(target.id);
          if (window.history && window.history.replaceState) window.history.replaceState(null, '', '#' + target.id);
        });
      });
      spy();
    }

    if (input) {
      input.addEventListener('input', function () {
        var term = input.value.trim().toLowerCase();
        var shown = 0;
        groups.forEach(function (group) {
          var title = group.querySelector('h2').textContent.toLowerCase();
          var count = 0;
          [].forEach.call(group.querySelectorAll('.cr-list > li'), function (row) {
            var match = !term || title.indexOf(term) !== -1 || row.textContent.toLowerCase().indexOf(term) !== -1;
            row.hidden = !match;
            if (match) {
              count++;
              row.classList.add('is-in');
            }
          });
          group.hidden = count === 0;
          var link = nav && nav.querySelector('a[data-spy="' + group.id + '"]');
          if (link) link.parentNode.hidden = group.hidden;
          shown += count;
        });
        if (empty) empty.hidden = shown !== 0;
        spy();
      });
    }
  }

  /* ---------- Sidebar: sliding active indicator ---------- */
  function initSidebarIndicator() {
    var list = document.querySelector('.sidebar .nav-primary');
    if (!list) return;
    var active = list.querySelector(':scope > .nav-item.active > a');
    if (!active) return;

    var bar = document.createElement('li');
    bar.className = 'adm-nav-ind';
    bar.setAttribute('aria-hidden', 'true');
    list.appendChild(bar);
    list.classList.add('adm-has-ind');

    function place(animate) {
      var listBox = list.getBoundingClientRect();
      var box = active.getBoundingClientRect();
      if (!box.height) return;
      var top = box.top - listBox.top + 8;
      var height = Math.max(box.height - 16, 12);
      if (!animate) bar.style.transition = 'none';
      bar.style.transform = 'translateY(' + top + 'px)';
      bar.style.height = height + 'px';
      bar.style.left = Math.max(box.left - listBox.left - 12, 0) + 'px';
      bar.classList.add('is-on');
      if (!animate) {
        void bar.offsetHeight;
        bar.style.transition = '';
      }
      try { window.sessionStorage.setItem('tica-admin-nav-top', String(top)); } catch (e) {}
    }

    // Start from where the bar was on the previous page, then slide to this item.
    var previous = null;
    try { previous = parseFloat(window.sessionStorage.getItem('tica-admin-nav-top')); } catch (e) {}
    if (!reduced && previous && !isNaN(previous)) {
      bar.style.transition = 'none';
      bar.style.transform = 'translateY(' + previous + 'px)';
      bar.style.height = Math.max(active.getBoundingClientRect().height - 16, 12) + 'px';
      bar.classList.add('is-on');
      void bar.offsetHeight;
      bar.style.transition = '';
      window.requestAnimationFrame(function () { place(true); });
    } else {
      place(false);
    }

    // Keep it aligned while submenus open and close.
    if (window.jQuery) {
      window.jQuery(list).on('shown.bs.collapse hidden.bs.collapse', function () { place(!reduced); });
    }
    window.addEventListener('resize', function () { place(false); });
  }

  function ready(fn) {
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', fn);
    else fn();
  }

  ready(function () {
    initAutoTag();
    initReveal();
    initCountUp();
    initSettings();
    initSidebarIndicator();
  });

  // If the script runs but motion is off, never leave anything hidden.
  if (reduced) root.classList.remove('adm-motion');
})();
