import { api, ref } from '../api.js';

// Translates user content into the UI language (server-side cache)
class SiTranslate extends HTMLElement {
  private original: string | null = null;
  private cache: { text: string } | null = null;
  private translated = false;

  connectedCallback() {
    ref(this, 'button')!.addEventListener('click', () => this.toggle());
  }

  private async toggle() {
    const text = ref(this, 'text')!;
    const button = ref<HTMLButtonElement>(this, 'button')!;
    if (this.translated) {
      text.textContent = this.original;
      this.translated = false;
      button.textContent = this.getAttribute('show');
      return;
    }
    this.original ??= text.textContent;
    button.textContent = this.getAttribute('loading');
    try {
      this.cache ??= await api(this.getAttribute('url')!, { method: 'GET' });
      text.textContent = this.cache!.text;
      this.translated = true;
      button.textContent = this.getAttribute('original');
    } catch (e) {
      button.textContent = (e as { data?: { error?: string } }).data?.error || this.getAttribute('show');
      button.disabled = true;
    }
  }
}
customElements.define('si-translate', SiTranslate);
