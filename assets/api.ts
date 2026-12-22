// JSON calls with CSRF header; redirects to login on 401
export async function api<T = unknown>(url: string, { method = 'POST', body }: { method?: string; body?: unknown } = {}): Promise<T> {
  const token = document.querySelector<HTMLMetaElement>('meta[name="api-token"]')?.content ?? '';
  const res = await fetch(url, {
    method,
    headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-Token': token, 'X-Lang': document.documentElement.lang },
    body: method === 'GET' ? undefined : JSON.stringify(body ?? {}),
  });
  const data = await res.json().catch(() => ({}));
  if (res.status === 401 && data.login) {
    location.href = `${data.login}?next=${encodeURIComponent(location.pathname)}`;
    throw new Error('login');
  }
  if (!res.ok) throw Object.assign(new Error(data.error || String(res.status)), { data });
  return data;
}

export const ref = <T extends Element = HTMLElement>(root: Element, name: string) => root.querySelector<T>(`[data-ref="${name}"]`);
