import { api } from '../api.js';

// Follow toggle; repaints every button of the same user on the page
class SiFollow extends HTMLElement {
  connectedCallback() {
    this.querySelector('button')!.addEventListener('click', () => this.toggle());
  }

  private async toggle() {
    const user = this.getAttribute('user')!;
    const was = this.querySelector('button')!.getAttribute('aria-pressed') === 'true';
    paint(user, !was);
    try {
      const d = await api<{ following: boolean; followers: number }>(this.getAttribute('url')!);
      paint(user, d.following);
      document.querySelectorAll(`[data-follow-count-for="${user}"]`).forEach((el) => (el.textContent = String(d.followers)));
    } catch (e) {
      if ((e as Error).message !== 'login') paint(user, was);
    }
  }
}

function paint(user: string, on: boolean) {
  document.querySelectorAll<HTMLElement>(`si-follow[user="${user}"]`).forEach((el) => {
    const b = el.querySelector('button')!;
    b.setAttribute('aria-pressed', String(on));
    b.textContent = el.getAttribute(on ? 'on' : 'off');
    b.classList.toggle('btn-lime', !on);
    b.classList.toggle('btn-ghost', on);
  });
}
customElements.define('si-follow', SiFollow);
