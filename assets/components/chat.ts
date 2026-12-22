import { api } from '../api.js';

type T = Record<string, string>;
type Person = { username: string; name: string; pro: boolean; avatar: string; avatarLg: string; relation: string | null };
type Msg = { id: string; body: string; mine: boolean; at: string; edited?: boolean; deleted?: boolean };
type Live = { type: string; with?: string; message?: Msg; unread?: number };

const el = <K extends keyof HTMLElementTagNameMap>(tag: K, cls = '', text = '') => Object.assign(document.createElement(tag), { className: cls, textContent: text });
const BACK = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 18l-6-6 6-6"/></svg>';
const CHECK = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>';
const SEND = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 19V5M5 12l7-7 7 7"/></svg>';
const CLOSE = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>';
const lang = () => document.documentElement.lang;
const time = (d: Date) => new Intl.DateTimeFormat(lang(), { hour: '2-digit', minute: '2-digit' }).format(d);

// Live events arrive through the notification socket (si-bell) and are re-broadcast on window
const onLive = (fn: (m: Live) => void) => {
  const h = (e: Event) => fn((e as CustomEvent<Live>).detail);
  window.addEventListener('si-live', h);
  return () => window.removeEventListener('si-live', h);
};

function paintBadge(n: number) {
  for (const b of document.querySelectorAll<HTMLElement>('[data-msg-badge]')) {
    b.hidden = !n;
    b.textContent = n > 9 ? '9+' : String(n);
  }
}

// One conversation: intro, messages grouped by day, and a composer; the server decides who may write
class SiThread extends HTMLElement {
  private t: T = {};
  private list!: HTMLElement;
  private area!: HTMLTextAreaElement;
  private sendBtn!: HTMLButtonElement;
  private ids = new Set<string>();
  private oldest = '';
  private lastDay = '';
  private editing: { b: HTMLElement; m: Msg } | null = null;
  private off = () => {};

