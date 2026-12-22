import { ref } from '../api.js';

const MAX_SIDE = 2000;

// Series upload: each photo is resized in the browser and sent alone, three at a time
class SiSeries extends HTMLElement {
  connectedCallback() {
    ref<HTMLInputElement>(this, 'input')!.addEventListener('change', () => this.upload());
  }

  private async upload() {
    const input = ref<HTMLInputElement>(this, 'input')!;
    const status = ref(this, 'status')!;
    const files = [...(input.files ?? [])].slice(0, Math.max(0, Number(this.getAttribute('max'))));
    if (!files.length) return void (status.textContent = this.getAttribute('error'));
    const token = document.querySelector<HTMLMetaElement>('meta[name="api-token"]')?.content ?? '';
    let done = 0,
      failed = 0;
    input.disabled = true;
    const cull = ref<HTMLButtonElement>(this, 'cull');
    if (cull) cull.disabled = true;
    const report = () => (status.textContent = `${done + failed} / ${files.length}${failed ? ` · ${failed} ✗` : ''}`);
    report();
    const queue = [...files];
    const worker = async () => {
      for (let file = queue.shift(); file; file = queue.shift()) {
        const cell = Object.assign(document.createElement('span'), { className: 'is-loading' });
        cell.append(Object.assign(document.createElement('img'), { className: 'ph r-1', alt: '', src: URL.createObjectURL(file) }));
        ref(this, 'grid')!.append(cell);
        try {
          const form = new FormData();
          form.append('file', await shrink(file), `${file.name.replace(/\.\w+$/, '')}.jpg`);
          const res = await fetch(this.getAttribute('url')!, { method: 'POST', headers: { 'X-CSRF-Token': token, Accept: 'application/json' }, body: form });
          if (!res.ok) throw new Error((await res.json().catch(() => ({}))).error || String(res.status));
          done++;
          cell.className = '';
        } catch (e) {
          failed++;
          cell.className = 'is-failed';
          cell.title = (e as Error).message;
        }
        report();
      }
    };
    await Promise.all([worker(), worker(), worker()]);
    location.reload();
  }
}

async function shrink(file: File): Promise<Blob> {
  const bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' });
  const scale = Math.min(1, MAX_SIDE / Math.max(bitmap.width, bitmap.height));
  const canvas = Object.assign(document.createElement('canvas'), { width: Math.round(bitmap.width * scale), height: Math.round(bitmap.height * scale) });
  canvas.getContext('2d')!.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
  bitmap.close();
  return new Promise((resolve, reject) => canvas.toBlob((b) => (b ? resolve(b) : reject(new Error('encode'))), 'image/jpeg', 0.88));
}
customElements.define('si-series', SiSeries);
