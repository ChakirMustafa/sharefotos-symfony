// Portfolio picker: drag or use the arrows to set the order the photos are submitted in
class SiSort extends HTMLElement {
  private dragged: HTMLElement | null = null;

  connectedCallback() {
    this.addEventListener('dragstart', (e) => (this.dragged = (e.target as HTMLElement).closest('.pick')));
    this.addEventListener('dragover', (e) => {
      const over = (e.target as HTMLElement).closest<HTMLElement>('.pick');
      if (!this.dragged || !over || over === this.dragged) return;
      e.preventDefault();
      const after = [...this.children].indexOf(over) > [...this.children].indexOf(this.dragged);
      over[after ? 'after' : 'before'](this.dragged);
    });
    this.addEventListener('dragend', () => (this.dragged = null));
    this.addEventListener('click', (e) => {
      const b = (e.target as HTMLElement).closest<HTMLButtonElement>('[data-move]');
      if (!b) return;
      e.preventDefault();
      const item = b.closest('.pick')!;
      const to = b.dataset.move === '-1' ? item.previousElementSibling : item.nextElementSibling;
      if (to) to[b.dataset.move === '-1' ? 'before' : 'after'](item);
      b.focus();
    });
  }
}

// Live count of checked boxes with a cap: the rest are disabled at the limit
class SiCount extends HTMLElement {
  connectedCallback() {
    const form = this.closest('form')!;
    const name = this.getAttribute('for');
    const max = Number(this.getAttribute('max'));
    const update = () => {
      const boxes = [...form.querySelectorAll<HTMLInputElement>(`input[name="${name}"]`)];
      const n = boxes.filter((b) => b.checked).length;
      this.textContent = String(n);
      for (const b of boxes) b.disabled = !b.checked && n >= max;
    };
    form.addEventListener('change', update);
    update();
  }
}

customElements.define('si-sort', SiSort);
customElements.define('si-count', SiCount);
