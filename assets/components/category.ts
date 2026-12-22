// Hierarchical category picker: a single drill-down tree (categories → sections → subsections).
// A photo can sit in several categories, up to a per-plan limit: each chosen node becomes a hidden
// "categories" field (one dotted path each) plus a removable chip shown right under the trigger.
// At the limit a new pick replaces the previous one; with `reset-on-return` a back navigation clears the form.
type Branch = [key: string, label: string, children: Branch[]];

class SiCategory extends HTMLElement {
  connectedCallback() {
    const tree = JSON.parse(this.getAttribute('tree') ?? '[]') as Branch[];
    const inputs = this.querySelector<HTMLElement>('[data-ref="inputs"]')!;
    const trigger = this.querySelector<HTMLButtonElement>('[data-ref="trigger"]')!;
    const triggerText = this.querySelector<HTMLElement>('[data-ref="text"]')!;
    const panel = this.querySelector<HTMLElement>('[data-ref="panel"]')!;
    const back = this.querySelector<HTMLButtonElement>('[data-ref="back"]')!;
    const crumb = this.querySelector<HTMLElement>('[data-ref="crumb"]')!;
    const list = this.querySelector<HTMLElement>('[data-ref="list"]')!;
    const chips = this.querySelector<HTMLElement>('[data-ref="chips"]')!;
    const count = this.querySelector<HTMLElement>('[data-ref="count"]')!;
    const choose = this.getAttribute('choose') ?? 'Please choose …';
    const rootLabel = this.getAttribute('root-label') ?? 'All categories';
    const removeLabel = this.getAttribute('remove') ?? 'Remove';
    const resetOnReturn = this.hasAttribute('reset-on-return');
    const max = Number(this.getAttribute('max') ?? '1') || 1;

    // Keys from the root to the parent of the level currently shown in the panel
    let navPath: string[] = [];

    const find = (path: string[]): Branch | null => {
      let nodes: Branch[] = tree;
      let node: Branch | null = null;
      for (const key of path) {
        const n = nodes.find((b) => b[0] === key);
        if (!n) return null;
        node = n;
        nodes = n[2];
      }
      return node;
    };
    const childrenOf = (path: string[]): Branch[] => (path.length ? (find(path)?.[2] ?? []) : tree);
    const labelAt = (path: string[]): string => path.map((_, i) => find(path.slice(0, i + 1))?.[1] ?? '').join(' › ');

    // Chosen categories as dotted paths, e.g. ["landscape.sky.sunrise-sunset", "nature"]
    let selection: string[] = [...inputs.querySelectorAll<HTMLInputElement>('input[name="categories[]"]')].map((i) => i.value).filter(Boolean);
    const pathAt = (keys: string[]) => keys.join('.');

    const writeSelection = () => {
      // Hidden fields the form actually submits
      inputs.replaceChildren(
        ...selection.map((p) => {
          const input = document.createElement('input');
          input.type = 'hidden';
          input.name = 'categories[]';
          input.value = p;
          return input;
        }),
      );
      // Removable chips right under the trigger
      chips.replaceChildren(
        ...selection.map((p) => {
          const chip = document.createElement('span');
          chip.className = 'si-cat-chip';
          chip.append(document.createTextNode(labelAt(p.split('.'))));
          const btn = document.createElement('button');
          btn.type = 'button';
          btn.className = 'si-cat-chip-remove';
          btn.setAttribute('aria-label', `${removeLabel}: ${labelAt(p.split('.'))}`);
          btn.textContent = '×';
          btn.addEventListener('click', () => {
            selection = selection.filter((s) => s !== p);
            writeSelection();
            if (!panel.hidden) render();
          });
          chip.append(btn);
          return chip;
        }),
      );
      count.textContent = `${selection.length}/${max}`;
      triggerText.textContent = choose;
      trigger.classList.toggle('is-empty', !selection.length);
    };

    const render = () => {
      back.hidden = navPath.length === 0;
      crumb.textContent = navPath.length ? labelAt(navPath) : rootLabel;
      const nodes = childrenOf(navPath);
      list.replaceChildren(
        ...nodes.map((n) => {
          const path = [...navPath, n[0]];
          const dotted = pathAt(path);
          const row = document.createElement('button');
          row.type = 'button';
          row.className = 'si-cat-row';
          row.classList.toggle('is-selected', selection.includes(dotted));
          const label = document.createElement('span');
          label.className = 'si-cat-label';
          label.textContent = n[1];
          row.append(label);
          const hasChildren = n[2].length > 0;
          if (hasChildren) {
            const arrow = document.createElement('span');
            arrow.className = 'si-cat-arrow';
            arrow.setAttribute('aria-hidden', 'true');
            arrow.textContent = '›';
            // The arrow drills into the next level; clicking the row toggles this node.
            arrow.addEventListener('click', (e) => {
              e.stopPropagation();
              navPath.push(n[0]);
              render();
            });
            row.append(arrow);
          }
          row.addEventListener('click', () => {
            if (selection.includes(dotted)) selection = selection.filter((s) => s !== dotted);
            // At the plan limit the new pick replaces the previous one instead of showing an error
            else if (selection.length >= max) selection = [...selection.slice(0, -1), dotted];
            else selection = [...selection, dotted];
            writeSelection();
            render();
          });
          return row;
        }),
      );
    };

    const open = () => {
      navPath = [];
      panel.hidden = false;
      trigger.setAttribute('aria-expanded', 'true');
      render();
    };
    const close = () => {
      panel.hidden = true;
      trigger.setAttribute('aria-expanded', 'false');
    };

    trigger.addEventListener('click', () => (panel.hidden ? open() : close()));
    back.addEventListener('click', () => {
      navPath.pop();
      render();
    });

    // Close when clicking outside.
    document.addEventListener('click', (e) => {
      if (!this.contains(e.target as Node)) close();
    });

    // A back navigation restores the page from the browser cache: start the form over
    if (resetOnReturn)
      window.addEventListener('pageshow', (e) => {
        if (!e.persisted) return;
        selection = [];
        close();
        writeSelection();
      });

    writeSelection();
  }
}
customElements.define('si-category', SiCategory);