  async connectedCallback() {
    this.t = JSON.parse(this.getAttribute('i18n') ?? '{}');
    this.classList.add('thread');
    this.innerHTML =
      '<header class="thread-head"></header><div class="thread-list" role="log" aria-live="polite"></div><form class="thread-compose"><div class="lb-input"><textarea rows="1" maxlength="2000"></textarea><button class="lb-send" disabled></button></div><p class="thread-error" hidden></p></form>';
    this.list = this.querySelector('.thread-list')!;
    this.area = this.querySelector('textarea')!;
    this.sendBtn = this.querySelector('.lb-send')!;
    this.sendBtn.innerHTML = SEND;
    this.sendBtn.setAttribute('aria-label', this.t.send);
    this.area.placeholder = this.t.placeholder;
    this.area.addEventListener('input', () => this.fit());
    this.area.addEventListener('keydown', (e) => {
      if (e.key === 'Escape' && this.editing) {
        e.stopPropagation();
        this.stopEdit();
      }
      if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) {
        e.preventDefault();
        if (!this.sendBtn.disabled) void this.send();
      }
    });
    this.querySelector('form')!.addEventListener('submit', (e) => (e.preventDefault(), void this.send()));
    this.off = onLive((m) => {
      if (m.type === 'message-update' && m.with === this.username && m.message) return this.update(m.message);
      if (m.type !== 'message' || m.with !== this.username || !m.message || this.ids.has(m.message.id)) return;
      this.push(m.message);
      if (!m.message.mine) void api(`/api/messages/with/${this.username}/read`);
    });
    await this.load();
  }

  disconnectedCallback() {
    this.off();
  }

  get username() {
    return this.getAttribute('username')!;
  }

  private async load(before = '') {
    const d = await api<{ user: Person; allowed: boolean; more: boolean; messages: Msg[] }>(`/api/messages/with/${this.username}${before ? `?before=${before}` : ''}`, {
      method: 'GET',
    });
    if (!before) this.head(d.user, d.allowed);
    let anchor = this.list.firstElementChild;
    const frag = document.createDocumentFragment();
    const current = this.lastDay;
    this.lastDay = '';
    if (!d.more) frag.append(this.intro(d.user));
    else {
      const older = el('button', 'thread-older link-btn small', this.t.older);
      older.type = 'button';
      older.addEventListener('click', () => (older.remove(), void this.load(this.oldest)));
      frag.append(older);
    }
    for (const m of d.messages) frag.append(...this.bubble(m));
    if (d.messages[0]) this.oldest = d.messages[0].id;
    // The older page may end on the day the loaded part starts with
    if (anchor?.classList.contains('thread-day') && anchor.textContent === this.lastDay) anchor = (anchor.remove(), this.list.firstElementChild);
    const height = this.list.scrollHeight;
    this.list.insertBefore(frag, anchor);
    this.list.scrollTop = before ? this.list.scrollHeight - height : this.list.scrollHeight;
    if (before) this.lastDay = current;
    if (!before && matchMedia('(min-width: 700px)').matches) this.area.focus({ preventScroll: true });
  }

  private head(u: Person, allowed: boolean) {
    const head = this.querySelector('.thread-head')!;
    const link = Object.assign(el('a', 'thread-who'), { href: `${this.getAttribute('base')}${u.username}` });
    link.innerHTML = u.avatar;
    const names = el('span', 'thread-names');
    names.append(el('b', 'truncate', u.name), el('span', 'xs muted truncate', this.rel(u)));
    link.append(names);
    head.replaceChildren(link);
    // Inside the popup the head leads back to the list and closes the popup
    if (this.hasAttribute('popup')) {
      const button = (cls: string, icon: string, label: string, event: string) => {
        const b = Object.assign(el('button', `icon-btn ${cls}`), { type: 'button', innerHTML: icon });
        b.setAttribute('aria-label', label);
        b.addEventListener('click', () => this.dispatchEvent(new Event(event, { bubbles: true })));
        return b;
      };
      head.prepend(button('thread-back', BACK, this.t.title, 'back'));
      head.append(button('thread-close', CLOSE, this.t.close, 'close'));
    }
    if (!allowed) {
      this.querySelector('form')!.hidden = true;
      this.append(Object.assign(el('p', 'thread-blocked small', this.t.not_allowed.replace('%name%', u.name))));
    }
  }

  private rel(u: Person) {
    return u.relation ? this.t[`rel.${u.relation}`].replace('%name%', u.name.split(' ')[0]) : '';
  }

  private intro(u: Person) {
    const box = el('div', 'thread-intro');
    box.innerHTML = u.avatarLg;
    box.append(el('b', '', u.name), el('span', 'small muted', this.rel(u)));
    return box;
  }

  private day(d: Date) {
    const today = new Date();
    const yesterday = new Date(Date.now() - 86400000);
    const same = (a: Date, b: Date) => a.toDateString() === b.toDateString();
    return same(d, today)
      ? this.t.today
      : same(d, yesterday)
        ? this.t.yesterday
        : new Intl.DateTimeFormat(lang(), { day: 'numeric', month: 'long', year: d.getFullYear() === today.getFullYear() ? undefined : 'numeric' }).format(d);
  }

  private bubble(m: Msg) {
    this.ids.add(m.id);
    const at = new Date(m.at);
    const out: HTMLElement[] = [];
    const day = this.day(at);
    if (day !== this.lastDay) out.push(el('p', 'thread-day', (this.lastDay = day)));
    const b = el('div', `msg${m.mine ? ' mine' : ''}`);
    b.dataset.id = m.id;
    this.fill(b, m);
    out.push(b);
    return out;
  }

  // Bubble content; own messages get a small menu to edit or delete them
  private fill(b: HTMLElement, m: Msg) {
    b.classList.toggle('is-deleted', !!m.deleted);
    const body = el('span', 'msg-body', m.deleted ? this.t.deleted : m.body);
    const meta = el('time', 'msg-time', `${m.edited && !m.deleted ? `${this.t.edited} · ` : ''}${time(new Date(m.at))}`);
    b.replaceChildren(body, meta);
    if (!m.mine || m.deleted) return;
    const more = Object.assign(el('button', 'msg-more', '⋯'), { type: 'button' });
    more.setAttribute('aria-label', this.t.options);
    more.addEventListener('click', (e) => (e.stopPropagation(), this.menu(b, m)));
    b.append(more);
  }

  private menu(b: HTMLElement, m: Msg) {
    this.querySelector('.msg-menu')?.remove();
    const menu = el('div', 'msg-menu');
    const edit = Object.assign(el('button', '', this.t.edit), { type: 'button' });
    const del = Object.assign(el('button', 'danger', this.t.delete), { type: 'button' });
    edit.addEventListener('click', () => (menu.remove(), this.edit(b, m)));
    del.addEventListener('click', async () => {
      if (!del.dataset.sure) return void ((del.dataset.sure = '1'), (del.textContent = this.t.delete_confirm));
      menu.remove();
      const d = await api<{ message: Msg }>(`/api/messages/${m.id}/delete`);
      this.update(d.message);
    });
    menu.append(edit, del);
    b.append(menu);
    if (menu.getBoundingClientRect().bottom > this.list.getBoundingClientRect().bottom) menu.classList.add('up');
    const close = (e: Event) => !menu.contains(e.target as Node) && (menu.remove(), document.removeEventListener('click', close));
    setTimeout(() => document.addEventListener('click', close));
  }

  // Editing happens in the composer: a bar above it shows what is being changed
  private edit(b: HTMLElement, m: Msg) {
    this.stopEdit();
    this.editing = { b, m };
    b.classList.add('is-editing');
    const bar = el('div', 'thread-editing');
    const text = el('span', 'thread-editing-text');
    text.append(el('b', '', this.t.edit), el('span', 'truncate', m.body));
    const cancel = Object.assign(el('button', 'icon-btn'), { type: 'button', innerHTML: CLOSE });
    cancel.setAttribute('aria-label', this.t.cancel);
    cancel.addEventListener('click', () => this.stopEdit());
    bar.append(text, cancel);
    this.querySelector('form')!.prepend(bar);
    this.sendBtn.innerHTML = CHECK;
    this.sendBtn.setAttribute('aria-label', this.t.save);
    this.area.value = m.body;
    this.fit();
    this.area.focus();
    this.area.setSelectionRange(m.body.length, m.body.length);
    b.scrollIntoView({ block: 'nearest' });
  }

  private stopEdit() {
    if (!this.editing) return;
    this.editing.b.classList.remove('is-editing');
    this.editing = null;
    this.querySelector('.thread-editing')?.remove();
    this.sendBtn.innerHTML = SEND;
    this.sendBtn.setAttribute('aria-label', this.t.send);
    this.area.value = '';
    this.fit();
  }

  private update(m: Msg) {
    const b = this.list.querySelector<HTMLElement>(`.msg[data-id="${CSS.escape(m.id)}"]`);
    if (!b) return;
    if (m.deleted && this.editing?.m.id === m.id) this.stopEdit();
    this.fill(b, m);
    if (this.editing?.m.id === m.id) b.classList.add('is-editing');
  }

  private push(m: Msg) {
    const near = this.list.scrollHeight - this.list.scrollTop - this.list.clientHeight < 120;
    this.list.querySelector('.thread-empty')?.remove();
    this.list.append(...this.bubble(m));
    if (near || m.mine) this.list.scrollTop = this.list.scrollHeight;
  }

  private fit() {
    this.area.style.height = 'auto';
    this.area.style.height = `${Math.min(this.area.scrollHeight, 120)}px`;
    this.sendBtn.disabled = !this.area.value.trim();
  }

  private async send() {
    const body = this.area.value.trim();
    if (!body) return;
    this.sendBtn.disabled = true;
    const error = this.querySelector<HTMLElement>('.thread-error')!;
    error.hidden = true;
    try {
      if (this.editing) {
        const { b, m } = this.editing;
        const next = body === m.body ? m : (await api<{ message: Msg }>(`/api/messages/${m.id}/edit`, { body: { body } })).message;
        this.stopEdit();
        this.fill(b, next);
        return void this.area.focus();
      }
      const d = await api<{ message: Msg }>(`/api/messages/with/${this.username}`, { body: { body } });
      this.area.value = '';
      this.fit();
      if (!this.ids.has(d.message.id)) this.push(d.message);
      this.area.focus();
    } catch (e) {
      error.textContent = (e as Error).message || this.t.error;
      error.hidden = false;
      this.sendBtn.disabled = false;
    }
  }
}

