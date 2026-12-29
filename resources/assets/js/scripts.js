(function (window, document) {
  'use strict';

  const Tooltip = window.bootstrap?.Tooltip;
  if (!Tooltip) return;

  const selector = '[title], [data-bs-toggle="tooltip"], [data-bs-original-title]';
  const managed = new WeakSet();

  function initialize(element) {
    if (!element.isConnected ||
        element.matches('iframe, frame, link, script, style, option, optgroup, select, input[pattern], [data-bs-toggle="popover"]') ||
        element.closest('.tooltip, .popover') || window.bootstrap.Popover?.getInstance(element)) return;

    const title = element.getAttribute('title');
    const label = title || element.getAttribute('data-bs-original-title') || element.getAttribute('data-bs-title');
    if (!label?.trim()) return;

    if (title) {
      element.setAttribute('data-bs-original-title', title);
      element.removeAttribute('title');
      if (element.matches('button, a') && !element.textContent.trim() && !element.hasAttribute('aria-label')) {
        element.setAttribute('aria-label', title);
      }
    }

    if (!Tooltip.getInstance(element)) {
      Tooltip.getOrCreateInstance(element, { container: 'body' });
      managed.add(element);
    }
  }

  function visit(root, selector, callback) {
    if (!(root instanceof HTMLElement)) return;
    if (root.matches(selector)) callback(root);
    root.querySelectorAll(selector).forEach(callback);
  }

  function cleanup(element) {
    if (!element.isConnected && managed.has(element)) Tooltip.getInstance(element)?.dispose();
  }

  visit(document.body, selector, initialize);
  new MutationObserver(mutations => {
    for (const mutation of mutations) {
      if (mutation.type === 'attributes') {
        if (mutation.target instanceof HTMLElement && mutation.target.matches(selector)) initialize(mutation.target);
        continue;
      }
      mutation.removedNodes.forEach(root => visit(root, '[data-bs-original-title]', cleanup));
      mutation.addedNodes.forEach(root => visit(root, selector, initialize));
    }
  }).observe(document.body, { childList: true, subtree: true, attributes: true, attributeFilter: ['title'] });
})(window, document);
