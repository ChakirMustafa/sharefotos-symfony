import { ref } from '../api.js';

// Click on the own avatar: a dialog to pick a picture and pan and zoom it inside the circle
class SiAvatarCrop extends HTMLElement {
  private img!: HTMLImageElement;
  private stage!: HTMLElement;
  private dialog!: HTMLDialogElement;
  private zoomInput!: HTMLInputElement;
  private scale = 1;
  private base = 1;
  private x = 0;
  private y = 0;
  private url = '';

  connectedCallback() {
    this.img = ref<HTMLImageElement>(this, 'img')!;
    this.stage = ref(this, 'stage')!;
    this.dialog = ref<HTMLDialogElement>(this, 'dialog')!;
    this.zoomInput = ref<HTMLInputElement>(this, 'zoom')!;
    for (const b of this.querySelectorAll('[data-open]')) b.addEventListener('click', () => this.dialog.showModal());
    for (const r of ['close', 'cancel']) ref(this, r)!.addEventListener('click', () => this.dialog.close());
    this.dialog.addEventListener('close', () => this.reset());
    this.dialog.addEventListener('click', (e) => e.target === this.dialog && this.dialog.close());
    ref<HTMLInputElement>(this, 'file')!.addEventListener('change', (e) => this.load((e.target as HTMLInputElement).files?.[0]));
    this.img.addEventListener('load', () => this.fit());
    this.zoomInput.addEventListener('input', () => this.zoom(Number(this.zoomInput.value)));
    this.stage.addEventListener(
      'wheel',
      (e) => {
        e.preventDefault();
        this.zoomInput.value = String(Math.min(5, Math.max(1, Number(this.zoomInput.value) * (e.deltaY < 0 ? 1.08 : 1 / 1.08))));
        this.zoom(Number(this.zoomInput.value));
      },
      { passive: false },
    );
    let drag: { x: number; y: number } | null = null;
    this.stage.addEventListener('pointerdown', (e) => {
      drag = { x: e.clientX - this.x, y: e.clientY - this.y };
      this.stage.setPointerCapture(e.pointerId);
    });
    this.stage.addEventListener('pointermove', (e) => drag && this.move(e.clientX - drag.x, e.clientY - drag.y));
    this.stage.addEventListener('pointerup', () => (drag = null));
    this.stage.addEventListener('keydown', (e) => {
      const d = { ArrowLeft: [10, 0], ArrowRight: [-10, 0], ArrowUp: [0, 10], ArrowDown: [0, -10] }[e.key];
      if (!d) return;
      e.preventDefault();
      this.move(this.x + d[0], this.y + d[1]);
    });
  }

  private load(file?: File) {
    if (!file) return;
    URL.revokeObjectURL(this.url);
    this.url = URL.createObjectURL(file);
    this.img.src = this.url;
    this.state(true);
  }

  // The picture starts covering the circle, centred
  private fit() {
    const box = this.stage.clientWidth;
    this.base = box / Math.min(this.img.naturalWidth, this.img.naturalHeight);
    this.scale = this.base;
    this.zoomInput.value = '1';
    this.move((box - this.img.naturalWidth * this.scale) / 2, (box - this.img.naturalHeight * this.scale) / 2);
  }

  // Zooms around the centre of the circle
  private zoom(z: number) {
    const half = this.stage.clientWidth / 2;
    const cx = (half - this.x) / this.scale;
    const cy = (half - this.y) / this.scale;
    this.scale = this.base * z;
    this.move(half - cx * this.scale, half - cy * this.scale);
  }

  // Keeps the circle always filled, then updates the crop fields
  private move(x: number, y: number) {
    const box = this.stage.clientWidth;
    const w = this.img.naturalWidth * this.scale;
    const h = this.img.naturalHeight * this.scale;
    this.x = Math.min(0, Math.max(box - w, x));
    this.y = Math.min(0, Math.max(box - h, y));
    this.img.style.width = `${w}px`;
    this.img.style.transform = `translate(${this.x}px, ${this.y}px)`;
    const crop = { x: -this.x / this.scale, y: -this.y / this.scale, size: box / this.scale };
    ref<HTMLInputElement>(this, 'cx')!.value = crop.x.toFixed(1);
    ref<HTMLInputElement>(this, 'cy')!.value = crop.y.toFixed(1);
    ref<HTMLInputElement>(this, 'cs')!.value = crop.size.toFixed(1);
  }

  private reset() {
    ref<HTMLInputElement>(this, 'file')!.value = '';
    for (const r of ['cx', 'cy', 'cs']) ref<HTMLInputElement>(this, r)!.value = '';
    this.state(false);
  }

  // Picking shows the drop area; editing shows the circle, zoom and "other picture"
  private state(editing: boolean) {
    ref(this, 'pick')!.hidden = editing;
    ref(this, 'editor')!.hidden = !editing;
    ref(this, 'other')!.hidden = !editing;
    const remove = ref(this, 'remove');
    if (remove) remove.hidden = editing;
    ref<HTMLButtonElement>(this, 'save')!.disabled = !editing;
  }
}
customElements.define('si-avatar-crop', SiAvatarCrop);