// Messenger popup with the list, a contact search and the conversation; the messages page keeps its own layout
class SiChatDock extends HTMLElement {
  private t: T = {};
  private win: HTMLElement | null = null;

  connectedCallback() {
    this.t = JSON.parse(this.getAttribute('i18n') ?? '{}');
    document.addEventListener('click', (e) => {
      const target = (e.target as Element).closest<HTMLElement>('[data-chat], [data-chat-new], [data-chat-inbox], [data-chat-toggle]');
      // A click outside a floating popup closes it (the docked messenger stays open); swapped-out buttons are no longer in the page
      if (!target) return void (this.win && !this.docked && (e.target as Node).isConnected && !this.win.contains(e.target as Node) && this.close());
      // The header button opens the messages page on desktop and the sheet on phones and tablets
      if (target.dataset.chatInbox !== undefined && (!this.popup || this.wide)) return;
      e.preventDefault();
      if (target.dataset.chatToggle !== undefined) return void (this.docked ? this.close() : this.list());
      if (target.dataset.chat) this.open(target.dataset.chat);
      else if (target.dataset.chatNew !== undefined && !this.popup) this.compose();
      else if (target.dataset.chatNew !== undefined) this.composePopup();
      else this.win?.dataset.view === 'list' ? this.close() : this.list();
    });
    onLive((m) => (m.unread !== undefined ? paintBadge(m.unread) : undefined));
    document.addEventListener('keydown', (e) => e.key === 'Escape' && this.win && !document.querySelector('dialog[open]') && this.close());
  }

