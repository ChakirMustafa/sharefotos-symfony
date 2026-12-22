import { api } from '../api.js';

type Result = {
  people: { name: string; username: string; pro: boolean; avatar: string; url: string }[];
  photos: { title: string; author: string; img: string; url: string }[];
};

const el = <K extends keyof HTMLElementTagNameMap>(tag: K, cls = '', text = '') => Object.assign(document.createElement(tag), { className: cls, textContent: text });

// Search in the header: live people and photo suggestions, Enter opens all results; on phones it unfolds from an icon
class SiSearch extends HTMLElement {
  private input!: HTMLInputElement;
  private pop = el('div', 'search-pop');
  private timer = 0;
  private seq = 0;

  connectedCallback() {
    this.input = this.querySelector('input')!;
    const toggle = this.querySelector<HTMLButtonElement>('.search-toggle')!;
    this.pop.hidden = true;
    this.pop.setAttribute('role', 'listbox');
    this.querySelector('form')!.append(this.pop);
    toggle.addEventListener('click', () => {
      const open = !this.classList.contains('open');
      this.classList.toggle('open', open);
      toggle.setAttribute('aria-expanded', String(open));
      if (open) this.input.focus();
      else this.close();
    });
    this.input.addEventListener('input', () => {
      clearTimeout(this.timer);
      this.timer = window.setTimeout(() => void this.find(), 180);
    });
    this.input.addEventListener('focus', () => this.pop.childElementCount && this.input.value.trim().length > 1 && (this.pop.hidden = false));
    this.addEventListener('keydown', (e) => this.keys(e));
    document.addEventListener('click', (e) => !this.contains(e.target as Node) && this.close());
  }

  private close() {
    this.pop.hidden = true;
    if (!this.input.value) {
      this.classList.remove('open');
      this.querySelector('.search-toggle')?.setAttribute('aria-expanded', 'false');
    }
  }

  private async find() {
    const q = this.input.value.trim();
    const n = ++this.seq;
    if (q.length < 2) return void (this.pop.hidden = true);
    const d = await api<Result>(`${this.getAttribute('api')}&q=${encodeURIComponent(q)}`, { method: 'GET' }).catch(() => null);
    // A slower answer to an earlier query must not replace newer results
    if (!d || n !== this.seq) return;
    this.render(d, q);
  }

  private render(d: Result, q: string) {
    const parts: HTMLElement[] = [];
    if (d.people.length) {
      parts.push(el('p', 'search-label', this.getAttribute('people')!));
      for (const p of d.people) {
        const a = Object.assign(el('a', 'search-item'), { href: p.url, innerHTML: p.avatar });
        const text = el('span', 'search-text');
        text.append(el('b', 'truncate', p.name), el('span', 'xs muted truncate', `@${p.username}`));
        a.append(text);
        parts.push(a);
      }
    }
    if (d.photos.length) {
      parts.push(el('p', 'search-label', this.getAttribute('photos')!));
      const grid = el('div', 'search-photos');
      for (const p of d.photos) {
        const a = Object.assign(el('a', 'search-photo'), { href: p.url, title: `${p.title} · ${p.author}` });
        a.append(Object.assign(el('img'), { src: p.img, alt: p.title, loading: 'lazy' }));
        grid.append(a);
      }
      parts.push(grid);
    }
    if (!parts.length) parts.push(el('p', 'search-none small muted', this.getAttribute('none')!));
    const all = Object.assign(el('a', 'search-all small', this.getAttribute('all')!.replace('%q%', q)), {
      href: `${this.querySelector('form')!.getAttribute('action')}?q=${encodeURIComponent(q)}`,
    });
    parts.push(all);
    this.pop.replaceChildren(...parts);
    this.pop.hidden = false;
  }

  // Arrow keys walk through the suggestions, Escape closes them
  private keys(e: KeyboardEvent) {
    if (e.key === 'Escape') {
      this.pop.hidden = true;
      this.input.focus();
      return;
    }
    if (e.key !== 'ArrowDown' && e.key !== 'ArrowUp') return;
    const links = [...this.pop.querySelectorAll<HTMLAnchorElement>('a')];
    if (this.pop.hidden || !links.length) return;
    e.preventDefault();
    const at = links.indexOf(document.activeElement as HTMLAnchorElement);
    links[(at + (e.key === 'ArrowDown' ? 1 : -1) + links.length) % links.length].focus();
  }
}

customElements.define('si-search', SiSearch);
