import { api, ref } from '../api.js';

// "What to look at?": the coach suggests questions, the person writes the critique
class SiHints extends HTMLElement {
  connectedCallback() {
    ref(this, 'button')!.addEventListener('click', () => this.run());
  }

  private async run() {
    const button = ref<HTMLButtonElement>(this, 'button')!;
    const list = ref(this, 'list')!;
    const error = ref(this, 'error')!;
    const label = button.textContent;
    button.disabled = true;
    button.textContent = this.getAttribute('busy');
    error.hidden = true;
    try {
      const d = await api<{ hints: string[] }>(this.getAttribute('url')!);
      list.replaceChildren(...d.hints.map((h) => Object.assign(document.createElement('li'), { textContent: h })));
      list.hidden = false;
      button.hidden = true;
    } catch (e) {
      error.textContent = (e as { data?: { error?: string } }).data?.error || (e as Error).message;
      error.hidden = false;
    } finally {
      button.disabled = false;
      button.textContent = label;
    }
  }
}
customElements.define('si-hints', SiHints);
