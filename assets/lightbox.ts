import type { SiPost } from './components/post.js';
import { api } from './api.js';

// Full-screen photo viewer with author bar, zoom (tap, pinch, Ctrl+wheel, buttons), drag to pan, the post's actions and a comments panel;
// scrolling down shows the description, reactions, more photos by the author, facts and all comments with a comment form
const MAX = 5;
const STEPS = [1, 1.5, 2.5, 4, MAX];
const EMOJI: Record<string, string> = { love: '❤️', fire: '🔥', light: '✨', compo: '📐', wow: '🤯' };
const icon = (d: string) => `<svg viewBox="0 0 24 24" aria-hidden="true"><path d="${d}"/></svg>`;
const ICONS = {
  close: icon('M6 6l12 12M18 6L6 18'),
  previous: icon('M19 12H5m7 7-7-7 7-7'),
  next: icon('M5 12h14m-7-7 7 7-7 7'),
  smile: icon('M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM8.5 14.5s1.3 2 3.5 2 3.5-2 3.5-2M9 9.5h.01M15 9.5h.01'),
  comment: icon('M21 12a8.5 8.5 0 0 1-12.6 7.4L3 21l1.6-5.1A8.5 8.5 0 1 1 21 12z'),
  save: icon('M6 3h12v18l-6-4-6 4z'),
  minus: icon('M5 12h14'),
  plus: icon('M12 5v14M5 12h14'),
  edit: icon('M12 20h9M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z'),
};

const text = (root: Element, sel: string) => root.querySelector(sel)?.textContent?.trim() ?? '';
const GALLERY_KEY = 'si-photo-gallery';
type Gallery = { hrefs: string[]; returnTo: string; previousLabel: string; nextLabel: string };

function readGallery(): Gallery | null {
  try {
    const saved = sessionStorage.getItem(GALLERY_KEY);
    if (!saved) return null;
    const value = JSON.parse(saved) as Partial<Gallery>;
    if (!Array.isArray(value.hrefs) || typeof value.returnTo !== 'string') return null;
    const hrefs = value.hrefs.filter((href): href is string => typeof href === 'string' && new URL(href, location.href).origin === location.origin);
    const returnUrl = new URL(value.returnTo, location.href);
    if (returnUrl.origin !== location.origin || hrefs.length < 2) return null;
    return {
      hrefs,
      returnTo: returnUrl.href,
      previousLabel: value.previousLabel || 'Previous photo',
      nextLabel: value.nextLabel || 'Next photo',
    };
  } catch {
    return null;
  }
}

function galleryForCurrentPhoto() {
  const gallery = readGallery();
  if (!gallery) return null;
  const index = gallery.hrefs.findIndex((href) => new URL(href, location.href).pathname === location.pathname);
  return index < 0 ? null : { ...gallery, index };
}

function visualGalleryOrder(container: HTMLElement) {
  const columns: { left: number; items: { href: string; top: number; order: number }[] }[] = [];
  const anchors = [...container.querySelectorAll<HTMLAnchorElement>('a[data-gallery-photo]')];
  anchors.forEach((anchor, order) => {
    const rect = anchor.getBoundingClientRect();
    let column = columns.find((item) => Math.abs(item.left - rect.left) < 1);
    if (!column) {
      column = { left: rect.left, items: [] };
      columns.push(column);
    }
    column.items.push({ href: anchor.href, top: rect.top, order });
  });
  const rtl = getComputedStyle(container).direction === 'rtl';
  columns.sort((a, b) => (rtl ? b.left - a.left : a.left - b.left));
  columns.forEach((column) => column.items.sort((a, b) => a.top - b.top || a.order - b.order));
  const ordered: string[] = [];
  for (let row = 0; columns.some((column) => column.items[row]); row++) for (const column of columns) if (column.items[row]) ordered.push(column.items[row].href);
  return ordered;
}

