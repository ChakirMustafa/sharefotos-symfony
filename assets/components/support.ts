// The support form takes the screen size, time zone and the page the visitor came from, so the team does not have to ask
for (const form of document.querySelectorAll<HTMLFormElement>('form[data-support-context]')) {
  const set = (name: string, value: string) => {
    const input = form.elements.namedItem(name) as HTMLInputElement | null;
    if (input && !input.value) input.value = value;
  };
  set('screen', `${screen.width}x${screen.height}`);
  set('timezone', Intl.DateTimeFormat().resolvedOptions().timeZone ?? '');
  const ref = document.referrer.startsWith(location.origin) ? new URL(document.referrer) : null;
  if (ref && !ref.pathname.includes('/support')) set('page', ref.pathname + ref.search);
}
