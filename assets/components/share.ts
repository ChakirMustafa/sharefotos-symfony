import { ref } from '../api.js';

// Native share sheet with a copy-link fallback
class SiShare extends HTMLElement {
  connectedCallback() {
    this.querySelector('button')!.addEventListener('click', () => this.share());
  }

  private async share() {
    const url = this.getAttribute('url')!;
    if (navigator.share) {
      try {
        return await navigator.share({ url, title: this.getAttribute('title') ?? '' });
      } catch (e) {
        if ((e as Error).name === 'AbortError') return;
      }
    }
    try {
      await navigator.clipboard.writeText(url);
      ref(this, 'label')!.textContent = this.getAttribute('copied');
    } catch {
      prompt('', url);
    }
  }
}
customElements.define('si-share', SiShare);
