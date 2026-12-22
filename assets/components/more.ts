// Infinite scroll: loads the next HTML fragment when visible and replaces itself
class SiMore extends HTMLElement {
  private io = new IntersectionObserver((e) => e[0].isIntersecting && this.load(), { rootMargin: '600px' });

  connectedCallback() {
    this.io.observe(this);
  }

  disconnectedCallback() {
    this.io.disconnect();
  }

  private async load() {
    this.io.disconnect();
    const res = await fetch(this.getAttribute('src')!, { headers: { Accept: 'text/html' } });
    if (!res.ok) return this.remove();
    this.outerHTML = await res.text();
  }
}
customElements.define('si-more', SiMore);
