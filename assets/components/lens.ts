import { ref } from '../api.js';

type Crop = { x: number; y: number; w: number; h: number } | null;
type Edit = { exposure: number; contrast: number; saturation: number } | null;

// Previews the coach's crop and global edit on the photo with CSS only; the file is never changed
class SiLens extends HTMLElement {
  private hint = '';

  connectedCallback() {
    this.hint = ref(this, 'caption')?.textContent ?? '';
    this.querySelectorAll<HTMLButtonElement>('[data-mode]').forEach((b) => b.addEventListener('click', () => this.show(b)));
    ref(this, 'grid-btn')?.addEventListener('click', () => {
      const grid = ref(this, 'grid')!;
      grid.hidden = !grid.hidden;
      ref(this, 'grid-btn')!.setAttribute('aria-pressed', String(!grid.hidden));
    });
  }

  private show(button: HTMLButtonElement) {
    const mode = button.dataset.mode!;
    this.querySelectorAll('[data-mode]').forEach((b) => b.setAttribute('aria-pressed', String(b === button)));
    const cropped = mode === 'crop' || mode === 'both';
    const edited = mode === 'edit' || mode === 'both';
    const c = JSON.parse(this.getAttribute('crop') ?? 'null') as Crop;
    const e = JSON.parse(this.getAttribute('edit') ?? 'null') as Edit;
    const img = ref<HTMLImageElement>(this, 'img')!;
    const view = ref(this, 'view')!;
    if (cropped && c) {
      view.style.aspectRatio = String((img.naturalWidth * c.w) / (img.naturalHeight * c.h) || c.w / c.h);
      view.classList.add('is-cropped');
      Object.assign(img.style, { width: `${100 / c.w}%`, height: `${100 / c.h}%`, left: `${(-c.x / c.w) * 100}%`, top: `${(-c.y / c.h) * 100}%` });
    } else {
      view.style.aspectRatio = '';
      view.classList.remove('is-cropped');
      Object.assign(img.style, { width: '', height: '', left: '', top: '' });
    }
    img.style.filter =
      edited && e ? `brightness(${(2 ** (e.exposure * 0.6)).toFixed(3)}) contrast(${(1 + e.contrast / 100).toFixed(2)}) saturate(${(1 + e.saturation / 100).toFixed(2)})` : '';
    const caption = ref(this, 'caption');
    if (caption) {
      const parts = [cropped ? caption.dataset.crop : '', edited ? caption.dataset.edit : ''].filter(Boolean);
      caption.textContent = parts.length ? parts.join(' — ') : this.hint;
    }
  }
}
customElements.define('si-lens', SiLens);
