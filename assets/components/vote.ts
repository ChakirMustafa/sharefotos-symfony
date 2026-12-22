import { api, ref } from '../api.js';

type Err = { data?: { code?: string; votes?: number; pricing?: string; error?: string }; message: string };

// Pro vote on a candidate; after voting it opens vote mode (photo page) or highlights the next card
class SiVote extends HTMLElement {
  connectedCallback() {
    this.querySelector('button')!.addEventListener('click', () => this.toggle());
  }

  private get button() {
    return this.querySelector('button')!;
  }

  private async toggle() {
    const b = this.button;
    if (b.disabled) return;
    b.disabled = true;
    const voted = b.getAttribute('aria-pressed') === 'true';
    try {
      const d = await api<{ voted: boolean; votes: number }>(this.getAttribute('url')!, { body: { vote: !voted } });
      this.apply(d.voted, d.votes);
      if (d.voted) this.next();
    } catch (e) {
      const data = (e as Err).data;
      if (data?.code === 'duplicate') this.apply(true, data.votes!);
      else if (data?.votes !== undefined) this.apply(voted, data.votes);
      if (data?.pricing) return void (location.href = data.pricing);
      b.title = data?.error || (e as Err).message;
    } finally {
      b.disabled = false;
    }
  }

  private apply(voted: boolean, votes: number) {
    document.querySelectorAll<HTMLElement>(`si-vote[url="${this.getAttribute('url')}"]`).forEach((el) => {
      el.querySelector('button')!.setAttribute('aria-pressed', String(voted));
      ref(el, 'count')!.textContent = String(votes);
      ref(el, 'label')!.textContent = el.getAttribute(voted ? 'on' : 'off');
    });
  }

  private next() {
    const url = this.getAttribute('next');
    if (url) return void setTimeout(() => (location.href = url), 350);
    let card = this.closest('.cand')?.nextElementSibling;
    while (card && !card.querySelector('si-vote button[aria-pressed="false"]')) card = card.nextElementSibling;
    if (!card) return;
    card.scrollIntoView({ behavior: 'smooth', block: 'center' });
    card.classList.add('cand-next');
    card.querySelector<HTMLButtonElement>('si-vote button')!.focus({ preventScroll: true });
    setTimeout(() => card.classList.remove('cand-next'), 1200);
  }
}
customElements.define('si-vote', SiVote);
