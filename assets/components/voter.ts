import { api, ref } from '../api.js';

type Item = {
  id: string;
  title: string;
  author: string;
  genre: string;
  votesLabel: string;
  img: string;
  photoUrl: string;
  authorUrl: string;
  voteUrl: string;
  commentUrl: string;
  ready?: Promise<void>;
};
const ANIM_MS = 170;
const SWIPE_PX = 90;

// Continuous vote mode: one photo at a time, votes are sent in the background and the next (preloaded) photo appears at once
class SiVoter extends HTMLElement {
  private queue: Item[] = [];
  private seen = new Set<string>();
  private current: Item | null = null;
  private exhausted = false;
  private loading: Promise<void> | null = null;
  private busy = false;
  private count = 0;
  private remaining = 0;
  private lastVoted: Item | null = null;
  private drag: { x: number; id: number } | null = null;
  private toastTimer = 0;
  private i18n: Record<string, string> = {};

  connectedCallback() {
    this.remaining = Number(this.getAttribute('remaining'));
    this.i18n = JSON.parse(this.getAttribute('i18n')!);
    ref(this, 'skip')!.addEventListener('click', () => this.skip());
    ref(this, 'vote')?.addEventListener('click', () => this.vote());
    ref(this, 'undo')!.addEventListener('click', () => this.undo());
    window.addEventListener('keydown', this.key);
    const field = ref<HTMLTextAreaElement>(this, 'comment')!;
    const send = ref<HTMLButtonElement>(this, 'send')!;
    field.addEventListener('input', () => {
      send.disabled = field.value.trim().length < 2;
      field.style.height = 'auto';
      field.style.height = `${field.scrollHeight}px`;
    });
    // Enter sends, Shift+Enter starts a new line
    field.addEventListener('keydown', (e) => e.key === 'Enter' && !e.shiftKey && (e.preventDefault(), ref<HTMLFormElement>(this, 'say')!.requestSubmit()));
    ref(this, 'say')!.addEventListener('submit', (e) => {
      e.preventDefault();
      const item = this.current;
      if (item) void this.comment(item).then((ok) => (ok ? this.loadComments(item) : undefined));
    });
    const card = ref(this, 'card')!;
    card.addEventListener('pointerdown', (e) => this.dragStart(e));
    card.addEventListener('pointermove', (e) => this.dragMove(e));
    card.addEventListener('pointerup', (e) => this.dragEnd(e));
    card.addEventListener('pointercancel', () => this.resetDrag());
    this.fill().then(() => this.show());
  }

  disconnectedCallback() {
    window.removeEventListener('keydown', this.key);
  }

  private get canVote() {
    return this.getAttribute('can-vote') === 'true';
  }

  private fill(): Promise<void> {
    if (this.exhausted) return Promise.resolve();
    if (this.loading) return this.loading;
    const ids = [...this.seen, ...this.queue.map((i) => i.id), this.current?.id].filter(Boolean) as string[];
    const url = new URL(this.getAttribute('queue-url')!, location.origin);
    url.searchParams.set('limit', '8');
    url.searchParams.set('exclude', ids.join(','));
    const start = this.getAttribute('start');
    if (start && !this.seen.size && !this.current) url.searchParams.set('first', start);
    this.loading = api<{ items: Item[]; remaining: number }>(url.pathname + url.search, { method: 'GET' })
      .then((d) => {
        const fresh = d.items.filter((i) => !ids.includes(i.id));
        if (!fresh.length) this.exhausted = true;
        for (const i of fresh) {
          const img = new Image();
          img.src = i.img;
          i.ready = img.decode().catch(() => {});
        }
        this.queue.push(...fresh);
        this.setRemaining(d.remaining);
      })
      .catch(() => this.flash(this.i18n.error))
      .finally(() => (this.loading = null));
    return this.loading;
  }

  private async show(): Promise<void> {
    this.current = this.queue.shift() ?? null;
    const card = ref(this, 'card')!;
    if (!this.current) {
      if (!this.exhausted) {
        await this.fill();
        if (this.queue.length) return this.show();
      }
      for (const n of ['card', 'actions', 'loading', 'talk']) ref(this, n)!.hidden = true;
      ref(this, 'done')!.hidden = false;
      return;
    }
    const c = this.current;
    await c.ready;
    const img = ref<HTMLImageElement>(this, 'img')!;
    img.src = c.img;
    img.alt = c.title;
    const title = ref<HTMLAnchorElement>(this, 'title')!;
    title.textContent = c.title;
    title.href = c.photoUrl;
    const author = ref<HTMLAnchorElement>(this, 'author')!;
    author.textContent = c.author;
    author.href = c.authorUrl;
    ref(this, 'genre')!.textContent = c.genre;
    ref(this, 'votes')!.textContent = c.votesLabel;
    ref(this, 'loading')!.hidden = true;
    ref(this, 'done')!.hidden = true;
    card.hidden = false;
    ref(this, 'actions')!.hidden = false;
    card.style.transform = '';
    card.classList.remove('out-vote', 'out-skip', 'drag-vote', 'drag-skip');
    card.classList.add('in');
    requestAnimationFrame(() => requestAnimationFrame(() => card.classList.remove('in')));
    void this.loadComments(c);
    if (this.queue.length < 3) this.fill();
  }

