/* NEXXI Kids – storefront behaviour for the Stitch screens.
 * Every handler binds to data-* hooks rendered by the theme (inc/stitch-*.php),
 * never to sample copy, so the Stitch markup can evolve safely. */
(() => {
  'use strict';
  const config = window.NexxiStitch || {};
  const $ = (selector, root = document) => root.querySelector(selector);
  const $$ = (selector, root = document) => Array.from(root.querySelectorAll(selector));
  const money = value => new Intl.NumberFormat('vi-VN').format(Math.round(Number(value) || 0)) + '₫';
  const json = value => { try { return JSON.parse(value); } catch (e) { return null; } };
  const chart = Object.entries(config.sizeChart || {}).map(([size, row]) => [Number(size), Number(row[0]), Number(row[1]), Number(row[2])]).sort((a, b) => a[0] - b[0]);

  /* ---------- Toast ---------- */
  let toastTimer;
  const toast = (message, options = {}) => {
    let box = $('#nexxi-toast');
    if (!box) {
      box = document.createElement('div');
      box.id = 'nexxi-toast';
      box.setAttribute('role', 'status');
      box.setAttribute('aria-live', 'polite');
      document.body.appendChild(box);
    }
    box.className = 'nexxi-toast' + (options.error ? ' nexxi-toast--error' : '') + (options.link ? ' nexxi-toast--has-link' : '');
    box.replaceChildren();
    const icon = document.createElement('span');
    icon.className = 'material-symbols-outlined nexxi-toast__icon';
    icon.setAttribute('aria-hidden', 'true');
    icon.textContent = options.icon || (options.error ? 'error' : 'check_circle');
    const text = document.createElement('span');
    text.className = 'nexxi-toast__text';
    text.textContent = message;
    box.append(icon, text);
    if (options.link) {
      const link = document.createElement('a');
      link.href = options.link.href;
      link.textContent = options.link.label;
      box.appendChild(link);
    }
    requestAnimationFrame(() => box.classList.add('is-visible'));
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => box.classList.remove('is-visible'), options.duration || 3200);
  };

  /* ---------- Cart ---------- */
  const paintCartCount = count => $$('[data-nexxi-cart-count]').forEach(badge => { badge.textContent = String(count); });
  const addToCart = async (productId, quantity = 1, buyNow = false) => {
    if (!config.ajaxAdd) throw new Error('no-endpoint');
    const body = new URLSearchParams({product_id: String(productId), quantity: String(Math.max(1, quantity)), buy_now: buyNow ? '1' : '0'});
    const response = await fetch(config.ajaxAdd, {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'}, body});
    const rawAtcErr = response.headers.get('X-Nexxi-ATC-Error') || '';
    const data = await response.json().catch(() => null);
    if (!response.ok || !data || data.error) {
      const error = new Error('add-failed');
      error.productUrl = data && data.product_url;
      if (rawAtcErr) {
        try { error.serverMessage = decodeURIComponent(rawAtcErr).trim(); } catch (e) { error.serverMessage = ''; }
      }
      throw error;
    }
    const fragments = data.fragments || {};
    if (fragments['nexxi-cart-count'] !== undefined) paintCartCount(fragments['nexxi-cart-count']);
    if (!buyNow && fragments['nexxi-fbq-atc'] && typeof window.fbq === 'function') window.fbq('track', 'AddToCart', fragments['nexxi-fbq-atc']);
    if (window.jQuery) window.jQuery(document.body).trigger('added_to_cart', [fragments, data.cart_hash]);
    return data;
  };
  const busy = (button, state) => { if (button) { button.classList.toggle('is-loading', state); button.setAttribute('aria-busy', state ? 'true' : 'false'); } };
  const addedToast = () => toast('Đã thêm vào giỏ hàng', {icon: 'check_circle', duration: 2200});
  const failedToast = error => {
    const msg = (error && error.serverMessage) ? error.serverMessage : 'Mẫu này vừa hết hàng hoặc chưa thể thêm, mẹ thử chọn size khác nhé.';
    toast(msg, {error: true, duration: 4500});
    return error;
  };

  /* ---------- Product cards ---------- */
  const cardData = card => card._nexxi || (card._nexxi = json(card.getAttribute('data-nexxi-card')) || {});
  const selectToggle = (button, selected) => {
    if (button.dataset.baseClass === undefined) button.dataset.baseClass = button.className;
    button.className = button.dataset.baseClass + (selected ? ' bg-primary text-on-primary shadow-sm' : '');
    button.setAttribute('aria-pressed', selected ? 'true' : 'false');
  };
  const initCards = (root = document) => {
    $$('[data-nexxi-card]', root).forEach(card => {
      const data = cardData(card);
      if (data.type !== 'variable') return;
      $$('[data-nexxi-size]', card).forEach(button => {
        const available = (data.variations || []).some(v => v.size === button.dataset.nexxiSize && v.inStock);
        button.classList.toggle('is-unavailable', !available);
        if (!available) button.title = (button.title || '') + ' – tạm hết';
      });
    });
  };
  document.addEventListener('click', async event => {
    const sizeButton = event.target.closest('[data-nexxi-card] [data-nexxi-size]');
    if (sizeButton) {
      event.preventDefault();
      const card = sizeButton.closest('[data-nexxi-card]');
      const wasSelected = sizeButton.getAttribute('aria-pressed') === 'true';
      $$('[data-nexxi-size]', card).forEach(button => selectToggle(button, false));
      selectToggle(sizeButton, !wasSelected);
      return;
    }
    const addButton = event.target.closest('[data-nexxi-card] [data-nexxi-add]');
    if (!addButton) return;
    event.preventDefault();
    const card = addButton.closest('[data-nexxi-card]');
    const data = cardData(card);
    let target = data.id;
    if (data.type === 'variable') {
      const chosen = $('[data-nexxi-size][aria-pressed="true"]', card);
      const pool = (data.variations || []).filter(v => v.inStock && (!chosen || v.size === chosen.dataset.nexxiSize));
      const sizesLeft = new Set(pool.map(v => v.size));
      if (!pool.length) { failedToast(); return; }
      if (!chosen && sizesLeft.size > 1) {
        if (!$('[data-nexxi-size]', card)) { location.href = data.url; return; }
        toast('Mẹ chọn size cho bé trước khi thêm vào giỏ nhé!', {icon: 'straighten'});
        $$('[data-nexxi-size]:not(.is-unavailable)', card).forEach(button => { button.animate([{transform: 'scale(1)'}, {transform: 'scale(1.18)'}, {transform: 'scale(1)'}], {duration: 420}); });
        return;
      }
      // Several colours / other options still possible, or an "any value" variation: choose on the product page.
      if (pool.length > 1 || pool[0].any) { location.href = data.url; return; }
      target = pool[0].id;
    } else if (data.type && data.type !== 'simple') {
      location.href = data.url;
      return;
    }
    busy(addButton, true);
    try { await addToCart(target, 1); addedToast(data.name); } catch (error) { if (error.productUrl && data.type !== 'simple') location.href = error.productUrl; else failedToast(error); }
    busy(addButton, false);
  });

  /* ---------- Wishlist ---------- */
  const wishKey = 'nexxi-stitch-wishlist';
  const readLocal = () => { const list = json(localStorage.getItem(wishKey) || '[]'); return Array.isArray(list) ? list.map(Number).filter(Boolean) : []; };
  let wishlist = new Set(readLocal());
  const saveLocal = () => { try { localStorage.setItem(wishKey, JSON.stringify(Array.from(wishlist))); } catch (e) { /* storage full or disabled */ } };
  let syncTimer;
  const syncServer = () => {
    if (!config.loggedIn || !config.restUrl) return;
    clearTimeout(syncTimer);
    syncTimer = setTimeout(() => {
      fetch(config.restUrl + 'wishlist', {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json', 'X-WP-Nonce': config.nonce}, body: JSON.stringify({ids: Array.from(wishlist)})}).catch(() => {});
    }, 400);
  };
  if (config.loggedIn && Array.isArray(config.wishlist)) {
    const server = new Set(config.wishlist.map(Number));
    const merged = new Set([...server, ...wishlist]);
    wishlist = merged;
    saveLocal();
    if (merged.size !== server.size) syncServer();
  }
  const paintWishlist = (root = document) => {
    $$('[data-nexxi-wishlist]', root).forEach(button => {
      const on = wishlist.has(Number(button.dataset.nexxiWishlist));
      button.setAttribute('aria-pressed', on ? 'true' : 'false');
      button.setAttribute('aria-label', on ? 'Bỏ khỏi yêu thích' : 'Thêm vào yêu thích');
      const icon = $('.material-symbols-outlined', button);
      if (icon) {
        if (icon.dataset.offIcon === undefined) icon.dataset.offIcon = icon.textContent.trim();
        icon.textContent = on ? 'favorite' : icon.dataset.offIcon;
      }
    });
    $$('[data-nexxi-wishlist-count]').forEach(badge => { badge.textContent = String(wishlist.size); });
  };
  document.addEventListener('click', event => {
    const button = event.target.closest('[data-nexxi-wishlist]');
    if (!button) return;
    event.preventDefault();
    const id = Number(button.dataset.nexxiWishlist);
    const added = !wishlist.has(id);
    if (added) wishlist.add(id); else wishlist.delete(id);
    saveLocal();
    syncServer();
    paintWishlist();
    toast(added ? 'Đã lưu vào danh sách yêu thích' : 'Đã bỏ khỏi danh sách yêu thích', {icon: added ? 'favorite' : 'heart_broken', link: added && config.wishlistPage ? {href: config.wishlistPage, label: 'Xem danh sách'} : null});
    const grid = button.closest('[data-nexxi-wishlist-grid]');
    if (grid && !added) { button.closest('[data-nexxi-card]')?.remove(); toggleWishlistEmpty(); }
  });
  const toggleWishlistEmpty = () => {
    const grid = $('[data-nexxi-wishlist-grid]');
    const empty = $('[data-nexxi-wishlist-empty]');
    if (!grid || !empty) return;
    const has = !!$('[data-nexxi-card]', grid);
    empty.classList.toggle('hidden', has);
    grid.classList.toggle('hidden', !has);
  };
  const renderWishlistPage = async () => {
    const grid = $('[data-nexxi-wishlist-grid]');
    if (!grid) return;
    const ids = Array.from(wishlist);
    const rendered = $$('[data-nexxi-card]', grid).map(card => cardData(card).id).filter(Boolean);
    if (!ids.length) { grid.replaceChildren(); toggleWishlistEmpty(); return; }
    if (ids.length === rendered.length && ids.every(id => rendered.includes(id))) { toggleWishlistEmpty(); return; }
    grid.setAttribute('aria-busy', 'true');
    try {
      const response = await fetch(config.restUrl + 'cards?ids=' + ids.join(','), {credentials: 'same-origin'});
      const data = await response.json();
      grid.innerHTML = data.html || '';
      initCards(grid);
      paintWishlist(grid);
    } catch (e) { /* keep server-rendered cards */ }
    grid.removeAttribute('aria-busy');
    toggleWishlistEmpty();
  };

  /* ---------- Countdowns ---------- */
  const parsedEnd = Date.parse(config.saleEnd || '');
  const fallbackLeft = Number(config.saleLeft || 0);
  const saleEndMs = Number.isFinite(parsedEnd) && parsedEnd > Date.now()
    ? parsedEnd
    : (fallbackLeft > 0 ? Date.now() + fallbackLeft * 1000 : 0);
  let expireReloadScheduled = false;
  const countdown = ids => {
    const boxes = ids.map(id => document.getElementById(id));
    if (!boxes.every(Boolean)) return;
    const wasRunning = saleEndMs > Date.now();
    const tick = () => {
      if (!saleEndMs || saleEndMs <= Date.now()) {
        boxes.forEach(box => { box.textContent = '00'; });
        if (wasRunning && !expireReloadScheduled) {
          expireReloadScheduled = true;
          setTimeout(() => location.reload(), 1200);
        }
        return false;
      }
      let left = Math.max(0, Math.floor((saleEndMs - Date.now()) / 1000));
      const parts = [Math.floor(left / 3600), Math.floor((left %= 3600) / 60), left % 60];
      parts.forEach((value, index) => { boxes[index].textContent = String(value).padStart(2, '0'); });
      return left > 0;
    };
    if (tick()) setInterval(tick, 1000);
  };
  countdown(['fs-hours', 'fs-minutes', 'fs-seconds']);
  countdown(['hours-box', 'minutes-box', 'seconds-box']);
  countdown(['pdp-hours', 'pdp-minutes', 'pdp-seconds']);

  /* ---------- Search & Footer Newsletter Forms ---------- */
  const search = input => {
    const term = (input?.value || '').trim();
    if (!term) { input?.focus(); return; }
    const url = new URL(config.shop || '/', location.origin);
    url.searchParams.set('s', term);
    url.searchParams.set('post_type', 'product');
    location.href = url.toString();
  };
  $$('form[role="search"]').forEach(form => form.addEventListener('submit', event => {
    event.preventDefault();
    search($('[data-nexxi-search]', form) || $('input[name="s"]', form));
  }));
  $$('[data-nexxi-search]').forEach(input => input.addEventListener('keydown', event => { if (event.key === 'Enter') { event.preventDefault(); search(input); } }));
  $$('[data-nexxi-search-btn]').forEach(button => button.addEventListener('click', event => { event.preventDefault(); search($('[data-nexxi-search]', button.closest('form') || button.parentElement) || $('[data-nexxi-search]')); }));

  $$('form[data-nexxi-newsletter]').forEach(form => form.addEventListener('submit', event => {
    event.preventDefault();
    const input = $('input[type="email"]', form);
    const val = (input?.value || '').trim();
    if (!val || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(val)) {
      toast('Mẹ nhập địa chỉ email hợp lệ để nhận ưu đãi NEXXI nhé!', {error: true, icon: 'mail'});
      input?.focus();
      return;
    }
    if (input) input.value = '';
    toast('Cảm ơn mẹ đã đăng ký nhận ưu đãi từ NEXXI Kids!', {icon: 'mark_email_read', duration: 3600});
  }));

  /* ---------- Listing filters (no-reload Shop navigation + floating Loading...) ---------- */
  const listingUrl = () => {
    const url = new URL(location.href);
    url.pathname = url.pathname.replace(/\/page\/\d+\/?$/, '/');
    url.searchParams.delete('paged');
    url.searchParams.delete('product-page');
    return url;
  };
  const isShopListingPage = () => Boolean($('[data-nx="shop-grid"]') && $('[data-nx="shop-quickfilters"]'));
  const shopHtmlCache = new Map();
  let shopAbortCtrl = null;
  let activeShopReqId = 0;

  const ensureShopLoader = () => {
    let progress = $('#nexxi-shop-progress');
    if (!progress) {
      progress = document.createElement('div');
      progress.id = 'nexxi-shop-progress';
      progress.className = 'nexxi-shop-progress';
      progress.setAttribute('aria-hidden', 'true');
      document.body.appendChild(progress);
    }
    let loader = $('#nexxi-shop-loader');
    if (!loader) {
      loader = document.createElement('div');
      loader.id = 'nexxi-shop-loader';
      loader.className = 'nexxi-shop-loader';
      loader.setAttribute('aria-hidden', 'true');
      const card = document.createElement('div');
      card.className = 'nexxi-shop-loader__card';
      const orbit = document.createElement('div');
      orbit.className = 'nexxi-shop-loader__orbit';
      const ringOuter = document.createElement('span');
      ringOuter.className = 'nexxi-shop-loader__ring';
      const ringInner = document.createElement('span');
      ringInner.className = 'nexxi-shop-loader__ring nexxi-shop-loader__ring--inner';
      const dot = document.createElement('span');
      dot.className = 'nexxi-shop-loader__dot';
      orbit.append(ringOuter, ringInner, dot);

      const textWrap = document.createElement('div');
      textWrap.className = 'nexxi-shop-loader__text';
      const title = document.createElement('div');
      title.className = 'nexxi-shop-loader__title';
      Array.from('Loading...').forEach(ch => {
        const span = document.createElement('span');
        span.className = 'nexxi-shop-loader__char' + (ch === '.' ? ' is-dot' : '');
        span.textContent = ch;
        title.appendChild(span);
      });
      const sub = document.createElement('div');
      sub.className = 'nexxi-shop-loader__sub';
      sub.textContent = 'Đang tải sản phẩm NEXXI...';
      textWrap.append(title, sub);
      card.append(orbit, textWrap);
      loader.appendChild(card);
      document.body.appendChild(loader);
    }
    return { progress, loader };
  };

  const setShopLoading = active => {
    const { progress, loader } = ensureShopLoader();
    progress.classList.toggle('is-visible', active);
    progress.setAttribute('aria-hidden', active ? 'false' : 'true');
    loader.classList.toggle('is-visible', active);
    loader.setAttribute('aria-hidden', active ? 'false' : 'true');
    $('[data-nx="shop-grid"]')?.classList.toggle('is-loading', active);
    $('[data-nx="shop-quickfilters"]')?.classList.toggle('is-loading', active);
  };

  const navigateShopNoReload = async (targetUrl, opts = {}) => {
    if (!isShopListingPage()) {
      location.href = targetUrl;
      return;
    }
    let urlObj;
    try {
      urlObj = new URL(targetUrl, location.origin);
    } catch (e) {
      location.href = targetUrl;
      return;
    }
    if (urlObj.origin !== location.origin) {
      location.href = targetUrl;
      return;
    }

    if (shopAbortCtrl) {
      try { shopAbortCtrl.abort(); } catch (e) {}
    }
    shopAbortCtrl = new AbortController();
    const { signal } = shopAbortCtrl;
    const reqId = ++activeShopReqId;
    const finalUrl = urlObj.toString();

    setShopLoading(true);
    try {
      let htmlText = '';
      const cached = shopHtmlCache.get(finalUrl);
      if (cached && (Date.now() - cached.ts) < 90000) {
        htmlText = cached.html;
        await new Promise(resolve => setTimeout(resolve, 180));
        if (signal.aborted || reqId !== activeShopReqId) return;
      } else {
        const resp = await fetch(finalUrl, {
          credentials: 'same-origin',
          headers: {
            'X-Requested-With': 'XMLHttpRequest',
            'Accept': 'text/html'
          },
          signal
        });
        if (!resp.ok) throw new Error('HTTP ' + resp.status);
        htmlText = await resp.text();
        if (signal.aborted || reqId !== activeShopReqId) return;
        if (shopHtmlCache.size >= 25) {
          const oldestKey = shopHtmlCache.keys().next().value;
          if (oldestKey) shopHtmlCache.delete(oldestKey);
        }
        shopHtmlCache.set(finalUrl, { html: htmlText, ts: Date.now() });
      }

      const doc = new DOMParser().parseFromString(htmlText, 'text/html');
      const incomingGrid = doc.querySelector('[data-nx="shop-grid"]');
      if (!incomingGrid) {
        location.href = finalUrl;
        return;
      }

      [
        '[data-nx="shop-breadcrumb"]',
        '[data-nx="shop-title"]',
        '[data-nx="shop-intro"]',
        '[data-nx="shop-quickfilters"]',
        '[data-nx="shop-sidebar"]',
        '[data-nx="shop-status"]',
        '[data-nx="shop-grid"]'
      ].forEach(sel => {
        const curEl = $(sel);
        const nextEl = doc.querySelector(sel);
        if (curEl && nextEl) {
          curEl.innerHTML = nextEl.innerHTML;
        }
      });

      const curPag = $('[data-nx="shop-pagination"]');
      const nextPag = doc.querySelector('[data-nx="shop-pagination"]');
      if (curPag && nextPag) {
        curPag.outerHTML = nextPag.outerHTML;
      }

      if (doc.title) {
        document.title = doc.title;
      }

      if (opts.push !== false && window.history && window.history.pushState) {
        window.history.pushState({ nexxiShopUrl: finalUrl }, '', finalUrl);
      }

      const swappedGrid = $('[data-nx="shop-grid"]');
      if (swappedGrid) {
        initCards(swappedGrid);
        paintWishlist(swappedGrid);
        swappedGrid.classList.remove('is-fresh');
        void swappedGrid.offsetWidth;
        swappedGrid.classList.add('is-fresh');
        setTimeout(() => swappedGrid.classList.remove('is-fresh'), 320);
      }

      const quickfilters = $('[data-nx="shop-quickfilters"]');
      if (quickfilters) {
        const rect = quickfilters.getBoundingClientRect();
        if (opts.scroll || rect.top < 0) {
          window.scrollTo({
            top: Math.max(0, window.scrollY + rect.top - 96),
            behavior: 'smooth'
          });
        }
      }
    } catch (err) {
      if (err && err.name === 'AbortError') return;
      if (reqId === activeShopReqId) {
        location.href = finalUrl;
      }
    } finally {
      if (reqId === activeShopReqId) {
        setShopLoading(false);
      }
    }
  };

  document.addEventListener('click', event => {
    const link = event.target.closest(
      '[data-nx="shop-quickfilters"] a[href], [data-nx="shop-sidebar"] .nexxi-shop-filter-card a[href], [data-nx="shop-status"] a[href], [data-nx="shop-pagination"] a[href]'
    );
    if (link && isShopListingPage()) {
      if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || event.button !== 0) return;
      if (link.target === '_blank' || link.hasAttribute('download')) return;
      const rawHref = (link.getAttribute('href') || '').trim();
      if (!rawHref || rawHref.startsWith('#') || /^(mailto:|tel:|javascript:)/i.test(rawHref)) return;
      event.preventDefault();
      navigateShopNoReload(link.href, {
        push: true,
        scroll: Boolean(link.closest('[data-nx="shop-pagination"]'))
      });
      return;
    }

    const catToggle = event.target.closest('[data-nexxi-cat-toggle]');
    if (catToggle) {
      event.preventDefault();
      event.stopPropagation();
      const group = catToggle.closest('.nexxi-cat-group');
      if (!group) return;
      const open = group.classList.toggle('is-open');
      catToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
      return;
    }

    const moreToggle = event.target.closest('[data-nexxi-more-toggle]');
    if (moreToggle) {
      if (!moreToggle.dataset.moreLabel) {
        moreToggle.dataset.moreLabel = moreToggle.textContent;
      }
      const items = $$(`[data-nexxi-more="${moreToggle.dataset.nexxiMoreToggle}"]`);
      const open = items.some(item => item.classList.contains('hidden'));
      items.forEach(item => item.classList.toggle('hidden', !open));
      moreToggle.textContent = open ? 'Thu gọn' : moreToggle.dataset.moreLabel;
    }
  });

  document.addEventListener('change', event => {
    const select = event.target.closest('[data-nexxi-sort]');
    if (select) {
      const val = (select.value || '').trim();
      if (!val) return;
      if (/^https?:\/\//i.test(val) || val.startsWith('/')) {
        if (isShopListingPage()) navigateShopNoReload(val, { push: true });
        else location.href = val;
        return;
      }
      const url = listingUrl();
      url.searchParams.set('orderby', val);
      const nextUrl = url.toString();
      if (isShopListingPage()) navigateShopNoReload(nextUrl, { push: true });
      else location.href = nextUrl;
      return;
    }

    const filterBox = event.target.closest('[data-nexxi-filter]');
    if (filterBox) {
      const slug = filterBox.dataset.nexxiFilter;
      const values = $$(`[data-nexxi-filter="${slug}"]:checked`).map(box => box.value);
      const url = listingUrl();
      if (values.length) url.searchParams.set('filter_' + slug, values.join(',')); else url.searchParams.delete('filter_' + slug);
      if (values.length > 1) url.searchParams.set('query_type_' + slug, 'or'); else url.searchParams.delete('query_type_' + slug);
      const nextUrl = url.toString();
      if (isShopListingPage()) navigateShopNoReload(nextUrl, { push: true });
      else location.href = nextUrl;
      return;
    }

    const priceRange = event.target.closest('[data-nexxi-price]');
    if (priceRange) {
      const url = listingUrl();
      if (Number(priceRange.value) >= Number(priceRange.max)) url.searchParams.delete('max_price');
      else url.searchParams.set('max_price', priceRange.value);
      const nextUrl = url.toString();
      if (isShopListingPage()) navigateShopNoReload(nextUrl, { push: true });
      else location.href = nextUrl;
    }
  });

  document.addEventListener('input', event => {
    const priceRange = event.target.closest('[data-nexxi-price]');
    if (!priceRange) return;
    const label = $('[data-nexxi-price-label]');
    const short = value => (value >= 1000 ? new Intl.NumberFormat('vi-VN').format(Math.round(value / 1000)) + 'k' : String(value));
    const min = Number(priceRange.dataset.min || priceRange.min || 0);
    if (label) label.textContent = `${short(min)} - ${short(Number(priceRange.value))} đ`;
  });

  window.addEventListener('popstate', () => {
    if (isShopListingPage()) {
      navigateShopNoReload(location.href, { push: false, scroll: false });
    }
  });

  /* ---------- Home: best-seller tabs ---------- */
  window.filterItems = (category, button) => {
    $$('#filter-tab-group .filter-tab').forEach(tab => {
      const on = tab === button;
      tab.classList.toggle('bg-primary', on);
      tab.classList.toggle('text-on-primary', on);
      tab.classList.toggle('shadow-sm', on);
      tab.classList.toggle('bg-surface-container-low', !on);
      tab.classList.toggle('text-on-surface-variant', !on);
    });
    $$('#product-grid [data-nexxi-card]').forEach(card => { card.hidden = category !== 'all' && card.dataset.category !== category; });
  };
  window.scrollBestSeller = direction => { $('#product-grid')?.scrollBy({left: direction * 280, behavior: 'smooth'}); };

  /* ---------- Size advisor (home section + product page) ---------- */
  const adviseSize = (weight, height) => {
    if (!chart.length || !(weight > 0) || !(height > 0)) return null;
    const byHeight = chart.reduce((best, row) => (Math.abs(height - row[3]) <= Math.abs(height - best[3]) ? row : best), chart[0])[0];
    const gap = row => (weight < row[1] ? row[1] - weight : weight > row[2] ? weight - row[2] : 0);
    const byWeight = chart.reduce((best, row) => (gap(row) <= gap(best) ? row : best), chart[0])[0];
    return chart.find(row => row[0] === Math.max(byHeight, byWeight));
  };
  $$('[data-nexxi-size-advisor]').forEach(box => {
    const weight = $('[data-advisor-weight]', box);
    const height = $('[data-advisor-height]', box);
    const title = $('[data-advisor-title]', box);
    const desc = $('[data-advisor-desc]', box);
    const link = $('[data-advisor-link]', box);
    const apply = $('[data-advisor-apply]', box);
    const update = () => {
      const w = Number(weight?.value);
      const h = Number(height?.value);
      const row = (w >= 6 && w <= 60 && h >= 60 && h <= 180) ? adviseSize(w, h) : null;
      box.dataset.advised = row ? String(row[0]) : '';
      if (!title) return;
      if (!row) {
        title.textContent = 'Mẹ nhập cân nặng 8–55 kg và chiều cao 75–170 cm nhé';
        if (desc) desc.textContent = 'Bảng size chỉ mang tính tham khảo.';
        return;
      }
      title.replaceChildren('Khuyên dùng: ');
      const strong = document.createElement('strong');
      strong.className = 'text-secondary font-bold';
      strong.textContent = `Size ${row[0]} (${row[1]}–${row[2]} kg)`;
      title.appendChild(strong);
      if (desc) desc.textContent = 'Nếu bé nằm giữa hai size, mẹ chọn size lớn hơn để bé mặc thoải mái lâu hơn.';
      if (link) {
        const url = new URL(config.shop || '/', location.origin);
        url.searchParams.set('filter_size', 'size-' + row[0]);
        link.href = url.toString();
        link.setAttribute('rel', 'nofollow');
      }
      $$('[data-size-row]').forEach(tr => {
        const on = Number(tr.dataset.sizeRow) === row[0];
        tr.classList.toggle('bg-secondary-fixed', on);
        tr.classList.toggle('font-bold', on);
      });
    };
    [weight, height].forEach(input => input?.addEventListener('input', update));
    apply?.addEventListener('click', () => {
      const size = Number(box.dataset.advised);
      const pill = $(`[data-nexxi-pill][data-number="${size}"]`);
      if (!size) { toast('Mẹ nhập cân nặng và chiều cao của bé trước nhé', {icon: 'straighten'}); return; }
      if (!pill) { toast(`Mẫu này chưa có Size ${size}, mẹ tham khảo mẫu khác nhé`, {error: true}); return; }
      if (pill.classList.contains('is-unavailable')) { toast(`Size ${size} đang tạm hết với phân loại đã chọn`, {error: true}); return; }
      pill.click();
      pill.scrollIntoView({behavior: 'smooth', block: 'center'});
    });
    update();
  });

  /* ---------- Product page ---------- */
  const product = config.currentProduct;
  if (config.screen === 'product' && product) {
    const variations = product.variations || [];
    const state = {attrs: {}, qty: 1};
    const mainImg = $('#mainProductImg');
    const zoom = $('[data-nexxi-zoom]');
    const showImage = src => {
      if (!src || !mainImg) return;
      mainImg.removeAttribute('srcset');
      mainImg.src = src;
      const matchedThumb = $$('[data-nexxi-thumb]').find(t => t.dataset.nexxiThumb === src);
      if (zoom) zoom.href = (matchedThumb && matchedThumb.dataset.nexxiFull) || src;
      if (matchedThumb) {
        $$('[data-nexxi-thumb]').forEach(other => {
          const on = other === matchedThumb;
          other.classList.toggle('ring-2', on);
          other.classList.toggle('ring-secondary-container', on);
          other.classList.toggle('opacity-70', !on);
        });
      }
    };

    $$('[data-nexxi-thumb]').forEach(thumb => thumb.addEventListener('click', () => {
      showImage(thumb.dataset.nexxiThumb);
      $$('[data-nexxi-thumb]').forEach(other => {
        const on = other === thumb;
        other.classList.toggle('ring-2', on);
        other.classList.toggle('ring-secondary-container', on);
        other.classList.toggle('opacity-70', !on);
      });
    }));

    // 5-item horizontal thumbnail carousel with wrap-around arrows (never changes main image).
    const thumbCarousel = $('[data-nexxi-thumb-carousel]');
    if (thumbCarousel) {
      const track = $('[data-nexxi-thumb-track]', thumbCarousel);
      const thumbs = $$('[data-nexxi-thumb]', thumbCarousel);
      const visibleCount = 5;
      let offsetIndex = 0;
      const maxOffset = () => Math.max(0, thumbs.length - visibleCount);

      const scrollToOffset = idx => {
        if (!track || !thumbs.length) return;
        const max = maxOffset();
        offsetIndex = Math.max(0, Math.min(max, idx));
        if (max === 0) {
          track.scrollTo({left: 0, behavior: 'smooth'});
          return;
        }
        const firstLeft = thumbs[0].offsetLeft;
        const targetLeft = thumbs[offsetIndex] ? (thumbs[offsetIndex].offsetLeft - firstLeft) : 0;
        track.scrollTo({left: targetLeft, behavior: 'smooth'});
      };

      $$('[data-nexxi-thumb-nav]', thumbCarousel).forEach(btn => btn.addEventListener('click', event => {
        event.preventDefault();
        event.stopPropagation();
        const dir = Number(btn.dataset.nexxiThumbNav) || 1;
        const max = maxOffset();
        if (max === 0) {
          track?.scrollTo({left: 0, behavior: 'smooth'});
          return;
        }
        if (dir > 0) {
          // If already at the last visible position, wrap around to the beginning (0)
          const atEnd = offsetIndex >= max || (track && track.scrollLeft >= (track.scrollWidth - track.clientWidth - 4));
          scrollToOffset(atEnd ? 0 : offsetIndex + 1);
        } else {
          // If already at the beginning, wrap around to the end (max)
          const atStart = offsetIndex <= 0 && (!track || track.scrollLeft <= 4);
          scrollToOffset(atStart ? max : offsetIndex - 1);
        }
      }));
    }

    // One selector group per variation attribute (colour, size or any custom attribute).
    const groups = $$('[data-nexxi-attr-group]').map(el => ({
      key: el.dataset.nexxiAttrGroup,
      label: el.dataset.label || 'phân loại',
      el,
      buttons: $$('[data-nexxi-attr]', el),
      selected: $('[data-nexxi-attr-selected]', el),
    }));
    // '' on a variation means "any value" for that attribute.
    const fits = (v, sel) => Object.entries(sel).every(([key, value]) => !value || !v.attrs || !v.attrs[key] || v.attrs[key] === value);
    const complete = () => groups.every(g => state.attrs[g.key]);
    const current = () => (product.type === 'variable' && complete() ? variations.find(v => fits(v, state.attrs)) || null : null);
    const available = (key, value) => variations.some(v => v.inStock && fits(v, {...state.attrs, [key]: value}));

    const paintOptions = () => groups.forEach(g => g.buttons.forEach(button => {
      const value = button.dataset.value;
      const on = state.attrs[g.key] === value;
      button.classList.toggle('is-unavailable', !available(g.key, value));
      button.classList.toggle('ring-2', on);
      button.classList.toggle('ring-secondary-container', on);
      button.classList.toggle('bg-secondary-fixed', on);
      button.classList.toggle('bg-surface-container-low', !on);
      button.setAttribute('aria-pressed', on ? 'true' : 'false');
    }));
    const paintLabels = () => groups.forEach(g => {
      if (!g.selected) return;
      const button = g.buttons.find(b => b.dataset.value === state.attrs[g.key]);
      g.selected.textContent = button ? button.dataset.name : g.selected.dataset.placeholder;
    });

    const qtyEl = $('#productQtyDisplay');
    const paintQty = () => { if (qtyEl) qtyEl.textContent = String(state.qty); };
    const priceEl = $('[data-nexxi-price]');
    const regularEl = $('[data-nexxi-regular]');
    const discountEl = $('[data-nexxi-discount]');
    const galleryDiscountEl = $('[data-nexxi-gallery-discount]');
    const stockEl = $('[data-nexxi-stock]');
    const defaults = {
      price: priceEl?.textContent,
      regular: regularEl?.textContent,
      regularHidden: regularEl?.classList.contains('hidden'),
      discount: discountEl?.textContent,
      discountHidden: discountEl?.classList.contains('hidden'),
      galleryDiscount: galleryDiscountEl?.textContent,
      galleryDiscountHidden: galleryDiscountEl?.classList.contains('hidden'),
      stock: stockEl?.textContent
    };
    const maxQty = () => { const v = current(); const max = Number(v ? v.max : product.max); return max > 0 ? max : 99; };
    const paintVariation = () => {
      // Switch main product image if a selected classification/color button or variation has an image
      let targetImg = '';
      groups.forEach(g => {
        const activeBtn = g.buttons.find(b => b.dataset.value === state.attrs[g.key] && b.dataset.image);
        if (activeBtn && activeBtn.dataset.image) targetImg = activeBtn.dataset.image;
      });
      const v = current();
      if (!targetImg && v && v.image) {
        targetImg = v.image;
      } else if (!targetImg && Object.values(state.attrs).some(Boolean)) {
        const imgVar = variations.find(x => x.image && fits(x, state.attrs));
        if (imgVar && imgVar.image) targetImg = imgVar.image;
      }
      if (targetImg) showImage(targetImg);

      if (!v) {
        const partial = Object.values(state.attrs).some(Boolean) ? variations.filter(x => fits(x, state.attrs)) : [];
        if (partial.length) {
          const minP = Math.min(...partial.map(x => Number(x.price) || 0));
          const maxP = Math.max(...partial.map(x => Number(x.price) || 0));
          const minR = Math.min(...partial.map(x => Number(x.regular) || 0));
          const maxR = Math.max(...partial.map(x => Number(x.regular) || 0));
          const pOnSale = minR > minP || maxR > maxP;
          const pPct = pOnSale && minR > 0 ? '-' + Math.round((1 - minP / minR) * 100) + '%' : defaults.discount;
          if (priceEl) priceEl.textContent = Math.round(maxP) > Math.round(minP) ? `${money(minP)} – ${money(maxP)}` : money(minP);
          if (regularEl) {
            regularEl.textContent = Math.round(maxR) > Math.round(minR) ? `${money(minR)} – ${money(maxR)}` : money(minR);
            regularEl.classList.toggle('hidden', !pOnSale);
          }
          if (discountEl) { discountEl.textContent = pPct; discountEl.classList.toggle('hidden', !pOnSale); }
          if (galleryDiscountEl) { galleryDiscountEl.textContent = pPct; galleryDiscountEl.classList.toggle('hidden', !pOnSale); }
          if (stockEl) stockEl.textContent = defaults.stock;
          return;
        }
        if (priceEl) priceEl.textContent = defaults.price;
        if (regularEl) { regularEl.textContent = defaults.regular; regularEl.classList.toggle('hidden', defaults.regularHidden); }
        if (discountEl) { discountEl.textContent = defaults.discount; discountEl.classList.toggle('hidden', defaults.discountHidden); }
        if (galleryDiscountEl) { galleryDiscountEl.textContent = defaults.galleryDiscount; galleryDiscountEl.classList.toggle('hidden', defaults.galleryDiscountHidden); }
        if (stockEl) stockEl.textContent = defaults.stock;
        return;
      }
      const onSale = v.regular > v.price;
      const pctText = '-' + Math.round((1 - v.price / v.regular) * 100) + '%';
      if (priceEl) priceEl.textContent = money(v.price);
      if (regularEl) { regularEl.textContent = money(v.regular); regularEl.classList.toggle('hidden', !onSale); }
      if (discountEl) { discountEl.textContent = pctText; discountEl.classList.toggle('hidden', !onSale); }
      if (galleryDiscountEl) { galleryDiscountEl.textContent = pctText; galleryDiscountEl.classList.toggle('hidden', !onSale); }
      if (stockEl) stockEl.textContent = !v.inStock ? 'Tạm hết hàng' : (v.stock !== null && v.stock <= 10 ? `Chỉ còn ${v.stock} chiếc` : 'Còn hàng – giao ngay');
      state.qty = Math.min(state.qty, maxQty());
      paintQty();
    };
    const repaint = () => { paintLabels(); paintOptions(); paintVariation(); };

    const select = (key, value) => {
      state.attrs[key] = value;
      if (value) {
        // Drop other choices that no longer combine with this one.
        groups.forEach(g => {
          if (g.key !== key && state.attrs[g.key] && !variations.some(v => v.inStock && fits(v, {[key]: value, [g.key]: state.attrs[g.key]}))) state.attrs[g.key] = '';
        });
        // Auto-pick a group when only one option is left.
        groups.forEach(g => {
          if (state.attrs[g.key]) return;
          const left = g.buttons.filter(b => available(g.key, b.dataset.value));
          if (left.length === 1) state.attrs[g.key] = left[0].dataset.value;
        });
      }
      $('[data-nexxi-size-hint]')?.classList.add('hidden');
      groups.forEach(g => g.el.classList.remove('nexxi-attr-missing'));
      repaint();
    };
    groups.forEach(g => g.buttons.forEach(button => button.addEventListener('click', () => {
      select(g.key, state.attrs[g.key] === button.dataset.value ? '' : button.dataset.value);
    })));
    groups.forEach(g => { if (g.buttons.length === 1) state.attrs[g.key] = g.buttons[0].dataset.value; });
    repaint();

    $$('[data-nexxi-qty]').forEach(button => button.addEventListener('click', () => {
      state.qty = Math.min(maxQty(), Math.max(1, state.qty + Number(button.dataset.nexxiQty)));
      paintQty();
    }));

    // Variations with an "any value" attribute need the chosen values posted: use WooCommerce's form handler.
    const postForm = (v, buyNow) => {
      const form = document.createElement('form');
      form.method = 'post';
      form.action = buyNow ? config.checkout : (config.cart || product.url);
      const fields = {'add-to-cart': product.id, product_id: product.id, variation_id: v.id, quantity: state.qty};
      groups.forEach(g => {
        const b = g.buttons.find(x => x.dataset.value === state.attrs[g.key]);
        if (b) {
          if (g.key === 'nexxi_color') {
            fields['nexxi_color'] = b.dataset.name || b.dataset.raw || b.dataset.value;
          } else {
            fields['attribute_' + g.key] = b.dataset.raw || b.dataset.value;
          }
        }
      });
      Object.entries(fields).forEach(([name, value]) => { const input = document.createElement('input'); input.type = 'hidden'; input.name = name; input.value = String(value); form.appendChild(input); });
      document.body.appendChild(form);
      form.submit();
    };

    const purchase = async (button, buyNow) => {
      let target = product.id;
      if (product.type === 'variable') {
        const v = current();
        if (!v) {
          const missing = groups.find(g => !state.attrs[g.key]);
          const what = missing ? missing.label : 'phân loại';
          const hint = $('[data-nexxi-size-hint]');
          if (hint) { hint.textContent = `Mẹ chọn ${what} cho bé trước khi ${buyNow ? 'mua' : 'thêm vào giỏ'} nhé!`; hint.classList.remove('hidden'); }
          toast(missing ? `Mẹ chọn ${what} cho bé trước nhé!` : 'Phân loại này tạm hết, mẹ chọn phân loại khác nhé!', {icon: 'straighten', error: !missing});
          if (missing) { missing.el.classList.add('nexxi-attr-missing'); missing.el.scrollIntoView({behavior: 'smooth', block: 'center'}); }
          return;
        }
        if (!v.inStock) { failedToast(); return; }
        if (v.any || state.attrs.nexxi_color) { postForm(v, buyNow); return; }
        target = v.id;
      } else if (product.type !== 'simple') {
        return;
      }
      busy(button, true);
      try {
        await addToCart(target, state.qty, buyNow);
        if (buyNow) { location.href = config.checkout; return; }
        addedToast(product.name);
      } catch (error) { failedToast(error); }
      busy(button, false);
    };
    $('[data-nexxi-pdp-add]')?.addEventListener('click', event => purchase(event.currentTarget, false));
    $('[data-nexxi-pdp-buy]')?.addEventListener('click', event => purchase(event.currentTarget, true));

    // Tabs.
    const tabs = $$('[data-nexxi-tab]');
    const activeClass = tabs[0]?.className || '';
    const idleClass = tabs[1]?.className.replace(' flex items-center gap-1.5', '') || '';
    const showTab = name => tabs.forEach(tab => {
      const on = tab.dataset.nexxiTab === name;
      const extra = tab.dataset.nexxiTab === 'reviews' ? ' flex items-center gap-1.5' : '';
      tab.className = (on ? activeClass.replace(' flex items-center gap-1.5', '') : idleClass) + extra;
      tab.setAttribute('aria-selected', on ? 'true' : 'false');
      document.getElementById('tabContent-' + tab.dataset.nexxiTab)?.classList.toggle('hidden', !on);
    });
    tabs.forEach(tab => tab.addEventListener('click', () => showTab(tab.dataset.nexxiTab)));
    $$('[data-nexxi-tab-link]').forEach(link => link.addEventListener('click', event => {
      event.preventDefault();
      showTab(link.dataset.nexxiTabLink);
      document.getElementById('danh-gia-tab')?.scrollIntoView({behavior: 'smooth', block: 'center'});
    }));
    if (location.hash === '#danh-gia-tab' || /^#comment-\d+$/.test(location.hash)) showTab('reviews');

    $('[data-nexxi-size-table-open]')?.addEventListener('click', () => {
      const table = $('[data-nexxi-size-table]');
      if (!table) return;
      table.open = true;
      table.scrollIntoView({behavior: 'smooth', block: 'center'});
    });

    // Review stars.
    $$('[data-nexxi-star]').forEach(input => input.addEventListener('change', () => {
      const value = Number(input.value);
      $$('[data-star-icon]').forEach(icon => { icon.style.fontVariationSettings = `'FILL' ${Number(icon.dataset.starIcon) <= value ? 1 : 0}`; });
    }));
  }

  /* ---------- Cart page ---------- */
  $$('.nexxi-cart-qty').forEach(input => input.addEventListener('input', () => {
    const button = $('.woocommerce-cart-form button[name="update_cart"]');
    if (button) button.disabled = false;
  }));

  /* ---------- Mobile Drawer & Mobile Shop Filter Toggle ---------- */
  const mobDrawer = $('#nexxi-mobile-drawer');
  const setMobDrawer = (open, focusSearch = false) => {
    if (!mobDrawer) return;
    mobDrawer.classList.toggle('is-open', open);
    mobDrawer.setAttribute('aria-hidden', open ? 'false' : 'true');
    document.body.classList.toggle('nexxi-mob-drawer-open', open);
    $$('[data-nexxi-mob-menu-open]').forEach(btn => btn.setAttribute('aria-expanded', open ? 'true' : 'false'));
    if (open && focusSearch) {
      setTimeout(() => $('[data-nexxi-mob-search-input]', mobDrawer)?.focus(), 120);
    }
  };
  $$('[data-nexxi-mob-menu-open]').forEach(btn => btn.addEventListener('click', e => {
    e.preventDefault();
    setMobDrawer(!mobDrawer?.classList.contains('is-open'), false);
  }));
  $$('[data-nexxi-mob-search-open]').forEach(btn => btn.addEventListener('click', e => {
    e.preventDefault();
    setMobDrawer(true, true);
  }));
  $$('[data-nexxi-mob-close]').forEach(el => el.addEventListener('click', () => setMobDrawer(false)));
  document.addEventListener('keydown', e => {
    if (e.key === 'Escape' && mobDrawer?.classList.contains('is-open')) setMobDrawer(false);
  });

  document.addEventListener('click', e => {
    const btn = e.target.closest('[data-nexxi-mobile-filter-toggle]');
    if (!btn || window.innerWidth >= 1024) return;
    e.preventDefault();
    const card = btn.closest('.nexxi-shop-filter-card');
    if (!card) return;
    const isOpen = card.classList.toggle('is-open');
    btn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
  });

  /* ---------- Hero Background Banner Slideshow (5s/slide, up to 10 banners) ---------- */
  const initHeroSlider = () => {
    const slider = $('[data-nexxi-hero-slider]');
    if (!slider) return;
    const section = slider.closest('[data-nxr="home-hero"]') || slider.parentElement;
    let dotsWrap = $('[data-nexxi-hero-dots]', section);
    if (!dotsWrap && section) {
      dotsWrap = document.createElement('div');
      dotsWrap.className = 'nexxi-hero-bg__nav relative z-20 flex items-center justify-center gap-2 pt-space-md';
      dotsWrap.setAttribute('data-nexxi-hero-dots', '');
      dotsWrap.setAttribute('aria-label', 'Chuyển ảnh nền banner');
      section.appendChild(dotsWrap);
    }

    let prevBtn = $('[data-nexxi-hero-prev]', slider);
    let nextBtn = $('[data-nexxi-hero-next]', slider);
    if (!prevBtn) {
      prevBtn = document.createElement('button');
      prevBtn.type = 'button';
      prevBtn.className = 'nexxi-hero-bg__arrow nexxi-hero-bg__arrow--prev';
      prevBtn.setAttribute('data-nexxi-hero-prev', '');
      prevBtn.setAttribute('aria-label', 'Ảnh banner trước');
      prevBtn.innerHTML = '<span class="material-symbols-outlined" aria-hidden="true">chevron_left</span>';
      slider.appendChild(prevBtn);
    }
    if (!nextBtn) {
      nextBtn = document.createElement('button');
      nextBtn.type = 'button';
      nextBtn.className = 'nexxi-hero-bg__arrow nexxi-hero-bg__arrow--next';
      nextBtn.setAttribute('data-nexxi-hero-next', '');
      nextBtn.setAttribute('aria-label', 'Ảnh banner tiếp theo');
      nextBtn.innerHTML = '<span class="material-symbols-outlined" aria-hidden="true">chevron_right</span>';
      slider.appendChild(nextBtn);
    }

    const intervalMs = Number(slider.getAttribute('data-interval')) || 5000;
    const slidesContainer = $('.nexxi-hero-bg__slides', slider) || slider;
    const inCustomizer = Boolean(window.wp && window.wp.customize);
    const bootTs = Date.now();
    let activeSlides = [];
    let currentIndex = 0;
    let timer = null;
    let bootDelayTimer = null;
    let preloadTimer = null;
    let isHovered = false;
    let firstSlideReady = false;
    let bgHydrateScheduled = false;

    const hydrateSlide = slideEl => {
      const img = slideEl ? $('img', slideEl) : null;
      if (!img) return;
      const desktopSrc = (img.getAttribute('data-hero-src') || '').trim();
      const mobileSrc = (img.getAttribute('data-hero-mobile-src') || '').trim();
      if (!desktopSrc && !mobileSrc) {
        if (img.getAttribute('loading') === 'lazy') {
          img.setAttribute('loading', 'eager');
        }
        return;
      }
      const chosenSrc = (window.innerWidth < 768 && mobileSrc) ? mobileSrc : (desktopSrc || mobileSrc);
      if (chosenSrc) {
        img.removeAttribute('srcset');
        img.setAttribute('src', chosenSrc);
        img.removeAttribute('data-hero-src');
        img.removeAttribute('data-hero-mobile-src');
        img.removeAttribute('loading');
      }
    };

    const scheduleBackgroundHydration = () => {
      if (bgHydrateScheduled || inCustomizer || activeSlides.length <= 1) return;
      bgHydrateScheduled = true;
      const runQueue = () => {
        const queue = activeSlides.slice(1);
        let qIdx = 0;
        const step = () => {
          if (qIdx >= queue.length) return;
          hydrateSlide(queue[qIdx++]);
          if (qIdx < queue.length) {
            if (typeof window.requestIdleCallback === 'function') {
              window.requestIdleCallback(() => setTimeout(step, 350), { timeout: 1500 });
            } else {
              setTimeout(step, 450);
            }
          }
        };
        if (typeof window.requestIdleCallback === 'function') {
          window.requestIdleCallback(step, { timeout: 2000 });
        } else {
          step();
        }
      };
      const triggerAfterLoad = () => setTimeout(runQueue, 2500);
      if (document.readyState === 'complete') triggerAfterLoad();
      else window.addEventListener('load', triggerAfterLoad, { once: true });
    };

    const applySlideOrder = () => {
      const rawOrder = (slider.getAttribute('data-order') || '1,2,3,4,5,6,7,8,9,10').split(',');
      const currentNodes = $$('.nexxi-hero-bg__slide', slidesContainer);
      const bySlot = new Map();
      currentNodes.forEach((node, idx) => {
        const slot = Number(node.getAttribute('data-hero-slot')) || (idx + 1);
        bySlot.set(slot, node);
      });
      const ordered = [];
      rawOrder.forEach(part => {
        const slot = Number(part.trim());
        if (bySlot.has(slot)) {
          ordered.push(bySlot.get(slot));
          bySlot.delete(slot);
        }
      });
      bySlot.forEach(node => ordered.push(node));
      ordered.forEach((node, idx) => {
        node.setAttribute('data-hero-slide', String(idx));
        slidesContainer.appendChild(node);
      });
      return ordered;
    };

    const getValidSlides = () => applySlideOrder().filter(slide => {
      const img = $('img', slide);
      const src = (img?.getAttribute('src') || '').trim();
      const lazySrc = (img?.getAttribute('data-hero-src') || img?.getAttribute('data-hero-mobile-src') || '').trim();
      const hasRealSrc = src !== '' && !src.endsWith('/') && !src.startsWith('data:');
      const valid = hasRealSrc || (lazySrc !== '' && !lazySrc.endsWith('/'));
      slide.classList.toggle('is-empty', !valid);
      if (!valid) slide.classList.remove('is-active');
      return valid;
    });

    const stopTimer = () => {
      if (bootDelayTimer) {
        clearTimeout(bootDelayTimer);
        bootDelayTimer = null;
      }
      if (timer) {
        clearInterval(timer);
        timer = null;
      }
    };

    const launchInterval = () => {
      stopTimer();
      if (activeSlides.length <= 1 || isHovered || document.hidden) return;
      timer = setInterval(() => {
        const nextIdx = (currentIndex + 1) % activeSlides.length;
        hydrateSlide(activeSlides[nextIdx]);
        goTo(nextIdx, false);
      }, intervalMs);
    };

    const startTimer = () => {
      stopTimer();
      if (activeSlides.length <= 1 || isHovered || document.hidden) return;
      if (firstSlideReady) {
        launchInterval();
        return;
      }
      // Lock LCP onto Slide #1: wait until Slide #1 finishes loading AND at least 5000ms after DOMContentLoaded.
      const firstImg = activeSlides[0] ? $('img', activeSlides[0]) : null;
      const armWhenReady = () => {
        if (firstSlideReady) return;
        firstSlideReady = true;
        const remainingMinMs = Math.max(0, 5000 - (Date.now() - bootTs));
        if (remainingMinMs > 0) {
          bootDelayTimer = setTimeout(() => {
            bootDelayTimer = null;
            if (activeSlides.length <= 1 || isHovered || document.hidden) return;
            const nextIdx = (currentIndex + 1) % activeSlides.length;
            hydrateSlide(activeSlides[nextIdx]);
            goTo(nextIdx, true);
          }, remainingMinMs);
        } else {
          launchInterval();
        }
      };
      if (!firstImg || (firstImg.complete && firstImg.naturalWidth > 0)) {
        armWhenReady();
      } else {
        firstImg.addEventListener('load', armWhenReady, { once: true });
        firstImg.addEventListener('error', armWhenReady, { once: true });
        bootDelayTimer = setTimeout(armWhenReady, 5000);
      }
    };

    const goTo = (index, restartTimer = true, isInitialBoot = false) => {
      if (!activeSlides.length) return;
      currentIndex = ((index % activeSlides.length) + activeSlides.length) % activeSlides.length;
      hydrateSlide(activeSlides[currentIndex]);
      if (preloadTimer) clearTimeout(preloadTimer);
      if (activeSlides.length > 1 && !isInitialBoot) {
        const nextSlide = activeSlides[(currentIndex + 1) % activeSlides.length];
        hydrateSlide(nextSlide);
        const afterNextSlide = activeSlides[(currentIndex + 2) % activeSlides.length];
        if (afterNextSlide && afterNextSlide !== nextSlide) {
          preloadTimer = setTimeout(() => hydrateSlide(afterNextSlide), 1400);
        }
      }
      activeSlides.forEach((slide, idx) => {
        const isCurrent = idx === currentIndex;
        slide.classList.toggle('is-active', isCurrent);
        slide.setAttribute('aria-hidden', isCurrent ? 'false' : 'true');
      });
      if (dotsWrap) {
        $$('.nexxi-hero-bg__dot', dotsWrap).forEach((dot, idx) => {
          const isMatch = idx === currentIndex;
          dot.classList.remove('is-active');
          if (isMatch) {
            void dot.offsetWidth; // Restart 5s CSS progress bar animation
            dot.classList.add('is-active');
          }
          dot.setAttribute('aria-current', isMatch ? 'true' : 'false');
        });
      }
      if (restartTimer) startTimer();
    };

    const rebuild = (focusKey = null, isInitialBoot = false) => {
      activeSlides = getValidSlides();
      if (section) {
        if (activeSlides.length === 0 && !inCustomizer) {
          section.setAttribute('data-hero-empty', '1');
        } else {
          section.removeAttribute('data-hero-empty');
        }
      }
      const hasMultiple = activeSlides.length > 1;
      if (prevBtn) prevBtn.style.display = hasMultiple ? '' : 'none';
      if (nextBtn) nextBtn.style.display = hasMultiple ? '' : 'none';
      if (dotsWrap) {
        dotsWrap.replaceChildren();
        if (hasMultiple) {
          activeSlides.forEach((slide, idx) => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'nexxi-hero-bg__dot' + (idx === 0 ? ' is-active' : '');
            btn.setAttribute('aria-label', `Ảnh banner ${idx + 1}`);
            btn.addEventListener('click', e => {
              e.preventDefault();
              firstSlideReady = true;
              goTo(idx, true);
            });
            dotsWrap.appendChild(btn);
          });
          dotsWrap.style.display = '';
        } else {
          dotsWrap.style.display = 'none';
        }
      }
      if (!activeSlides.length) {
        stopTimer();
        return;
      }
      let targetIdx = currentIndex < activeSlides.length ? currentIndex : 0;
      if (focusKey) {
        const foundIdx = activeSlides.findIndex(s => $('img', s)?.getAttribute('data-nxi') === focusKey);
        if (foundIdx !== -1) targetIdx = foundIdx;
      }
      goTo(targetIdx, true, isInitialBoot);
      scheduleBackgroundHydration();
    };

    prevBtn.addEventListener('click', e => {
      e.preventDefault();
      if (activeSlides.length > 1) {
        firstSlideReady = true;
        goTo(currentIndex - 1, true);
      }
    });
    nextBtn.addEventListener('click', e => {
      e.preventDefault();
      if (activeSlides.length > 1) {
        firstSlideReady = true;
        goTo(currentIndex + 1, true);
      }
    });

    // Touch swipe left/right on phones & tablets (passive so vertical page scroll is never blocked)
    let touchStartX = 0;
    let touchStartY = 0;
    slider.addEventListener('touchstart', e => {
      if (!e.touches || e.touches.length !== 1) return;
      touchStartX = e.touches[0].clientX;
      touchStartY = e.touches[0].clientY;
    }, { passive: true });
    slider.addEventListener('touchend', e => {
      if (activeSlides.length <= 1 || !e.changedTouches || !e.changedTouches.length) return;
      const dx = e.changedTouches[0].clientX - touchStartX;
      const dy = e.changedTouches[0].clientY - touchStartY;
      if (Math.abs(dx) > 40 && Math.abs(dx) > Math.abs(dy) * 1.25) {
        firstSlideReady = true;
        goTo(dx < 0 ? currentIndex + 1 : currentIndex - 1, true);
      }
    }, { passive: true });

    // Pause auto-advance while hovering with a fine pointer on desktop
    if (section && window.matchMedia && window.matchMedia('(hover: hover) and (pointer: fine)').matches) {
      section.addEventListener('mouseenter', () => {
        isHovered = true;
        stopTimer();
      });
      section.addEventListener('mouseleave', () => {
        isHovered = false;
        if (activeSlides.length > 1) goTo(currentIndex, true);
      });
    }

    document.addEventListener('visibilitychange', () => {
      if (document.hidden) stopTimer();
      else if (activeSlides.length > 1) goTo(currentIndex, true);
    });

    rebuild(null, true);
    document.addEventListener('nexxi:hero-slider-refresh', e => {
      rebuild(e.detail?.key || null, false);
    });
  };

  /* ---------- Home Flash Sale 5x2 Horizontal Carousel ---------- */
  const initFlashSaleCarousel = () => {
    const wrap = $('[data-nx="home-flash-grid"]');
    if (!wrap) return;
    const track = $('[data-nexxi-fs-track]', wrap);
    const prevBtn = $('[data-nexxi-fs-prev]', wrap);
    const nextBtn = $('[data-nexxi-fs-next]', wrap);
    if (!track) return;

    const getStep = () => {
      const firstItem = $('.nexxi-fs-item', track);
      const itemW = firstItem ? firstItem.getBoundingClientRect().width + 14.4 : track.clientWidth / 5;
      return Math.max(itemW * 2, track.clientWidth * 0.6);
    };

    const scrollDir = dir => {
      const maxScroll = Math.max(0, track.scrollWidth - track.clientWidth);
      if (maxScroll <= 4) {
        track.animate(
          [
            { transform: 'translateX(0px)' },
            { transform: `translateX(${dir > 0 ? '-14px' : '14px'})` },
            { transform: 'translateX(0px)' }
          ],
          { duration: 260, easing: 'ease-out' }
        );
        return;
      }
      const step = getStep();
      if (dir > 0) {
        if (track.scrollLeft >= maxScroll - 6) {
          track.scrollTo({ left: 0, behavior: 'smooth' });
        } else {
          track.scrollBy({ left: step, behavior: 'smooth' });
        }
      } else {
        if (track.scrollLeft <= 6) {
          track.scrollTo({ left: maxScroll, behavior: 'smooth' });
        } else {
          track.scrollBy({ left: -step, behavior: 'smooth' });
        }
      }
    };

    if (prevBtn) {
      prevBtn.addEventListener('click', e => {
        e.preventDefault();
        scrollDir(-1);
      });
    }
    if (nextBtn) {
      nextBtn.addEventListener('click', e => {
        e.preventDefault();
        scrollDir(1);
      });
    }
  };

  /* ---------- Flash Sale Page: Show More / Collapse + Upward Fade Mask ---------- */
  const initFlashPageShowMore = () => {
    const grid = $('[data-nx="flash-grid"]');
    const wrap = $('[data-nexxi-flash-more-wrap]');
    if (!grid || !wrap) return;

    const btn = $('[data-nexxi-flash-toggle]', wrap);
    const labelEl = $('[data-nexxi-flash-label]', wrap);
    const iconEl = $('[data-nexxi-flash-icon]', wrap);
    const sparkleEl = $('.nexxi-flash-toggle-btn__sparkle', wrap);
    if (!btn) return;

    const initialLimit = Math.max(1, parseInt(wrap.getAttribute('data-initial') || '10', 10));
    const step = Math.max(1, parseInt(wrap.getAttribute('data-step') || '10', 10));

    const syncState = () => {
      const allItems = $$('[data-nexxi-flash-item]', grid);
      const hiddenItems = allItems.filter(el => el.classList.contains('is-hidden'));
      if (hiddenItems.length > 0) {
        wrap.classList.add('has-more');
        wrap.classList.remove('is-expanded');
        btn.classList.add('is-more');
        btn.classList.remove('is-less');
        if (sparkleEl) sparkleEl.textContent = '✨';
        if (labelEl) labelEl.textContent = `Xem Thêm ${hiddenItems.length} Deal Săn Giờ Vàng Đang Mở`;
        if (iconEl) iconEl.textContent = 'keyboard_double_arrow_down';
      } else {
        wrap.classList.remove('has-more');
        wrap.classList.add('is-expanded');
        btn.classList.remove('is-more');
        btn.classList.add('is-less');
        if (sparkleEl) sparkleEl.textContent = '🔥';
        if (labelEl) labelEl.textContent = 'Thu Gọn Danh Sách Deal';
        if (iconEl) iconEl.textContent = 'keyboard_double_arrow_up';
      }
    };

    btn.addEventListener('click', e => {
      e.preventDefault();
      const allItems = $$('[data-nexxi-flash-item]', grid);
      const hiddenItems = allItems.filter(el => el.classList.contains('is-hidden'));

      if (hiddenItems.length > 0) {
        const toShow = hiddenItems.slice(0, step);
        toShow.forEach((el, idx) => {
          el.classList.remove('is-hidden', 'is-collapsing');
          el.style.animationDelay = `${idx * 45}ms`;
          el.classList.add('is-revealing');
          setTimeout(() => {
            el.classList.remove('is-revealing');
            el.style.animationDelay = '';
          }, 520 + idx * 45);
        });
        syncState();
      } else {
        const extraItems = allItems.slice(initialLimit);
        extraItems.forEach(el => {
          el.classList.remove('is-revealing');
          el.classList.add('is-collapsing');
        });
        setTimeout(() => {
          extraItems.forEach(el => {
            el.classList.remove('is-collapsing');
            el.classList.add('is-hidden');
          });
          syncState();
          const gridRect = grid.getBoundingClientRect();
          if (gridRect.top < 0) {
            const topY = window.scrollY + gridRect.top - 110;
            window.scrollTo({ top: Math.max(0, topY), behavior: 'smooth' });
          }
        }, 210);
      }
    });

    syncState();
  };

  /* ---------- Exact 0px Gap Between Sticky Header & Main/Banner ---------- */
  const syncHeaderOffset = () => {
    const header = $('body > header');
    const main = $('body > header + main') || $('main');
    if (!header || !main) return;
    header.style.setProperty('position', 'sticky', 'important');
    main.style.setProperty('padding-top', '0px', 'important');
    main.style.setProperty('margin-top', '0px', 'important');
  };

  syncHeaderOffset();
  initHeroSlider();
  initFlashSaleCarousel();
  initFlashPageShowMore();
  initCards();
  paintWishlist();
  renderWishlistPage();
})();
