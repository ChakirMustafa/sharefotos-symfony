// Light / dark / system theme, stored in a cookie the server reads
class SiTheme extends HTMLElement {
  connectedCallback() {
    this.querySelectorAll<HTMLButtonElement>('[data-theme-choice]').forEach((b) => b.addEventListener('click', () => this.set(b)));
  }

  private set(b: HTMLButtonElement) {
    const theme = b.dataset.themeChoice!;
    document.documentElement.dataset.theme = theme;
    document.cookie = `si_theme=${theme}; path=/; max-age=31536000; samesite=lax`;
    this.querySelectorAll('[data-theme-choice]').forEach((o) => o.setAttribute('aria-pressed', String(o === b)));
    const icon = this.querySelector('[data-ref="icon"]');
    if (icon) icon.textContent = b.dataset.icon!;
    const dark = theme === 'dark' || (theme === 'system' && matchMedia('(prefers-color-scheme: dark)').matches);
    document.querySelector('meta[name="theme-color"]')?.setAttribute('content', dark ? '#07080b' : '#f4f5f8');
    this.querySelector('details')?.removeAttribute('open');
  }
}
customElements.define('si-theme', SiTheme);
