(() => {
  'use strict';

  function liveRequest(onResults, onError) {
    let timer;
    let controller;

    function cancel() {
      clearTimeout(timer);
      controller?.abort();
    }

    function load(url, delay) {
      cancel();
      controller = new AbortController();
      const { signal } = controller;
      timer = setTimeout(async () => {
        try {
          const response = await fetch(url, { headers: { Accept: 'application/json' }, signal });
          if (!response.ok) throw new Error('Could not load products.');

          const data = await response.json();
          if (!signal.aborted) onResults(data);
        } catch {
          if (!signal.aborted) onError();
        }
      }, delay);
    }

    return { cancel, load };
  }

  function showMessage(element, message) {
    element.hidden = !message;
    element.textContent = message;
  }

  function suggestionRow(product) {
    const item = document.createElement('li');
    const link = document.createElement('a');
    link.className = 'search-item';
    link.href = product.url;

    const thumb = document.createElement('span');
    thumb.className = 'thumb';
    thumb.setAttribute('aria-hidden', 'true');
    if (product.image) {
      const image = document.createElement('img');
      image.src = product.image;
      image.alt = '';
      thumb.append(image);
    } else {
      const icon = document.createElement('i');
      icon.className = 'bi bi-capsule';
      thumb.append(icon);
    }

    const copy = document.createElement('span');
    copy.textContent = product.name;
    if (product.category) {
      const category = document.createElement('small');
      category.textContent = product.category;
      copy.append(category);
    }

    link.append(thumb, copy);
    item.append(link);
    return item;
  }

  const overlay = document.querySelector('#searchOverlay');
  if (overlay) {
    const form = overlay.querySelector('form');
    const input = form.elements.q;
    const list = overlay.querySelector('#searchResults');
    const status = overlay.querySelector('[data-search-status]');
    let trigger;
    let previousOverflow;

    const suggestions = liveRequest(products => {
      list.replaceChildren(...products.map(suggestionRow));
      list.hidden = products.length === 0;
      status.classList.toggle('visually-hidden', products.length > 0);
      showMessage(status, products.length ? `${products.length} matches shown.` : 'No matching products.');
    }, () => {
      showMessage(status, 'Search is temporarily unavailable. Try again.');
    });

    function search(delay) {
      const term = input.value.trim();
      list.replaceChildren();
      list.hidden = true;
      status.classList.remove('visually-hidden');
      suggestions.cancel();
      if ([...term].length < 2) {
        showMessage(status, '');
        return;
      }

      const url = new URL(form.dataset.suggestionsUrl);
      url.searchParams.set('q', term);
      showMessage(status, 'Searching…');
      suggestions.load(url, delay);
    }

    function closeSearch() {
      suggestions.cancel();
      overlay.classList.remove('open');
      document.body.style.overflow = previousOverflow;
      trigger?.focus();
    }

    document.querySelectorAll('[data-action="open-search"]').forEach(button => {
      button.addEventListener('click', () => {
        trigger = button;
        previousOverflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        overlay.classList.add('open');
        input.focus();
        search(0);
      });
    });
    overlay.querySelector('[data-action="close-search"]').addEventListener('click', closeSearch);
    overlay.addEventListener('click', event => {
      if (event.target === overlay) closeSearch();
    });
    input.addEventListener('input', event => {
      if (!event.isComposing) search(200);
    });
    form.addEventListener('submit', event => {
      event.preventDefault();
      search(0);
    });
    overlay.addEventListener('keydown', event => {
      if (event.key === 'Escape') {
        event.preventDefault();
        closeSearch();
        return;
      }

      const links = Array.from(list.querySelectorAll('a'));
      if (links.length && ['ArrowDown', 'ArrowUp'].includes(event.key)) {
        const index = links.indexOf(event.target);
        if (event.target !== input && index === -1) return;

        event.preventDefault();
        const next = event.key === 'ArrowDown' ? links[index + 1] : links[index - 1];
        (next ?? input).focus();
      }
      if (event.key === 'Tab') {
        const last = links.at(-1) ?? overlay.querySelector('[data-action="close-search"]');
        if ((!event.shiftKey && event.target === last) || (event.shiftKey && event.target === input)) {
          event.preventDefault();
          (event.shiftKey ? last : input).focus();
        }
      }
    });
  }

  const catalogue = document.querySelector('[data-catalogue]');
  if (!catalogue) return;

  const form = catalogue.querySelector('#catalogue-filters');
  const results = catalogue.querySelector('#catalogue-results');
  const status = catalogue.querySelector('[data-catalogue-status]');
  const heading = document.querySelector('[data-catalogue-heading] h1');
  let shouldScroll;

  const products = liveRequest(data => {
    // The server renders the same escaped product cards as the initial page.
    results.innerHTML = data.html;
    results.removeAttribute('aria-busy');
    heading.textContent = data.heading;
    status.classList.add('visually-hidden');
    showMessage(status, results.querySelector('[data-product-count]').textContent);

    const address = new URL(window.location.href);
    ['q', 'category', 'sort', 'page'].forEach(filter => {
      if (address.searchParams.has(filter)) address.searchParams.delete(filter);
    });
    if (address.href !== window.location.href) history.replaceState(history.state, '', address);

    if (shouldScroll) {
      results.focus({ preventScroll: true });
      results.scrollIntoView({ block: 'start' });
    }
  }, () => {
    results.removeAttribute('aria-busy');
    showMessage(status, 'Could not update products. Try again.');
  });

  function updateProducts({ page = 1, delay = 0, scroll = false } = {}) {
    const url = new URL(form.action);
    for (const [filter, value] of new FormData(form)) {
      if (value.trim()) url.searchParams.set(filter, value.trim());
    }
    if (page > 1) url.searchParams.set('page', page);

    shouldScroll = scroll;
    results.setAttribute('aria-busy', 'true');
    status.classList.remove('visually-hidden');
    showMessage(status, 'Updating products…');
    products.load(url, delay);
  }

  form.elements.q.addEventListener('input', event => {
    if (!event.isComposing) updateProducts({ delay: 250 });
  });
  form.addEventListener('submit', event => {
    event.preventDefault();
    updateProducts();
  });
  catalogue.addEventListener('change', event => {
    if (['category', 'sort'].includes(event.target.name)) updateProducts();
  });
  results.addEventListener('click', event => {
    const link = event.target.closest('[data-catalogue-pagination] a');
    if (!link || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;

    event.preventDefault();
    const page = new URL(link.href).searchParams.get('page');
    updateProducts({ page: Number(page), scroll: true });
  });
})();
