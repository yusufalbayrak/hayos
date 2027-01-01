export function siteOrigin(): string {
  if (typeof document === 'undefined') return ''
  return (document.querySelector('meta[name="hayos-site-url"]')?.getAttribute('content') ?? '').trim().replace(/\/+$/, '')
}

export function siteUrl(path = '/'): string {
  const normalized = path.startsWith('/') ? path : `/${path}`
  const origin = siteOrigin()
  return origin ? `${origin}${normalized}` : normalized
}