document.addEventListener('click', (e) => {
  const target = e.target;
  if (!(target instanceof Element)) return;
  const anchor = target.closest<HTMLAnchorElement>('a[data-gallery-photo]');
  const container = anchor?.closest<HTMLElement>('[data-gallery]');
  if (!anchor || !container) return;
  const hrefs = visualGalleryOrder(container);
  try {
    if (hrefs.length < 2) {
      sessionStorage.removeItem(GALLERY_KEY);
      return;
    }
    sessionStorage.setItem(
      GALLERY_KEY,
      JSON.stringify({
        hrefs,
        returnTo: location.href,
        previousLabel: container.dataset.galleryPrevious,
        nextLabel: container.dataset.galleryNext,
      }),
    );
  } catch {
    // Gallery navigation is optional when browser storage is unavailable.
  }
});

const clearReturnedGallery = () => {
  if (readGallery()?.returnTo === location.href) sessionStorage.removeItem(GALLERY_KEY);
};
addEventListener('pageshow', clearReturnedGallery);
clearReturnedGallery();

export function openLightbox(src: string, alt = '', post?: SiPost) {
  const gallery = galleryForCurrentPhoto();
  const previousHref = gallery && gallery.index > 0 ? gallery.hrefs[gallery.index - 1] : '';
  const nextHref = gallery && gallery.index < gallery.hrefs.length - 1 ? gallery.hrefs[gallery.index + 1] : '';
  const box = document.createElement('dialog');
  // Only a close the visitor asked for leaves the photo's own address; the browser also closes dialogs while reloading
  let asked = false;
  const shut = () => ((asked = true), box.close());
  box.addEventListener('cancel', (e) => e.preventDefault());
  box.className = 'lightbox';
  box.setAttribute('aria-label', alt);
  const head = post?.querySelector('.post-head');
  box.innerHTML = `
    <header class="lb-bar lb-top">
      <button type="button" class="lb-btn lb-back" data-act="close">${ICONS.previous}<span data-ref="back-label"></span></button>
    </header>
    <div class="lb-stage" tabindex="-1" autofocus>
      <img draggable="false" alt="">
      <nav class="lb-nav"${gallery ? '' : ' hidden'}>
        <button type="button" class="lb-nav-btn" data-act="previous"${previousHref ? '' : ' disabled'}>${ICONS.previous}</button>
        <button type="button" class="lb-nav-btn" data-act="next"${nextHref ? '' : ' disabled'}>${ICONS.next}</button>
      </nav>
    </div>
    <footer class="lb-bar lb-bottom">
      <div class="lb-actions" ${post ? '' : 'hidden'}>
        <div class="lb-react">
          <button type="button" class="lb-pill" data-act="react" aria-pressed="false"><span data-ref="emoji">🤍</span><b class="tabular" data-ref="total">0</b></button>
          <button type="button" class="lb-btn" data-act="picker" aria-label="${post?.querySelector('[data-ref="open"]')?.getAttribute('aria-label') ?? ''}">${ICONS.smile}</button>
          <div class="lb-picker" hidden>${Object.entries(EMOJI)
            .map(([k, e]) => `<button type="button" data-kind="${k}">${e}</button>`)
            .join('')}</div>
        </div>
        <button type="button" class="lb-pill" data-act="comments">${ICONS.comment}<b class="tabular" data-ref="comments"></b></button>
        <button type="button" class="lb-btn" data-act="save" aria-pressed="false" aria-label="${post?.querySelector('[data-ref="save"]')?.getAttribute('aria-label') ?? ''}" hidden>${ICONS.save}</button>
        <a class="lb-btn" data-ref="edit" hidden>${ICONS.edit}</a>
      </div>
      <a class="lb-author" data-ref="author" hidden>
        <span class="lb-author-copy">
          <span class="lb-author-name"><b data-ref="author-name"></b><span class="lb-author-plan" data-ref="author-plan" hidden></span></span>
          <span data-ref="author-meta"></span>
        </span>
      </a>
      <div class="lb-zoom">
        <button type="button" class="lb-btn" data-act="out" aria-label="−">${ICONS.minus}</button>
        <span class="lb-level tabular" aria-live="polite">100%</span>
        <button type="button" class="lb-btn" data-act="in" aria-label="+">${ICONS.plus}</button>
      </div>
    </footer>
    <aside class="lb-panel" inert aria-label="${post?.querySelector('.post-actions a[href$="#comments"]')?.getAttribute('aria-label') ?? ''}">
      <header class="lb-panel-head"><b>${post?.querySelector('.post-actions a[href$="#comments"]')?.getAttribute('aria-label') ?? ''} <span class="lb-count" data-ref="panel-count"></span></b><button type="button" class="lb-btn" data-act="panel-close" aria-label="✕">${ICONS.close}</button></header>
      <div class="lb-panel-body"></div>
    </aside>
    <section class="lb-details" ${post ? '' : 'hidden'}></section>`;
  const appTop = document.querySelector<HTMLElement>('.app-top');
  if (appTop) {
    const nav = appTop.cloneNode(true) as HTMLElement;
    nav.classList.add('lb-app-top');
    const bell = nav.querySelector('si-bell');
    if (bell?.firstElementChild) bell.replaceWith(bell.firstElementChild.cloneNode(true));
    box.insertBefore(nav, box.firstElementChild);
    box.classList.add('with-app-top');
  }
  const $ = <T extends Element = HTMLElement>(sel: string) => box.querySelector<T>(sel)!;
  const img = $<HTMLImageElement>('.lb-stage img');
  const stage = $('.lb-stage');
  if (gallery) {
    $('[data-act="previous"]').setAttribute('aria-label', gallery.previousLabel);
    $('[data-act="next"]').setAttribute('aria-label', gallery.nextLabel);
  }
  img.src = src;
  img.alt = alt;
  const back = $<HTMLButtonElement>('[data-act="close"]');
  const backLabel = post?.getAttribute('back-label') ?? 'Back';
  back.setAttribute('aria-label', backLabel);
  back.title = backLabel;
  $('[data-ref="back-label"]').textContent = backLabel;
  // The owner gets an icon-only "manage" link next to the actions
  const editUrl = post?.getAttribute('edit-url') ?? '';
  if (editUrl) {
    const edit = $<HTMLAnchorElement>('[data-ref="edit"]');
    const editLabel = post?.getAttribute('edit-label') ?? backLabel;
    edit.href = editUrl;
    edit.hidden = false;
    edit.setAttribute('aria-label', editLabel);
    edit.title = editLabel;
  }
  const authorAvatar = head?.querySelector<HTMLElement>(':scope > a .avatar');
  const authorLink = head?.querySelector<HTMLAnchorElement>('.name-row a.name');
  if (authorAvatar && authorLink) {
    const author = $<HTMLAnchorElement>('[data-ref="author"]');
    author.hidden = false;
    author.href = authorLink.href;
    author.prepend(authorAvatar.cloneNode(true));
    $('[data-ref="author-name"]').textContent = authorLink.textContent?.trim() ?? '';
    $('[data-ref="author-meta"]').textContent = text(head!, '.post-head .meta');
    const plans: Record<string, { label: string; className: string }> = {
      FREE: { label: 'Free', className: 'lb-plan-free' },
      PLUS: { label: 'Plus', className: 'lb-plan-plus' },
      PRO: { label: 'Prime', className: 'lb-plan-prime' },
    };
    const accountPlan = plans[post?.getAttribute('author-plan') ?? ''];
    if (accountPlan) {
      const badge = $('[data-ref="author-plan"]');
      badge.textContent = accountPlan.label;
      badge.classList.add(accountPlan.className);
      badge.hidden = false;
    }
  }

  let scale = 1,
    x = 0,
    y = 0,
    pinch = 0,
    moved = false,
    onImage = false;
  const pointers = new Map<number, { x: number; y: number }>();

  const apply = () => {
    if (scale <= 1) [scale, x, y] = [1, 0, 0];
    img.style.transform = `translate(${x}px, ${y}px) scale(${scale})`;
    // Unzoomed, a swipe on the photo scrolls down to the details; zoomed, it pans the photo
    stage.style.touchAction = scale > 1 ? 'none' : 'pan-y';
    box.classList.toggle('zoomed', scale > 1);
    $('.lb-level').textContent = `${Math.round(scale * 100)}%`;
  };
  // Zooms keeping the given screen point in place
  const zoomAt = (next: number, cx: number, cy: number) => {
    next = Math.min(MAX, Math.max(1, next));
    const r = stage.getBoundingClientRect();
    const px = cx - r.left - r.width / 2,
      py = cy - r.top - r.height / 2;
    x = px - ((px - x) * next) / scale;
    y = py - ((py - y) * next) / scale;
    scale = next;
    apply();
  };
  const center = () => {
    const r = stage.getBoundingClientRect();
    return [r.left + r.width / 2, r.top + r.height / 2] as const;
  };
  const step = (dir: 1 | -1) => zoomAt(dir > 0 ? (STEPS.find((s) => s > scale + 0.01) ?? MAX) : ([...STEPS].reverse().find((s) => s < scale - 0.01) ?? 1), ...center());

  // The wheel scrolls the viewer; it zooms with Ctrl (trackpad pinch) or once the photo is already zoomed
  stage.addEventListener(
    'wheel',
    (e) => {
      if (!e.ctrlKey && scale <= 1) return;
      e.preventDefault();
      zoomAt(scale * (e.deltaY < 0 ? 1.2 : 1 / 1.2), e.clientX, e.clientY);
    },
    { passive: false },
  );
  stage.addEventListener('pointerdown', (e) => {
    if ((e.target as Element).closest('.lb-nav')) return;
    onImage = e.target === img;
    stage.setPointerCapture(e.pointerId);
    pointers.set(e.pointerId, { x: e.clientX, y: e.clientY });
    moved = false;
    if (pointers.size === 2) {
      const [a, b] = [...pointers.values()];
      pinch = Math.hypot(a.x - b.x, a.y - b.y);
    }
  });
  stage.addEventListener('pointermove', (e) => {
    const prev = pointers.get(e.pointerId);
    if (!prev) return;
    pointers.set(e.pointerId, { x: e.clientX, y: e.clientY });
    if (pointers.size === 2) {
      const [a, b] = [...pointers.values()];
      const d = Math.hypot(a.x - b.x, a.y - b.y);
      zoomAt((scale * d) / pinch, (a.x + b.x) / 2, (a.y + b.y) / 2);
      pinch = d;
      moved = true;
    } else if (scale > 1) {
      x += e.clientX - prev.x;
      y += e.clientY - prev.y;
      moved ||= Math.abs(e.clientX - prev.x) + Math.abs(e.clientY - prev.y) > 2;
      apply();
    }
  });
  const up = (e: PointerEvent) => {
    if (!pointers.has(e.pointerId)) return;
    pointers.delete(e.pointerId);
    if (e.type !== 'pointerup' || moved || pointers.size) return;
    // Pointer capture retargets the event, so the press target decides
    if (!onImage) return;
    zoomAt(scale > 1 ? 1 : 2.5, e.clientX, e.clientY);
  };
  stage.addEventListener('pointerup', up);
  stage.addEventListener('pointercancel', up);

  // Actions mirror the post on the page, so both stay in sync
  const picker = $('.lb-picker');
  const sync = () => {
    if (!post) return;
    const s = post.state;
    $('[data-act="react"]').setAttribute('aria-pressed', String(!!s.mine));
    $('[data-ref="emoji"]').textContent = s.emoji;
    $('[data-ref="total"]').textContent = String(s.total);
    $('[data-ref="comments"]').textContent = $('[data-ref="panel-count"]').textContent = text(post, '.post-actions a[href$="#comments"] .small') || '0';
    const save = $('[data-act="save"]');
    save.hidden = !s.canSave;
    save.setAttribute('aria-pressed', String(s.saved));
  };
  const navigateGallery = (href: string) => {
    if (!href) return;
    const target = new URL(href, location.href);
    target.searchParams.set('gallery-open', '1');
    location.replace(target.href);
  };
  post?.addEventListener('si-change', sync);
  sync();
  // A reaction changes who reacted: once it has settled, only that part below the photo is fetched again
  let reacted = post?.state.mine;
  let refresh = 0;
  const onReact = () => {
    if (!post || post.state.mine === reacted) return;
    reacted = post.state.mine;
    clearTimeout(refresh);
    refresh = window.setTimeout(() => void refreshReactors(), 900);
  };
  post?.addEventListener('si-change', onReact);

  box.addEventListener('click', (e) => {
    const t = (e.target as Element).closest<HTMLElement>('[data-act], [data-kind]');
    if (!t) return picker.contains(e.target as Node) || (picker.hidden = true);
    if (t.dataset.kind) {
      picker.hidden = true;
      return void post?.send(t.dataset.kind);
    }
    if (t.dataset.act !== 'picker') picker.hidden = true;
    switch (t.dataset.act) {
      case 'close':
        return shut();
      case 'in':
        return step(1);
      case 'out':
        return step(-1);
      case 'previous':
        return navigateGallery(previousHref);
      case 'next':
        return navigateGallery(nextHref);
      case 'picker':
        return void (picker.hidden = !picker.hidden);
      case 'react':
        return void post?.send(post.mine || 'love');
      case 'save':
        return void post?.save();
      case 'comments':
        return box.classList.contains('with-panel') ? closePanel() : openPanel();
      case 'panel-close':
        return closePanel();
    }
  });

  // Comments panel: read and write comments without leaving the viewer
  const panel = $('.lb-panel');
  const panelBody = $('.lb-panel-body');
  const photoId = post?.id.replace('post-', '');
  let written = '';
  const closePanel = () => {
    panel.inert = true;
    box.classList.remove('with-panel');
    $('[data-act="comments"]').setAttribute('aria-pressed', 'false');
  };
  async function openPanel() {
    panel.inert = false;
    box.classList.add('with-panel');
    $('[data-act="comments"]').setAttribute('aria-pressed', 'true');
    await loadComments();
    // On phones the keyboard would cover the sheet, so focus only on larger screens
    if (matchMedia('(min-width: 900px)').matches) panel.querySelector<HTMLTextAreaElement>('textarea')?.focus({ preventScroll: true });
  }
  async function loadComments(highlight = '') {
    const res = await fetch(`/api/photos/${photoId}/comments?lang=${document.documentElement.lang}`, { headers: { Accept: 'text/html' } });
    panelBody.innerHTML = await res.text();
    // Page ids would clash with the comments on the page itself
    panelBody.querySelectorAll('[id^="c-"]').forEach((el) => (((el as HTMLElement).dataset.cid = el.id.slice(2)), el.removeAttribute('id')));
    const list = panelBody.querySelector<HTMLElement>('.lb-comments-list')!;
    const target = highlight ? list.querySelector<HTMLElement>(`[data-cid="${highlight}"]`) : null;
    if (target && box.classList.contains('with-panel')) {
      target.classList.add('lb-new');
      target.scrollIntoView({ block: 'center' });
      setTimeout(() => target.classList.remove('lb-new'), 2500);
    } else list.scrollTop = list.scrollHeight;
    bindComposer();
  }

  // Below the photo: description, reactions, more photos, facts and the comments with their own form
  const details = $('.lb-details');
  async function loadDetails(highlight = '') {
    const res = await fetch(`/api/photos/${photoId}/details?lang=${document.documentElement.lang}`, { headers: { Accept: 'text/html' } });
    if (!res.ok) return;
    details.innerHTML = await res.text();
    details.querySelectorAll('[id^="c-"]').forEach((el) => (((el as HTMLElement).dataset.cid = el.id.slice(2)), el.removeAttribute('id')));
    const fresh = highlight ? details.querySelector<HTMLElement>(`[data-cid="${highlight}"]`) : null;
    if (fresh) {
      fresh.classList.add('lb-new');
      setTimeout(() => fresh.classList.remove('lb-new'), 2500);
    }
    bindDetails();
  }
  async function refreshReactors() {
    const res = await fetch(`/api/photos/${photoId}/details?lang=${document.documentElement.lang}`, { headers: { Accept: 'text/html' } });
    const now = details.querySelector('[data-reactors]');
    if (!res.ok || !now) return;
    const fresh = new DOMParser().parseFromString(await res.text(), 'text/html').querySelector('[data-reactors]');
    if (fresh) now.replaceWith(document.importNode(fresh, true));
  }
  function bindDetails() {
    const list = details.querySelector<HTMLElement>('.lbd-list')!;
    details.querySelector<HTMLSelectElement>('.lbd-sort')?.addEventListener('change', () => list.replaceChildren(...[...list.children].reverse()));
    const form = details.querySelector<HTMLFormElement>('form.lbd-form');
    if (!form) return;
    const area = form.querySelector('textarea')!;
    const parent = form.querySelector<HTMLInputElement>('input[name="parent"]')!;
    const chip = form.querySelector<HTMLElement>('.lbd-reply')!;
    const setReply = (id: string, name: string) => {
      parent.value = id;
      chip.hidden = !id;
      chip.querySelector('span')!.textContent = id ? area.dataset.reply!.replace('%name%', name) : '';
      area.focus();
    };
    chip.querySelector('button')!.addEventListener('click', () => setReply('', ''));
    details.querySelectorAll<HTMLAnchorElement>('a[href^="?reply="]').forEach((a) =>
      a.addEventListener('click', (e) => {
        e.preventDefault();
        const row = a.closest<HTMLElement>('.comment')!;
        setReply(row.dataset.cid!, row.querySelector('.bubble a')?.textContent?.trim() ?? '');
      }),
    );
    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      const button = form.querySelector('button.btn')!;
      const error = form.querySelector<HTMLElement>('.lbd-error')!;
      button.setAttribute('disabled', '');
      error.hidden = true;
      try {
        const d = await api<{ id: string; light: { balance: number } }>(form.dataset.url!, { body: { body: area.value, parent: parent.value } });
        written = d.id;
        bumpCount();
        document.querySelectorAll('[data-light-balance]').forEach((el) => (el.textContent = String(d.light.balance)));
        await Promise.all([loadDetails(d.id), loadComments()]);
      } catch (err) {
        error.textContent = (err as { data?: { error?: string } }).data?.error ?? (err as Error).message;
        error.hidden = false;
        button.removeAttribute('disabled');
      }
    });
  }
  function bindComposer() {
    const form = panelBody.querySelector<HTMLFormElement>('form.lb-compose');
    if (!form) return;
    const area = form.querySelector('textarea')!;
    const parent = form.querySelector<HTMLInputElement>('input[name="parent"]')!;
    const chip = form.querySelector<HTMLElement>('.lb-reply')!;
    const placeholder = area.placeholder;
    const setReply = (id: string, name: string) => {
      parent.value = id;
      chip.hidden = !id;
      chip.querySelector('[data-ref="reply-label"]')!.textContent = id ? area.dataset.reply!.replace('%name%', name) : '';
      area.placeholder = id ? chip.textContent!.trim() : placeholder;
      area.focus();
    };
    panelBody.querySelectorAll<HTMLAnchorElement>('a[href^="?reply="]').forEach((a) =>
      a.addEventListener('click', (e) => {
        e.preventDefault();
        const row = a.closest<HTMLElement>('.comment')!;
        setReply(row.dataset.cid!, row.querySelector('.bubble a')?.textContent?.trim() ?? '');
      }),
    );
    chip.querySelector('[data-ref="reply-cancel"]')!.addEventListener('click', () => setReply('', ''));
    const send = form.querySelector<HTMLButtonElement>('.lb-send')!;
    // The field grows with the text; Enter sends, Shift+Enter starts a new line
    const fit = () => {
      area.style.height = 'auto';
      area.style.height = `${Math.min(area.scrollHeight, 132)}px`;
      send.disabled = area.value.trim().length < 2;
    };
    area.addEventListener('input', fit);
    area.addEventListener('keydown', (e) => {
      if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) {
        e.preventDefault();
        if (!send.disabled) form.requestSubmit();
      }
    });
    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      const button = send;
      const error = form.querySelector<HTMLElement>('[data-ref="error"]')!;
      button.setAttribute('disabled', '');
      error.hidden = true;
      try {
        const d = await api<{ id: string; light: { gained: number; balance: number }; hint: string | null; flash: string | null }>(form.dataset.url!, {
          body: { body: area.value, parent: parent.value },
        });
        written = d.id;
        bumpCount();
        document.querySelectorAll('[data-light-balance]').forEach((el) => (el.textContent = String(d.light.balance)));
        await Promise.all([loadComments(d.id), loadDetails()]);
        const note = panelBody.querySelector<HTMLElement>('[data-ref="light"]');
        if (note) note.textContent = d.flash ?? d.hint ?? '';
      } catch (err) {
        error.textContent = (err as { data?: { error?: string } }).data?.error ?? (err as Error).message;
        error.hidden = false;
        button.removeAttribute('disabled');
      }
    });
  }
  // Keeps the comment counters of the viewer and the post in step
  const bumpCount = () => {
    const counter = post?.querySelector('.post-actions a[href$="#comments"] .small');
    if (counter) counter.textContent = String((Number(counter.textContent) || 0) + 1);
    sync();
  };

  box.addEventListener('keydown', (e) => {
    if ((e.target as HTMLElement).matches('textarea, input')) return;
    if (e.key === 'ArrowLeft' && previousHref) return void navigateGallery(previousHref);
    if (e.key === 'ArrowRight' && nextHref) return void navigateGallery(nextHref);
    if (e.key === '+' || e.key === '=') step(1);
    if (e.key === '-') step(-1);
  });
  // The view carries the photo's own address, so a reload or a shared link shows the same photo; Back closes it
  const address = post?.hasAttribute('open-view') ? null : post?.getAttribute('href');
  const onPop = () => box.close();
  if (address) {
    history.pushState({ lb: 1 }, '', address);
    addEventListener('popstate', onPop);
  }
  box.addEventListener('close', () => {
    removeEventListener('popstate', onPop);
    const leaving = !!address && history.state?.lb;
    if (leaving) history.back();
    post?.removeEventListener('si-change', sync);
    post?.removeEventListener('si-change', onReact);
    clearTimeout(refresh);
    box.remove();
    document.documentElement.classList.remove('lb-open');
    if (asked && gallery) {
      sessionStorage.removeItem(GALLERY_KEY);
      return void (history.length > 1 ? history.back() : location.assign(gallery.returnTo));
    }
    // A photo's own address has no page behind the view: closing goes back to where the visitor came from
    if (post?.hasAttribute('open-view')) {
      if (!asked) return;
      const home = `/${document.documentElement.lang}${document.querySelector('.app-top') ? '/app' : '/explore'}`;
      // Going back to another photo's own address would only open the next viewer
      const from = document.referrer.startsWith(location.origin) ? new URL(document.referrer).pathname : '';
      return void (from && !/\/p\/[^/]+$/.test(from) && history.length > 1 ? history.back() : location.assign(home));
    }
    // Show the page again on the comment just written
    if (written) {
      const show = () => ((location.hash = `c-${written}`), location.reload());
      if (leaving) addEventListener('popstate', show, { once: true });
      else show();
    }
  });
  document.body.append(box);
  document.documentElement.classList.add('lb-open');
  box.showModal();
  if (post) void Promise.all([loadComments(), loadDetails()]);
}

// Any other image marked with data-zoom opens the viewer too
document.addEventListener('click', (e) => {
  const img = (e.target as Element).closest<HTMLImageElement>('img[data-zoom]');
  if (img && !img.closest('si-post')) openLightbox(img.dataset.zoom!, img.alt);
});

function openRequestedGalleryPhoto() {
  if (new URLSearchParams(location.search).get('gallery-open') !== '1') return;
  const img = document.querySelector<HTMLImageElement>('img[data-zoom]');
  if (img && !img.closest('si-post')) openLightbox(img.dataset.zoom!, img.alt);
}

if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', openRequestedGalleryPhoto, { once: true });
else requestAnimationFrame(openRequestedGalleryPhoto);
