import { pt } from '@/lib/i18n'

export type ThemeInfo = { slug: string; version: string; name: string; engine: string; scripts_enabled: boolean; php_enabled: boolean }
export type ThemeFile = { path: string; label: string; role: string | null; size: number }
export type Snapshot = { id: number; created_at: string; size: number }

export type SaveResult = { ok: boolean; unchanged?: boolean; message?: string; publication?: { ok?: boolean; release?: string } }

export const ROLE_LABELS: Record<string, string> = {
  home: pt('anasayfa_sablonu'),
  posts: pt('yazilar_listesi_sablonu'),
  post: pt('yazi_sablonu'),
  not_found: pt('404_sablonu'),
}

export function isCssFile(path: string): boolean {
  return path.toLowerCase().endsWith('.css')
}

export function isJsFile(path: string): boolean {
  return path.toLowerCase().endsWith('.js')
}

export function isPhpFile(path: string): boolean {
  return path.toLowerCase().endsWith('.php')
}

export type EditorFileGroup = 'template' | 'page' | 'block' | 'asset'

// Dosya agaci bolumu: manifest rolluler sablon; kokteki rolesuz HTML
// sayfa; blocks/ ve partials parcasi blok; css/js/php varlık. Sunucu
// hepsini tek listede verir, bolme burada (tek kaynak).
export function editorFileGroup(path: string, role: string | null): EditorFileGroup {
  if (role != null && role !== '') return 'template'
  const lower = path.toLowerCase()
  if (lower.endsWith('.html')) {
    const segments = lower.split('/')
    if (segments[0] === 'blocks' || segments.includes('partials')) return 'block'
    return 'page'
  }
  return 'asset'
}

// Liste ve rozet etiketi: sablon rolu, sayfa, blok; dosya turu degil.
// Yayinda kullanilmayan anasayfa sablonu "Anasayfa" degil "kullanilmiyor"
// etiketi tasir; aksi halde panel canli siteyi gosterdigini dusun.
export function fileKindLabel(path: string, role: string | null, homeTemplate = ''): string {
  if (isUnusedHomeTemplate(path, role, homeTemplate)) return pt('te_unused_backup')
  switch (editorFileGroup(path, role)) {
    case 'template': return ROLE_LABELS[role ?? ''] ?? pt('sablon')
    case 'page': return pt('te_kind_page')
    case 'block': return pt('te_kind_block')
    case 'asset': return pt('sablon')
  }
}
// Anasayfa sablon rolunde de olsa sayfa listesinedir (sayfa sayfa gezinme
// anasayfadan baslar); Şablonlar bölümündeki yeri korunur.
export function showInPages(path: string, role: string | null): boolean {
  if (role === 'home') return true
  return editorFileGroup(path, role) === 'page'
}

/**
 * Yayinda kullanilmayan sablon mu? static_page_home secili bir sayfa varsa
 * yayin anasayfayi page.html + o sayfanin govdesi olarak basar; index.html
 * (blok tabanli demo kabuk) yalnizca yedek kalir. Panelde buna "Anasayfa"
 * demek canliyi gostermedigi icin yaniltici olur.
 */
export function isUnusedHomeTemplate(path: string, role: string | null, homeTemplate: string): boolean {
  return role === 'home' && homeTemplate !== '' && path !== homeTemplate
}

// Onizlenecek sablon: her HTML dosyasi kendini onizler (sayfa sayfa
// inceleme); CSS/JS tek basina anlamsiz, sayfa sablonuna duser.
// SAYFA sablonu (page.html) secilir: yayin anasayfayi static_page_home
// secili DB sayfasi ile bu sablon + gercek govde olarak basiyor. index.html
// (blok tabanli demo kabuk) secilirse canli site ile panel iki farkli format
// gosterirdi.
export function previewTemplateFor(shownPath: string, isTemplate: boolean, pageTemplate?: string): string {
  const lower = shownPath.toLowerCase()
  if (lower.endsWith('.html')) return shownPath
  if (isTemplate && !lower.endsWith('.css') && !lower.endsWith('.js')) return shownPath
  return pageTemplate && pageTemplate.toLowerCase().endsWith('.html') ? pageTemplate : 'page.html'
}

// Onizleme sayfasi kalici: acilis dosyasi + onizlenen sayfa.
// Kullanici panelde baska bir yere gidip geri dondugunde, ya da CSS/JS
// disi bir dosya actiginda onizleme ANASAYFAYA dusuyordu. Iki deger de
// sessionStorage'da tutulur ve dosya gercekten degistiginde yazilir.
export const EDITOR_PREVIEW_STORE = 'hayos.themeEditor.preview'

export function readEditorPreview(key: string): { file: string; page: string } {
  try {
    const raw = window.sessionStorage.getItem(key)
    if (!raw) return { file: '', page: '' }
    const v = JSON.parse(raw) as { file?: unknown; page?: unknown }
    return { file: typeof v.file === 'string' ? v.file : '', page: typeof v.page === 'string' ? v.page : '' }
  } catch {
    return { file: '', page: '' }
  }
}