  private get popup() {
    return !document.querySelector('.inbox-list');
  }

  private get wide() {
    return matchMedia('(min-width: 1024px)').matches;
  }

  private get docked() {
    return !!this.win?.classList.contains('docked');
  }

  private frame(view: string) {
    this.close();
    this.win = el('section', 'chat-win');
    this.win.dataset.view = view;
    this.win.setAttribute('role', 'dialog');
    this.win.addEventListener('close', () => this.close());
    this.win.addEventListener('back', () => this.list());
    // On wide screens the messenger unfolds from the bar at the bottom right
    if (this.wide) this.win.classList.add('docked');
    this.bar(this.docked);
    this.append(this.win);
    return this.win;
  }

  private close() {
    this.win?.remove();
    this.win = null;
    this.bar(false);
  }

  private bar(open: boolean) {
    this.querySelector('.chat-bar')?.classList.toggle('open', open);
    for (const b of this.querySelectorAll('.chat-bar [data-chat-toggle]')) b.setAttribute('aria-expanded', String(open));
  }

  private list() {
    const win = this.frame('list');
    win.innerHTML = `<header class="thread-head"><b class="chat-title"></b><button type="button" class="icon-btn thread-close">${CLOSE}</button></header>
      <label class="chat-find"><input type="search" autocomplete="off"></label><ul class="chat-results" role="listbox" hidden></ul>`;
    win.querySelector('.chat-title')!.textContent = this.t.title;
    win.querySelector('.thread-close')!.setAttribute('aria-label', this.t.close);
    win.querySelector('.thread-close')!.addEventListener('click', () => this.close());
    const rows = Object.assign(document.createElement('si-inbox'), { className: 'inbox-rows' });
    rows.setAttribute('i18n', this.getAttribute('i18n')!);
    rows.setAttribute('base', this.getAttribute('chats')!);
    rows.addEventListener('click', (e) => {
      const row = (e.target as Element).closest<HTMLElement>('.inbox-row');
      if (!row) return;
      e.preventDefault();
      this.open(row.dataset.user!);
    });
    win.append(rows);
    // Typing swaps the conversations for matching contacts; a tap on one starts the chat
    const input = win.querySelector('input')!;
    const results = win.querySelector<HTMLElement>('.chat-results')!;
    input.placeholder = this.t.search;
    input.setAttribute('aria-label', this.t.search);
    let timer = 0;
    input.addEventListener('input', () => {
      clearTimeout(timer);
      const q = input.value.trim();
      rows.hidden = !!q;
      results.hidden = !q;
      results.replaceChildren();
      if (q) timer = window.setTimeout(() => void this.find(results, q), 180);
    });
  }

  private seq = 0;

  private async find(results: Element, q: string) {
    const n = ++this.seq;
    const d = await api<{ contacts: Person[] }>(`/api/messages/contacts?q=${encodeURIComponent(q)}`, { method: 'GET' });
    // A slower answer to an earlier query must not replace newer results
    if (n !== this.seq) return;
    results.replaceChildren(
      ...(d.contacts.length
        ? d.contacts.map((p) => {
            const li = el('li');
            const b = Object.assign(el('button', 'chat-contact'), { type: 'button' });
            b.innerHTML = p.avatar;
            b.append(el('span', 'truncate', p.name), el('span', 'xs muted', `@${p.username}`));
            b.addEventListener('click', () => this.open(p.username));
            li.append(b);
            return li;
          })
        : [el('li', 'chat-none small muted', this.t.none)]),
    );
  }

  // Conversations open in the popup; picked on the messages page they open there
  open(username: string) {
    if (!this.win && !this.popup) return void location.assign(`${this.getAttribute('chats')}${username}`);
    const win = this.frame('thread');
    const thread = document.createElement('si-thread');
    thread.setAttribute('username', username);
    thread.setAttribute('i18n', this.getAttribute('i18n')!);
    thread.setAttribute('base', this.getAttribute('base')!);
    thread.setAttribute('popup', '');
    win.append(thread);
  }