  // What others already wrote about the photo; the same comments appear in the photo view
  private async loadComments(item: Item) {
    const res = await fetch(item.commentUrl, { headers: { Accept: 'text/html' } }).catch(() => null);
    if (!res?.ok || item !== this.current) return;
    const doc = new DOMParser().parseFromString(await res.text(), 'text/html');
    const list = doc.querySelector('.lb-comments-list');
    if (!list || item !== this.current) return;
    list.querySelectorAll('[id^="c-"]').forEach((el) => el.removeAttribute('id'));
    ref(this, 'comment-count')!.textContent = String(list.querySelectorAll('.comment').length || '');
    ref(this, 'comments')!.replaceChildren(document.importNode(list, true));
    ref(this, 'talk')!.hidden = false;
  }

  private async advance(direction: 'vote' | 'skip') {
    if (!this.current || this.busy) return;
    this.busy = true;
    this.seen.add(this.current.id);
    ref(this, 'card')!.classList.add(direction === 'vote' ? 'out-vote' : 'out-skip');
    await new Promise((r) => setTimeout(r, ANIM_MS));
    await this.show();
    this.busy = false;
  }

  // An optional comment goes with the answer; if it fails the photo stays so the text is not lost
  private async comment(item: Item) {
    const field = ref<HTMLTextAreaElement>(this, 'comment')!;
    const body = field.value.trim();
    if (!body) return true;
    const actions = ref(this, 'actions')!;
    this.busy = true;
    actions.setAttribute('aria-busy', 'true');
    try {
      await api(item.commentUrl, { body: { body } });
      field.value = '';
      field.style.height = '';
      ref<HTMLButtonElement>(this, 'send')!.disabled = true;
      return true;
    } catch (e) {
      this.flash((e as { data?: { error?: string } }).data?.error || this.i18n.error);
      return false;
    } finally {
      this.busy = false;
      actions.removeAttribute('aria-busy');
    }
  }

  private async vote() {
    if (!this.canVote) return void (location.href = this.getAttribute('pricing-url')!);
    const item = this.current;
    if (!item || this.busy || !(await this.comment(item))) return;
    this.setCount(1);
    this.setRemaining(this.remaining - 1);
    api(item.voteUrl, { body: { vote: true } }).catch((e) => {
      if (e.data?.code === 'duplicate') return;
      this.setCount(-1);
      this.setRemaining(this.remaining + 1);
      this.flash(e.data?.error || this.i18n.error);
    });
    this.lastVoted = item;
    this.flash(this.i18n.voted, true);
    this.advance('vote');
  }

  private async skip() {
    if (!this.current || this.busy || !(await this.comment(this.current))) return;
    this.lastVoted = null;
    this.advance('skip');
  }

  private async undo() {
    const item = this.lastVoted;
    if (!item) return;
    this.lastVoted = null;
    ref(this, 'undo')!.hidden = true;
    while (this.busy) await new Promise((r) => setTimeout(r, 20));
    try {
      await api(item.voteUrl, { body: { vote: false } });
      this.setCount(-1);
      this.setRemaining(this.remaining + 1);
      this.seen.delete(item.id);
      if (this.current) this.queue.unshift(this.current);
      this.queue.unshift(item);
      this.flash(this.i18n.undone);
      await this.show();
    } catch (e) {
      this.flash((e as { data?: { error?: string } }).data?.error || this.i18n.error);
    }
  }

  private key = (e: KeyboardEvent) => {
    if (e.defaultPrevented || e.altKey || e.ctrlKey || e.metaKey || ['INPUT', 'TEXTAREA', 'SELECT'].includes((e.target as HTMLElement).tagName)) return;
    if (e.key === 'ArrowRight') {
      e.preventDefault();
      void this.skip();
    } else if (e.key === 'ArrowUp' || e.key.toLowerCase() === 'v') {
      e.preventDefault();
      void this.vote();
    }
  };

  private dragStart(e: PointerEvent) {
    if (e.pointerType === 'mouse' || this.busy) return;
    this.drag = { x: e.clientX, id: e.pointerId };
    ref(this, 'card')!.setPointerCapture(e.pointerId);
  }

  private dragMove(e: PointerEvent) {
    if (!this.drag || e.pointerId !== this.drag.id) return;
    const dx = e.clientX - this.drag.x;
    const card = ref(this, 'card')!;
    card.style.transform = `translateX(${dx}px) rotate(${dx / 30}deg)`;
    card.classList.toggle('drag-vote', dx > SWIPE_PX / 2 && this.canVote);
    card.classList.toggle('drag-skip', dx < -SWIPE_PX / 2);
  }

  private dragEnd(e: PointerEvent) {
    if (!this.drag) return;
    const dx = e.clientX - this.drag.x;
    this.resetDrag();
    if (dx > SWIPE_PX && this.canVote) void this.vote();
    else if (dx < -SWIPE_PX) void this.skip();
  }

  private resetDrag() {
    this.drag = null;
    const card = ref(this, 'card')!;
    card.style.transform = '';
    card.classList.remove('drag-vote', 'drag-skip');
  }

  private setCount(delta: number) {
    this.count = Math.max(0, this.count + delta);
    ref(this, 'session')!.textContent = String(this.count);
  }

  private setRemaining(n: number) {
    this.remaining = Math.max(0, n);
    ref(this, 'remaining')!.textContent = String(this.remaining);
  }

  private flash(text: string, withUndo = false) {
    ref(this, 'toast-text')!.textContent = text;
    ref(this, 'undo')!.hidden = !withUndo;
    ref(this, 'toast')!.hidden = false;
    clearTimeout(this.toastTimer);
    this.toastTimer = window.setTimeout(() => {
      ref(this, 'toast')!.hidden = true;
      this.lastVoted = null;
    }, 4000);
  }
}
customElements.define('si-voter', SiVoter);
