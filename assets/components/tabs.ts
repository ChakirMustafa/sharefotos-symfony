// Tabs over anchor links: without JavaScript every panel stays visible, with it one panel shows and the URL hash remembers which
class SiTabs extends HTMLElement {
  connectedCallback() {
    const tabs = [...this.querySelectorAll<HTMLAnchorElement>('[role="tab"]')];
    const show = (id: string, focus = false) => {
      const tab = tabs.find((t) => t.hash === `#${id}`) ?? tabs[0];
      for (const t of tabs) {
        const on = t === tab;
        if (on) t.setAttribute('aria-current', 'page');
        else t.removeAttribute('aria-current');
        t.setAttribute('aria-selected', String(on));
        t.tabIndex = on ? 0 : -1;
        document.getElementById(t.getAttribute('aria-controls')!)!.hidden = !on;
      }
      if (focus) tab.focus();
      // Keep the active tab in view inside the scrollable bar without moving the page
      tab.parentElement!.scrollLeft = tab.offsetLeft - 16;
    };
    this.classList.add('js');
    for (const t of tabs)
      t.addEventListener('click', (e) => {
        e.preventDefault();
        history.replaceState(null, '', t.hash);
        show(t.hash.slice(1));
      });
    // Arrow keys move between tabs like in native tab lists
    this.querySelector('[role="tablist"]')!.addEventListener('keydown', (e) => {
      const key = (e as KeyboardEvent).key;
      if (key !== 'ArrowRight' && key !== 'ArrowLeft') return;
      const at = tabs.findIndex((t) => t.getAttribute('aria-selected') === 'true');
      const next = tabs[(at + (key === 'ArrowRight' ? 1 : -1) + tabs.length) % tabs.length];
      history.replaceState(null, '', next.hash);
      show(next.hash.slice(1), true);
    });
    // The hash names the tab; panels carry other ids so the browser does not jump down to them
    show(location.hash.slice(1));
  }
}

customElements.define('si-tabs', SiTabs);
