import './styles/app.css';
import { api } from './api.js';
import './lightbox.js';
import './components/post.js';
import './components/follow.js';
import './components/translate.js';
import './components/theme.js';
import './components/bell.js';
import './components/more.js';
import './components/hints.js';
import './components/vote.js';
import './components/voter.js';
import './components/lens.js';
import './components/series.js';
import './components/share.js';
import './components/map.js';
import './components/sort.js';
import './components/avatar-crop.js';
import './components/chat.js';
import './components/search.js';
import './components/tabs.js';
import './components/category.js';

// Image preview for <input type=file data-preview="#img">
document.addEventListener('change', (e) => {
  const input = e.target;
  if (!(input instanceof HTMLInputElement) || !input.dataset.preview) return;
  const img = document.querySelector<HTMLImageElement>(input.dataset.preview);
  if (!img) return;
  const file = input.files?.[0];
  const clear = input.form?.querySelector<HTMLButtonElement>('[data-clear-file]');
  const placeholder = input.dataset.placeholder ? document.querySelector<HTMLElement>(input.dataset.placeholder) : null;
  if (img.src.startsWith('blob:')) URL.revokeObjectURL(img.src);
  if (!file) {
    img.removeAttribute('src');
    img.hidden = true;
    if (placeholder) placeholder.hidden = false;
    if (clear) clear.hidden = true;
    return;
  }
  img.src = URL.createObjectURL(file);
  img.hidden = false;
  if (placeholder) placeholder.hidden = true;
  if (clear) clear.hidden = false;
});

document.addEventListener('click', (e) => {
  const button = (e.target as Element).closest<HTMLButtonElement>('[data-clear-file]');
  if (!button) return;
  const input = button.form?.querySelector<HTMLInputElement>('input[type="file"][data-preview]');
  if (!input) return;
  input.value = '';
  input.dispatchEvent(new Event('change', { bubbles: true }));
  input.focus();
});

document.addEventListener('change', (e) => {
  const select = e.target;
  if (select instanceof HTMLSelectElement && select.matches('[data-explore-category]')) select.form?.requestSubmit();
});

// Busy state for long submits: <form data-busy> + <button data-busy-text>
document.addEventListener('submit', (e) => {
  const form = e.target as HTMLFormElement;
  if (!form.hasAttribute('data-busy')) return;
  const b = form.querySelector<HTMLButtonElement>('button[data-busy-text]');
  if (!b) return;
  b.setAttribute('aria-busy', 'true');
  b.textContent = b.dataset.busyText!;
  setTimeout(() => (b.disabled = true), 0);
});

// Report dialog: opened by any [data-report-open] button, sent in the background so the visitor stays where they are
const reportBox = document.querySelector<HTMLDialogElement>('dialog.report-dialog');
if (reportBox) {
  const form = reportBox.querySelector<HTMLFormElement>('form')!;
  const error = reportBox.querySelector<HTMLElement>('[data-ref="error"]')!;
  const done = reportBox.querySelector<HTMLElement>('[data-ref="done"]')!;
  const title = reportBox.querySelector<HTMLElement>('#report-h')!;
  document.addEventListener('click', (e) => {
    const open = (e.target as Element).closest<HTMLElement>('[data-report-open]');
    if (open) {
      form.reset();
      form.hidden = false;
      error.hidden = true;
      done.hidden = true;
      form.photo.value = open.dataset.photo ?? '';
      form.comment.value = open.dataset.comment ?? '';
      title.querySelector('span')!.textContent = title.dataset[open.dataset.photo ? 'photoTitle' : 'commentTitle']!;
      reportBox.showModal();
    }
    if ((e.target as Element).closest('[data-report-cancel]') || e.target === reportBox) reportBox.close();
  });
  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    const data = new FormData(form);
    const button = form.querySelector<HTMLButtonElement>('button:not([type])')!;
    button.disabled = true;
    try {
      const r = await api<{ message: string }>('/api/report', { body: Object.fromEntries(['reason', 'note', 'photo', 'comment'].map((k) => [k, data.get(k)])) });
      reportBox.querySelector('[data-ref="done-text"]')!.textContent = r.message;
      form.hidden = true;
      done.hidden = false;
    } catch (err) {
      error.textContent = (err as Error).message;
      error.hidden = false;
    } finally {
      button.disabled = false;
    }
  });
}

// Live character count: <span data-count-for="field-id"> next to a field with maxlength
for (const out of document.querySelectorAll<HTMLElement>('[data-count-for]')) {
  const field = document.getElementById(out.dataset.countFor!) as HTMLTextAreaElement | null;
  if (!field) continue;
  const update = () => (out.textContent = `${field.value.length} / ${field.maxLength}`);
  field.addEventListener('input', update);
  update();
}

// A link to #id of a <details> opens it, e.g. "#delete"
const target = location.hash && document.getElementById(location.hash.slice(1));
if (target instanceof HTMLDetailsElement) target.open = true;

// Small dropdown menus close when clicking elsewhere or pressing Escape
document.addEventListener('click', (e) => {
  for (const d of document.querySelectorAll<HTMLDetailsElement>('details.menu[open]')) if (!d.contains(e.target as Node)) d.open = false;
});
document.addEventListener('keydown', (e) => {
  if (e.key !== 'Escape') return;
  for (const d of document.querySelectorAll<HTMLDetailsElement>('details.menu[open]')) {
    d.open = false;
    d.querySelector('summary')?.focus();
  }
});
import './components/support.js';
