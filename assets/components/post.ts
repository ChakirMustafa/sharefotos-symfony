import { api, ref } from '../api.js';
import { openLightbox } from '../lightbox.js';

const EMOJI: Record<string, string> = { love: '❤️', fire: '🔥', light: '✨', compo: '📐', wow: '🤯' };

// Feed post: double tap = love, button = toggle, long press or "+" = picker, bookmark; emits si-change for the lightbox
export class SiPost extends HTMLElement {
  private timer = 0;
  private pressed = false;
  private outside = (e: Event) => !this.contains(e.target as Node) && this.closePicker();

  connectedCallback() {
    const button = ref(this, 'button')!;
    // Single tap opens the photo (page or lightbox), double tap loves it
    let tap = 0;
    ref(this, 'media')?.addEventListener('click', (e) => {
      if ((e.target as Element).closest('a')) return;
      if (tap) {
        clearTimeout(tap);
        tap = 0;
        e.preventDefault();
        this.pop('❤️');
        if (!this.mine) this.send('love');
        return;
      }
      tap = window.setTimeout(() => {
        tap = 0;
        const zoom = this.querySelector<HTMLImageElement>('[data-ref="media"] img[data-zoom]');
        if (zoom) openLightbox(zoom.dataset.zoom!, zoom.alt, this);
        else location.href = this.getAttribute('href')!;
      }, 260);
    });
    button.addEventListener('click', () => (this.pressed ? (this.pressed = false) : this.send(this.mine || 'love')));
    button.addEventListener('pointerdown', () => (this.timer = window.setTimeout(() => ((this.pressed = true), this.openPicker()), 420)));
    for (const ev of ['pointerup', 'pointerleave']) button.addEventListener(ev, () => clearTimeout(this.timer));
    button.addEventListener('contextmenu', (e) => e.preventDefault());
    ref(this, 'open')?.addEventListener('click', (e) => (e.preventDefault(), this.openPicker()));
    ref(this, 'picker')
      ?.querySelectorAll<HTMLButtonElement>('[data-kind]')
      .forEach((b) =>
        b.addEventListener('click', () => {
          this.closePicker();
          this.pop(b.textContent!.trim());
          this.send(b.dataset.kind!);
        }),
      );
    ref(this, 'save')?.addEventListener('click', () => this.save());
    // The photo's own address shows it straight in the viewer
    const zoom = this.querySelector<HTMLImageElement>('[data-ref="media"] img[data-zoom]');
    if (this.hasAttribute('open-view') && zoom) {
      openLightbox(zoom.dataset.zoom!, zoom.alt, this);
      // Coming back through the browser history shows the viewer again, never the bare page behind it
      addEventListener('pageshow', (e) => e.persisted && !document.querySelector('dialog[open]') && openLightbox(zoom.dataset.zoom!, zoom.alt, this));
    }
  }

  disconnectedCallback() {
    this.closePicker();
  }

  get mine() {
    return this.getAttribute('mine') ?? '';
  }

  private openPicker() {
    ref(this, 'picker')!.hidden = false;
    document.addEventListener('click', this.outside, { capture: true });
  }

  private closePicker() {
    const p = ref(this, 'picker');
    if (p) p.hidden = true;
    document.removeEventListener('click', this.outside, { capture: true });
  }

  async send(kind: string) {
    const before = { mine: this.mine, total: Number(ref(this, 'total')!.textContent) || 0 };
    const removing = this.mine === kind;
    this.render(removing ? '' : kind, before.total + (removing ? -1 : this.mine ? 0 : 1));
    try {
      const d = await api<{ mine: string | null; total: number; top: string[]; light?: { gained: number; balance: number; streak: number } }>(this.getAttribute('url')!, {
        body: { kind },
      });
      this.render(d.mine ?? '', d.total, d.top);
      if (d.light) this.light(d.light);
    } catch (e) {
      if ((e as Error).message !== 'login') this.render(before.mine, before.total);
    }
  }

  private light({ gained, balance, streak }: { gained: number; balance: number; streak: number }) {
    document.querySelectorAll('[data-light-balance]').forEach((el) => (el.textContent = String(balance)));
    document.querySelectorAll('[data-light-streak]').forEach((el) => (el.textContent = String(streak)));
    if (!gained) return;
    const tag = Object.assign(document.createElement('span'), { className: 'light-pop', textContent: `+${gained} ✦` });
    tag.setAttribute('aria-hidden', 'true');
    ref(this, 'button')!.after(tag);
    setTimeout(() => tag.remove(), 1200);
  }

  private render(mine: string, total: number, top?: string[]) {
    this.setAttribute('mine', mine);
    ref(this, 'button')!.setAttribute('aria-pressed', String(!!mine));
    ref(this, 'emoji')!.textContent = mine ? EMOJI[mine] : '🤍';
    ref(this, 'total')!.textContent = String(total);
    const t = ref(this, 'top');
    if (top && t) t.textContent = top.join('');
    this.dispatchEvent(new Event('si-change'));
  }

  get state() {
    return {
      mine: this.mine,
      emoji: this.mine ? EMOJI[this.mine] : '🤍',
      total: Number(ref(this, 'total')!.textContent) || 0,
      saved: ref(this, 'save')?.getAttribute('aria-pressed') === 'true',
      canSave: !!ref(this, 'save'),
    };
  }

  private pop(emoji: string) {
    const b = ref(this, 'burst');
    if (!b) return;
    b.textContent = emoji;
    b.classList.remove('go');
    void b.offsetWidth;
    b.classList.add('go');
  }

  async save() {
    const btn = ref(this, 'save')!;
    const was = btn.getAttribute('aria-pressed') === 'true';
    btn.setAttribute('aria-pressed', String(!was));
    this.dispatchEvent(new Event('si-change'));
    try {
      btn.setAttribute('aria-pressed', String((await api<{ saved: boolean }>(this.getAttribute('save-url')!)).saved));
    } catch {
      btn.setAttribute('aria-pressed', String(was));
    }
    this.dispatchEvent(new Event('si-change'));
  }
}
customElements.define('si-post', SiPost);
