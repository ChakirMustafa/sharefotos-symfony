// Live unread counter over WebSocket, reconnects with backoff
class SiBell extends HTMLElement {
  private ws: WebSocket | null = null;
  private retry = 1000;
  private closed = false;

  connectedCallback() {
    this.connect();
  }

  disconnectedCallback() {
    this.closed = true;
    this.ws?.close();
  }

  private connect() {
    this.ws = new WebSocket(`${location.protocol === 'https:' ? 'wss' : 'ws'}://${location.host}/ws`);
    this.ws.onopen = () => (this.retry = 1000);
    this.ws.onmessage = (e) => {
      const msg = JSON.parse(e.data);
      window.dispatchEvent(new CustomEvent('si-live', { detail: msg }));
      if (msg.type === 'notification') this.paint(msg.unread);
      if (msg.type === 'light') document.querySelectorAll('[data-light-balance]').forEach((el) => (el.textContent = String(msg.balance)));
    };
    this.ws.onclose = (e) => {
      if (this.closed || e.code === 4401) return;
      setTimeout(() => this.connect(), (this.retry = Math.min(this.retry * 2, 30000)));
    };
  }

  private paint(n: number) {
    const link = this.querySelector('a')!;
    let dot = link.querySelector<HTMLElement>('[data-ref="dot"]');
    if (!n) return dot?.remove();
    dot ??= Object.assign(link.appendChild(document.createElement('span')), { className: 'dot' });
    dot.dataset.ref = 'dot';
    dot.textContent = n > 9 ? '9+' : String(n);
  }
}
customElements.define('si-bell', SiBell);