export function writeEditorPreview(key: string, file: string, page: string): void {
  try {
    // Eski sekil ({file, page}) korunur; canli/incele bayraklari
    // writeEditorState ile ayni anahtarda birlesik tutulur. Buraya dusen
    // yazim onceki bayraklari silmesin diye once mevcut durum okunur.
    const current = readEditorState(key)
    window.sessionStorage.setItem(key, JSON.stringify({ ...current, file, page }))
  } catch {
    /* gizli sekmede yazilamaz; onizleme yine de calisir */
  }
}

// Oturum ici canli-onizleme durumu: acik dosya + onizlenen sayfa + Canli
// Onizleme / Incele anahtarlari. Sayfa yenilendiginde (ya da panelden
// gidip donuldugunde) bunlar geri yuklenir; yoksa onizleme her seferinde
// kapali + anasayfada aciliyor ve "yenileyince Incele calismiyor" hissi
// veriyordu. Eski kayitlar ({file, page}) aynen okunur (bayraklar false).
export type EditorPreviewState = { file: string; page: string; live: boolean; inspect: boolean }

export function readEditorState(key: string): EditorPreviewState {
  const base = readEditorPreview(key)
  try {
    const raw = window.sessionStorage.getItem(key)
    if (!raw) return { ...base, live: false, inspect: false }
    const v = JSON.parse(raw) as { live?: unknown; inspect?: unknown }
    return { ...base, live: v.live === true, inspect: v.inspect === true }
  } catch {
    return { ...base, live: false, inspect: false }
  }
}

export function writeEditorState(key: string, state: EditorPreviewState): void {
  try {
    window.sessionStorage.setItem(key, JSON.stringify(state))
  } catch {
    /* gizli sekmede yazilamaz; onizleme yine de calisir */
  }
}

/**
 * Saklanan onizleme sayfasini duzenlenebilir dosya listesine cozumler.
 * Cerceve ici gezinme uzantisiz yol birakir (`hizmetler`, `kitap-detay?id=x`
 * gibi); POST ucu ise diskte GERCEKTEN var olan sablonu ister, yoksa
 * "Gecersiz sablon yolu" 422'si doner. Cozum yoksa '' (varsayilan akis
 * anasayfa sablonuna duser, hata gostermektense).
 */
export function resolveStoredPreviewPage(page: string, files: { path: string }[]): string {
  const raw = (page || '').trim().replace(/\\/g, '/').replace(/^\/+/, '')
  if (raw === '') return ''
  const clean = raw.split(/[?#]/, 1)[0] ?? ''
  if (clean === '') return ''
  const isHtml = (p: string) => /\.html$/i.test(p)
  if (isHtml(clean) && files.some((f) => f.path === clean)) return clean
  if (!clean.toLowerCase().endsWith('.html')) {
    const withExt = `${clean}.html`
    if (files.some((f) => f.path === withExt)) return withExt
  }
  return ''
}

/**
 * Onizlemede gosterilecek sayfa. CSS/JS ve diger (theme.json vb.) dosyalar
 * sayfayi DEGISTIRMEZ; daha once gosterilen sayfa korunur, yoksa anasayfa
 * sablonu kullanilir. Boylece "css duzenlerken baska dosya acmak onizlemeyi
 * anasayfaya atiyor" yolu kapanir.
 */
export function previewPageFor(shownPath: string, isTemplate: boolean, current: string, homeTemplate: string): string {
  const lower = shownPath.toLowerCase()
  if (lower.endsWith('.html')) return shownPath
  if (isTemplate && !lower.endsWith('.css') && !lower.endsWith('.js')) return shownPath
  return current || homeTemplate || 'page.html'
}

/**
 * Canlı çerçevenin `src` değeri.
 *
 * Cerceve her taslak degisiminde (CSS tusu = 600ms debounce) yeniden
 * kurulur. `src` her zaman ilk POST ucu olursa, kullanici cerceve icinde
 * `/hizmetler` sayfasindayken bir CSS kurali duzenlediginde cerceve
 * `previewTemplatePath` sayfasina (CSS dosyasi icin ana sayfa) geri
 * donerdi. Simdi yol-tabanli jeton adresi kullanilir; `livePath` bossa
 * (kullanici henuz cerceve icinde gezinmedi) davranis degismez.
 */
export function liveFrameSrc(token: string, livePath: string): string {
  if (!livePath) return `/admin/api/themes_live_frame.php?t=${token}`
  return `/admin/api/live/${token}/${livePath}`
}

/** `hayos-ready` yolundan cercevenin yol-tabanli adresini ayiklar. */
export function livePathFromReady(path: string): string {
  const m = /^\/admin\/api\/live\/[a-f0-9]{24}\/(.+)$/.exec(path || '')
  return m ? m[1] : ''
}

/**
 * Editorun gosterdigi sablon dosyadan canli yol-tabanli adres uretir.
 * Dosya adi dogrudan kullanilir: canli rota `hizmetler.html` dosyasini
 * `renderTemplate` ile ayni sekilde basar, ilk POST ucuyla ayni cikti.
 */
export function livePathForTemplate(templatePath: string): string {
  return templatePath && /\.html$/i.test(templatePath) ? templatePath : ''
}
