import type * as Leaflet from 'leaflet';

type Pin = { id?: string; img?: string; title?: string; lat: number; lng: number; exact?: boolean; place?: string | null; by?: string; username?: string; taken?: string | null };

// Leaflet and its CSS are loaded only on pages that show a map
const leaflet = () => Promise.all([import('leaflet'), import('leaflet/dist/leaflet.css')]).then(([m]) => ((m as { default?: typeof Leaflet }).default ?? m) as typeof Leaflet);

function base(L: typeof Leaflet, el: HTMLElement, wheel: boolean) {
  const div = Object.assign(document.createElement('div'), { className: 'map-canvas' });
  el.prepend(div);
  const map = L.map(div, { scrollWheelZoom: wheel, worldCopyJump: true }).setView([48, 10], 4);
  L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 18, attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>' }).addTo(
    map,
  );
  return map;
}

const node = (tag: string, cls: string, text = '') => Object.assign(document.createElement(tag), { className: cls, textContent: text });

// Map of photos: inline pins (photo page) or loaded from `src` (map page); nearby photos merge into one marker
class SiMap extends HTMLElement {
  async connectedCallback() {
    const L = await leaflet();
    const full = this.hasAttribute('src');
    const map = base(L, this, full);
    const pins: Pin[] = full ? (await (await fetch(this.getAttribute('src')!)).json()).pins : JSON.parse(this.getAttribute('pins') ?? '[]');
    if (!pins.length) return void this.append(node('p', 'map-empty', this.getAttribute('t-empty') ?? ''));
    const focus = pins.find((p) => p.id && p.id === this.getAttribute('focus'));
    if (focus) map.setView([focus.lat, focus.lng], 14);
    else if (pins.length === 1) map.setView([pins[0].lat, pins[0].lng], Number(this.getAttribute('zoom')) || 11);
    else map.fitBounds(L.latLngBounds(pins.map((p) => [p.lat, p.lng] as [number, number])), { padding: [40, 40], maxZoom: 12 });
    if (!full) {
      for (const p of pins)
        L.marker([p.lat, p.lng], { icon: L.divIcon({ className: p.exact ? 'pin-dot' : 'pin-area', iconSize: p.exact ? [18, 18] : [56, 56] }), interactive: false }).addTo(map);
      return;
    }
    const layer = L.layerGroup().addTo(map);
    const draw = () => {
      layer.clearLayers();
      const groups: { pins: Pin[]; at: Leaflet.Point }[] = [];
      for (const p of pins) {
        const at = map.latLngToLayerPoint([p.lat, p.lng]);
        const near = groups.find((g) => g.at.distanceTo(at) < 52);
        if (near) near.pins.push(p);
        else groups.push({ pins: [p], at });
      }
      for (const g of groups) {
        const [first] = g.pins;
        const html = `<img src="${first.img ?? ''}" alt="" loading="lazy">${g.pins.length > 1 ? `<b>${g.pins.length}</b>` : ''}`;
        const m = L.marker([first.lat, first.lng], { icon: L.divIcon({ className: 'pin-photo', html, iconSize: [44, 44], iconAnchor: [22, 22] }), title: first.title ?? '' }).addTo(
          layer,
        );
        const bounds = L.latLngBounds(g.pins.map((p) => [p.lat, p.lng] as [number, number]));
        // Spread groups zoom in; photos taken at the same spot open together
        if (g.pins.length > 1 && !bounds.getNorthEast().equals(bounds.getSouthWest(), 1e-4) && map.getZoom() < 16)
          m.on('click', () => map.fitBounds(bounds, { padding: [80, 80], maxZoom: 16 }));
        else m.bindPopup(() => this.popup(g.pins), { maxWidth: 260, minWidth: 220 });
        if (focus && g.pins.includes(focus)) setTimeout(() => m.openPopup());
      }
    };
    map.on('zoomend', draw);
    draw();
  }

  // Built with DOM nodes so titles and names are never parsed as HTML
  private popup(list: Pin[]) {
    const box = node('div', 'map-pops');
    for (const p of list) {
      const a = Object.assign(document.createElement('a'), { href: `${this.getAttribute('base')}${p.id}`, className: 'map-pop' });
      a.append(
        Object.assign(document.createElement('img'), { src: p.img ?? '', alt: p.title ?? '' }),
        node('b', '', p.title),
        node('span', '', `${this.getAttribute('t-by')} ${p.by}`),
      );
      if (p.place) a.append(node('span', '', `📍 ${p.place}${p.exact ? '' : ` (${this.getAttribute('t-approx')})`}`));
      if (p.taken) a.append(node('span', 'muted', `${this.getAttribute('t-taken')} ${p.taken}`));
      box.append(a);
    }
    return box;
  }
}

// Click or drag the marker to choose where a photo was taken
class SiGeoPick extends HTMLElement {
  async connectedCallback() {
    const L = await leaflet();
    const map = base(L, this, false);
    const lat = this.querySelector<HTMLInputElement>('[data-ref="lat"]')!;
    const lng = this.querySelector<HTMLInputElement>('[data-ref="lng"]')!;
    let marker: Leaflet.Marker | null = null;
    const icon = L.divIcon({ className: 'pin-dot', iconSize: [18, 18] });
    const place = (at: Leaflet.LatLng) => {
      marker ??= L.marker(at, { icon, draggable: true })
        .addTo(map)
        .on('dragend', () => place(marker!.getLatLng()));
      marker.setLatLng(at);
      [lat.value, lng.value] = [at.lat.toFixed(5), at.wrap().lng.toFixed(5)];
      const mode = this.closest('form')?.querySelector<HTMLSelectElement>('select[name="geo"]');
      if (mode?.value === 'off') mode.value = 'approx';
    };
    const start = [Number(this.getAttribute('lat')), Number(this.getAttribute('lng'))];
    if (this.getAttribute('lat')) {
      map.setView(start as [number, number], 11);
      marker = L.marker(start as [number, number], { icon, draggable: true })
        .addTo(map)
        .on('dragend', () => place(marker!.getLatLng()));
    }
    map.on('click', (e: Leaflet.LeafletMouseEvent) => place(e.latlng));
  }
}

customElements.define('si-map', SiMap);
customElements.define('si-geo-pick', SiGeoPick);
