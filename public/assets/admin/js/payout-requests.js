(() => {
  const dialog = document.getElementById('payout-request-dialog');
  if (!dialog || !dialog.showModal) return;

  const content = dialog.querySelector('[data-payout-content]');
  let opener;
  let load;

  function focusStep(action) {
    const step = Array.from(content.querySelectorAll('[data-payout-step]'))
      .find(element => element.dataset.payoutStep === action);
    const field = step?.querySelector('.is-invalid, textarea, input:not([type="hidden"]), button[type="submit"]');
    (field ?? content.querySelector('#withdraw-review-title'))?.focus();
  }

  document.addEventListener('click', async event => {
    const menu = event.target.closest('[data-payout-menu]');
    document.querySelectorAll('[data-payout-menu][open]').forEach(openMenu => {
      if (openMenu !== menu) openMenu.open = false;
    });

    const link = event.target.closest('[data-payout-dialog]');
    if (!link || event.defaultPrevented || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    opener = menu.querySelector('summary');
    menu.open = false;
    content.replaceChildren();
    content.setAttribute('aria-busy', 'true');
    content.textContent = dialog.dataset.loading;
    dialog.showModal();

    const url = new URL(link.href);
    url.searchParams.set('dialog', '1');
    const request = new AbortController();
    load = request;
    try {
      const response = await fetch(url, {signal: request.signal});
      if (!response.ok || response.redirected) throw new Error('Review unavailable');
      const html = await response.text();
      if (request.signal.aborted) return;
      content.innerHTML = html;
      if (!content.querySelector('[data-payout-review]')) throw new Error('Review unavailable');
      focusStep(link.dataset.payoutDialog);
    } catch (error) {
      if (error.name !== 'AbortError') window.location.assign(link.href);
    } finally {
      if (load === request) content.removeAttribute('aria-busy');
    }
  });

  dialog.addEventListener('close', () => {
    load?.abort();
    opener?.focus();
  });

  document.addEventListener('keydown', event => {
    const menu = event.target.closest('[data-payout-menu][open]');
    if (event.key === 'Escape' && menu) {
      menu.open = false;
      menu.querySelector('summary').focus();
    }
  });

  if (dialog.dataset.payoutReopen && content.querySelector('[data-payout-review]')) {
    opener = Array.from(document.querySelectorAll('[data-payout-menu]'))
      .find(menu => menu.dataset.payoutMenu === dialog.dataset.payoutReopen)?.querySelector('summary');
    dialog.showModal();
    focusStep(dialog.dataset.payoutAction);
  }
})();