  // On the messages page the search replaces the conversation list
  private compose() {
    const list = document.querySelector<HTMLElement>('.inbox-list')!;
    list.querySelector('.chat-pick')?.remove();
    const win = el('div', 'chat-pick');
    const done = () => (win.remove(), list.classList.remove('picking'));
    list.classList.add('picking');
    list.append(win);
    win.innerHTML = `<header class="thread-head"><b class="chat-title"></b><button type="button" class="icon-btn thread-close">${CLOSE}</button></header>
      <label class="chat-to"><span></span><input type="search" autocomplete="off"></label><ul class="chat-results" role="listbox"></ul>`;
    win.querySelector('.chat-title')!.textContent = this.t.new;
    win.querySelector('.chat-to span')!.textContent = this.t.to;
    const input = win.querySelector('input')!;
    input.placeholder = this.t.search;
    win.querySelector('.thread-close')!.setAttribute('aria-label', this.t.close);
    win.querySelector('.thread-close')!.addEventListener('click', done);
    const results = win.querySelector('.chat-results')!;
    let timer = 0;
    const search = () => this.find(results, input.value);
    input.addEventListener('input', () => (clearTimeout(timer), (timer = window.setTimeout(search, 180))));
    input.focus();
    void search();
  }

  // Compose in the floating dock window (outside the messages page): contacts are listed immediately
  private composePopup() {
    const win = this.frame('compose');
    win.innerHTML = `<header class="thread-head"><b class="chat-title"></b><button type="button" class="icon-btn thread-close">${CLOSE}</button></header>
      <label class="chat-to"><span></span><input type="search" autocomplete="off"></label><ul class="chat-results" role="listbox"></ul>`;
    win.querySelector('.chat-title')!.textContent = this.t.new;
    win.querySelector('.chat-to span')!.textContent = this.t.to;
    const input = win.querySelector('input')!;
    input.placeholder = this.t.search;
    win.querySelector('.thread-close')!.setAttribute('aria-label', this.t.close);
    win.querySelector('.thread-close')!.addEventListener('click', () => this.close());
    const results = win.querySelector('.chat-results')!;
    let timer = 0;
    const search = () => this.find(results, input.value);
    input.addEventListener('input', () => (clearTimeout(timer), (timer = window.setTimeout(search, 180))));
    input.focus();
    void search();
  }
}

// Inbox list on the messages page, refreshed when a message arrives
class SiInbox extends HTMLElement {
  private off = () => {};

  connectedCallback() {
    this.off = onLive((m) => (m.type === 'message' || m.type === 'message-update' ? void this.refresh() : undefined));
    if (!this.children.length) void this.refresh();
  }

  private async refresh() {
    const t: T = JSON.parse(this.getAttribute('i18n') ?? '{}');
    const d = await api<{ conversations: (Person & { last: { body: string; mine: boolean; ago: string }; unread: number })[] }>('/api/messages/conversations', { method: 'GET' });
    const selected = this.getAttribute('selected');
    if (!d.conversations.length) return void this.replaceChildren(el('p', 'empty chat-none', t.inbox_empty));
    this.replaceChildren(
      ...d.conversations.map((c) => {
        const a = Object.assign(el('a', `inbox-row${c.unread && c.username !== selected ? ' unread' : ''}`), { href: `${this.getAttribute('base')}${c.username}` });
        a.dataset.user = c.username;
        if (c.username === selected) a.setAttribute('aria-current', 'page');
        const av = el('span');
        // The narrow messenger window keeps the small picture, the messages page shows a bigger one
        av.innerHTML = this.closest('.chat-win') ? c.avatar : c.avatar.replace('av-sm', 'av-md');
        const text = el('span', 'grow');
        text.style.minWidth = '0';
        const top = el('span', 'row nowrap between');
        const bottom = el('span', 'row nowrap between');
        const name = el('b', 'truncate', c.name);
        if (c.pro) name.append(Object.assign(el('span', 'pro-tag', 'PRIME'), { title: 'Prime' }));
        const ago = el('span', 'xs muted', c.last.ago);
        ago.style.flex = 'none';
        top.style.setProperty('--gap', '8px');
        bottom.style.setProperty('--gap', '8px');
        top.append(name, ago);
        bottom.append(el('span', 'small muted truncate', `${c.last.mine ? `${t.you} ` : ''}${c.last.body}`));
        if (c.unread && c.username !== selected) bottom.append(el('span', 'badge badge-pink', String(c.unread)));
        text.append(top, bottom);
        a.append(av.firstElementChild!, text);
        return a;
      }),
    );
  }

  disconnectedCallback() {
    this.off();
  }
}

customElements.define('si-thread', SiThread);
customElements.define('si-chat-dock', SiChatDock);
customElements.define('si-inbox', SiInbox);
