import { describe, expect, it } from 'vitest'
import { pt } from '@/lib/i18n'
import { blockRefsOf, editorFileGroup, fileKindLabel, findCssRule, findHtmlNode, isDraftLoaded, isUnusedHomeTemplate, liveFrameSrc, livePathForTemplate, livePathFromReady, normalizeInspectCounts, normalizeInspectTrail, previewPageFor, pickCrossFileHit, pickTrailLevel, previewTemplateFor, readEditorState, resolveStoredPreviewPage, showInPages, usedBlocksOf, writeEditorState } from './theme-editor-page'

describe('editorFileGroup', () => {
  it('manifest sablonlarini template sayar', () => {
    expect(editorFileGroup('index.html', 'home')).toBe('template')
    expect(editorFileGroup('page.html', 'page')).toBe('template')
    expect(editorFileGroup('404.html', 'not_found')).toBe('template')
  })

  it('kok sayfalari page sayar', () => {
    expect(editorFileGroup('hizmetler.html', null)).toBe('page')
    expect(editorFileGroup('kurslar.html', null)).toBe('page')
  })

  it('blok ve partial HTMLleri block sayar', () => {
    expect(editorFileGroup('blocks/header.html', null)).toBe('block')
    expect(editorFileGroup('blocks/footer.html', null)).toBe('block')
    expect(editorFileGroup('assets/partials/nav.html', null)).toBe('block')
  })

  it('css/js dosyalari asset sayar', () => {
    expect(editorFileGroup('assets/css/site.css', null)).toBe('asset')
    expect(editorFileGroup('assets/js/site.js', null)).toBe('asset')
  })
})

describe('showInPages', () => {
  it('anasayfa hem sablon hem sayfalarda gorunur', () => {
    expect(editorFileGroup('index.html', 'home')).toBe('template')
    expect(showInPages('index.html', 'home')).toBe(true)
    expect(showInPages('hizmetler.html', null)).toBe(true)
    expect(showInPages('blocks/footer.html', null)).toBe(false)
    expect(showInPages('assets/css/site.css', null)).toBe(false)
  })
})

describe('findHtmlNode paylasilan sinif + ic ice metin', () => {
  const content = [
    '<div class="ek-hero reveal">',
    '  <h1>Kisa, net, uygulanabilir.</h1>',
    '</div>',
    '<section class="ek-catalog reveal">',
    '  <h2>E-Kitap Katalogu</h2>',
    '  <a>Ozel icerik mi lazim?</a>',
    '</section>',
  ].join('\n')

  it('tum sinif kumesi esleseni secer (ilk reveal degil)', () => {
    const hit = findHtmlNode(content, { tag: 'section', id: '', classes: ['ek-catalog', 'reveal'], text: 'Katalog' })
    expect(hit).not.toBeNull()
    expect(content.slice(hit!.start, hit!.end)).toContain('ek-catalog')
  })

  it('ic ice etiketle bolunmus metin kapsayiciyi bulur', () => {
    const hit = findHtmlNode(content, { tag: 'div', id: '', classes: ['yok-boyle-sinif'], text: 'E-Kitap Katalogu Ozel icerik mi lazim?' })
    expect(hit).not.toBeNull()
    expect(hit!.start).toBeGreaterThan(content.indexOf('<section'))
  })
})

describe('isDraftLoaded', () => {
  it('yuklenmemis dosya kirli sayilmaz (422 dongusu olmaz)', () => {
    expect(isDraftLoaded(null, 'a.html')).toBe(false)
    expect(isDraftLoaded({}, 'a.html')).toBe(false)
    expect(isDraftLoaded({ 'a.html': '' }, 'a.html')).toBe(true)
    expect(isDraftLoaded({ 'a.html': 'x' }, 'b.html')).toBe(false)
  })
})

describe('usedBlocksOf', () => {
  it('yalnizca mevcut bloklari verir', () => {
    const drafts = { 'blocks/header.html': '<header />', 'index.html': 'x' }
    expect(usedBlocksOf('{{{ blocks.header }}} {{{ blocks.hero }}}', drafts)).toEqual(['blocks/header.html'])
    expect(usedBlocksOf('duz metin', drafts)).toEqual([])
  })
})

describe('pickCrossFileHit', () => {
  const blocks = [
    { ref: 'blocks/hero.html', body: '<div class="sec-head reveal"><h2>Selam sevgili dostlarim</h2></div>' },
    { ref: 'blocks/content.html', body: '<section class="projects" id="kesfet"><div class="sec-head reveal"><h2>Kesfet basligi</h2><a>Ozel baglanti metni burada</a></div></section>' },
  ]

  it('ortak sinifta metin kaniti karar verir (hero degil content)', () => {
    const hit = pickCrossFileHit(blocks, { tag: 'div', id: '', classes: ['sec-head', 'reveal'], text: 'Kesfet basligi Ozel baglanti metni burada' })
    expect(hit?.ref).toBe('blocks/content.html')
  })

  it('benzersiz cift rakipsizse atlatir (2 puan)', () => {
    const solo = [
      { ref: 'blocks/hero.html', body: '<div class="reveal"><h1>Selam</h1></div>' },
      { ref: 'blocks/content.html', body: '<div class="sec-head reveal"><h2>Kesfet</h2></div>' },
    ]
    const hit = pickCrossFileHit(solo, { tag: 'div', id: '', classes: ['sec-head', 'reveal'], text: 'Kesfet' })
    expect(hit?.ref).toBe('blocks/content.html')
  })

  it('berabere cift atlatmaz (2-2 toast)', () => {
    const tie = [
      { ref: 'blocks/hero.html', body: '<div class="sec-head reveal"><h2>Selam</h2></div>' },
      { ref: 'blocks/content.html', body: '<div class="sec-head reveal"><h2>Kesfet</h2></div>' },
    ]
    expect(pickCrossFileHit(tie, { tag: 'div', id: '', classes: ['sec-head', 'reveal'], text: 'Kisa' })).toBeNull()
  })

  it('tek paylasilan sinifa atlamaz (reveal)', () => {
    expect(pickCrossFileHit(blocks, { tag: 'div', id: '', classes: ['reveal'], text: 'q' })).toBeNull()
  })

  it('id isabeti bloga atlatir', () => {
    const hit = pickCrossFileHit(blocks, { tag: 'section', id: 'kesfet', classes: ['yok'], text: 'q' })
    expect(hit?.ref).toBe('blocks/content.html')
  })
})

describe('findHtmlNode guclu/zayif ayrimi', () => {
  const content = '<div class="a"><p>vive le test un deux trois</p></div>'

  it('zayif etiket eslesmesi guclu sayilmaz', () => {
    expect(findHtmlNode(content, { tag: 'div', id: '', classes: ['yok'], text: 'q' }, true)).toBeNull()
  })

  it('tam sinif kumesi gucludur', () => {
    expect(findHtmlNode(content, { tag: 'span', id: '', classes: ['a'], text: 'q' }, true)).not.toBeNull()
  })

  it('bayraksiz davranis degismez (zayif etikete duser)', () => {
    expect(findHtmlNode(content, { tag: 'div', id: '', classes: ['yok'], text: 'q' })?.label).toBe('div')
  })
})

describe('blockRefsOf', () => {
  it('blok yer tutucularini sirali tekil verir', () => {
    expect(blockRefsOf('{{{ blocks.header }}} x {{{ blocks.hero }}} {{{ blocks.hero }}} {{ site.ad }}')).toEqual([
      'blocks/header.html',
      'blocks/hero.html',
    ])
  })
})

describe('findHtmlNode json-ld sapmasi', () => {
  const content = [
    '<script type="application/ld+json">{"name":"E-Kitap Katalogu"}</script>',
    '<div class="ek-hero reveal"><h1>X</h1></div>',
    '<section><div class="sec-head reveal"><h2>E-Kitap Katalogu</h2><a>Ozel icerik mi lazim?</a></div></section>',
  ].join('\n')

  it('script icindeki ayni baslik isareti saptirmaz, kapsayici bulunur', () => {
    const hit = findHtmlNode(content, { tag: 'div', id: '', classes: ['sec-head', 'reveal'], text: 'E-Kitap Katalogu Ozel icerik mi lazim?' })
    expect(hit).not.toBeNull()
    expect(content.slice(hit!.start, hit!.end)).toContain('sec-head')
  })
})

describe('fileKindLabel', () => {
  it('sayfa ve blogu dosya turunden ayirir', () => {
    expect(fileKindLabel('hizmetler.html', null)).toBe(pt('te_kind_page'))
    expect(fileKindLabel('blocks/footer.html', null)).toBe(pt('te_kind_block'))
  })
})

describe('previewTemplateFor', () => {
  it('her HTML dosyasi kendini onizler (sayfa sayfa inceleme)', () => {
    expect(previewTemplateFor('hizmetler.html', false)).toBe('hizmetler.html')
    expect(previewTemplateFor('index.html', true)).toBe('index.html')
    expect(previewTemplateFor('blocks/footer.html', false)).toBe('blocks/footer.html')
  })

  it('css/js tek basina anlamsiz, SAYFA sablonuna duser', () => {
    // Yayin anasayfayi page.html + static_page_home govdesi ile basiyor.
    // Onizleme index.html (blok tabanli demo kabuk) secseydi paneldeki
    // onizleme ile canli site iki farkli format gosterirdi.
    expect(previewTemplateFor('assets/css/site.css', false)).toBe('page.html')
    expect(previewTemplateFor('assets/js/site.js', false)).toBe('page.html')
  })

  it('manifest sayfa sablonunu tercih eder', () => {
    expect(previewTemplateFor('assets/css/site.css', false, 'ozel-sayfa.html')).toBe('ozel-sayfa.html')
  })
})

describe('previewPageFor', () => {
  it('HTML dosyasi onizlenen sayfa olur', () => {
    expect(previewPageFor('hizmetler.html', false, 'index.html', 'page.html')).toBe('hizmetler.html')
  })

  it('CSS acildiginda onceki sayfa korunur (anasayfaya dusmez)', () => {
    expect(previewPageFor('assets/css/site.css', false, 'hizmetler.html', 'page.html')).toBe('hizmetler.html')
  })

  it('JS acildiginda da onceki sayfa korunur', () => {
    expect(previewPageFor('assets/js/site.js', false, 'kurslar.html', 'page.html')).toBe('kurslar.html')
  })

  it('CSS/JS disi dosya (theme.json) onceki sayfayi da bozmaz', () => {
    expect(previewPageFor('theme.json', false, 'hizmetler.html', 'page.html')).toBe('hizmetler.html')
  })

  it('onceki sayfa yoksa anasayfa sablonuna duser', () => {
    expect(previewPageFor('assets/css/site.css', false, '', 'page.html')).toBe('page.html')
  })

  it('onceki sayfa ve anasayfa sablonu yoksa page.html', () => {
    expect(previewPageFor('assets/css/site.css', false, '', '')).toBe('page.html')
  })

  it('sablon disi HTML olmayan sablon dosyasi kendini onizler', () => {
    expect(previewPageFor('partials/ust-kolon', true, 'index.html', 'page.html')).toBe('partials/ust-kolon')
  })
})

describe('isUnusedHomeTemplate', () => {
  it('yayinda kullanilan anasayfa sablonu "kullanilmiyor" degil', () => {
    expect(isUnusedHomeTemplate('page.html', 'home', 'page.html')).toBe(false)
  })

  it('index.html yedek oldugunda isaretlenir', () => {
    expect(isUnusedHomeTemplate('index.html', 'home', 'page.html')).toBe(true)
  })

  it('kap-sayfa kurulumunda (tek sablon) isaretlenmez', () => {
    expect(isUnusedHomeTemplate('index.html', 'home', '')).toBe(false)
    expect(isUnusedHomeTemplate('page.html', 'home', '')).toBe(false)
  })

  it('home rolu olmayan dosyaya dokunmaz', () => {
    expect(isUnusedHomeTemplate('page.html', 'page', 'page.html')).toBe(false)
    expect(isUnusedHomeTemplate('assets/css/site.css', 'asset', 'page.html')).toBe(false)
  })
})

describe('fileKindLabel', () => {
  it('kullanilmayan home sablonunu kullanilmiyor olarak etiketler', () => {
    expect(fileKindLabel('index.html', 'home', 'page.html')).toBe(pt('te_unused_backup'))
  })

  it('kullanilan sablonlar "kullanilmiyor" etiketi tasimaz', () => {
    // Etiket metinleri ceviri tablosundan gelir; burada yalnizca
    // "kullanilmiyor" isaretinin YALNIZ yedek dosyaya dustugunu dogrulariz.
    expect(fileKindLabel('page.html', 'page', 'page.html')).not.toBe(pt('te_unused_backup'))
    expect(fileKindLabel('notlar.html', 'posts', 'page.html')).not.toBe(pt('te_unused_backup'))
    expect(fileKindLabel('index.html', 'home', 'index.html')).not.toBe(pt('te_unused_backup'))
  })
})

describe('findCssRule birlesik secici zinciri', () => {
  const css = `.btn{
  color: red;
}
.hero-clean h1 .accent{
  color: blue;
}
.nt-filter.is-active{
  color: green;
}
.sec-head h2{
  font-size: 2rem;
}
main{
  margin: 0;
}
`

  it('birebir kural varsa onu secer', () => {
    const hit = findCssRule(css, { tag: 'a', id: '', classes: ['btn'], text: '' })
    expect(hit?.label).toBe('.btn')
  })

  it('yalniz ust secici icinde tanimli sinifi ust kurala goturur', () => {
    // `.accent {` diye bagimsiz kural YOK; `.hero-clean h1 .accent` icinde.
    const hit = findCssRule(css, { tag: 'span', id: '', classes: ['accent'], text: '' })
    expect(hit).not.toBeNull()
    expect(hit?.label).toBe('.hero-clean')
    expect(css.slice(hit!.start, hit!.end)).toBe('.hero-clean')
  })

  it('birlestirilmis secicide dogru karsi tarafi gosterir', () => {
    const hit = findCssRule(css, { tag: 'button', id: '', classes: ['nt-filter', 'is-active'], text: '' })
    expect(hit?.label).toBe('.nt-filter')
  })

  it('etiket yalniz ust secici icindeyse kurala goturur', () => {
    // `h2 {` diye bagimsiz kural yok, `.sec-head h2` icinde.
    const hit = findCssRule(css, { tag: 'h2', id: '', classes: [], text: '' })
    expect(hit).not.toBeNull()
    expect(css.slice(hit!.start, hit!.end)).toBe('.sec-head')
  })

  it('etiket kurali varsa zincre inmeden onu secer', () => {
    const hit = findCssRule(css, { tag: 'main', id: '', classes: [], text: '' })
    expect(hit?.label).toBe('main')
  })

  it('hicbir kural yoksa null doner', () => {
    expect(findCssRule(css, { tag: 'mark', id: 'yok', classes: ['yok-boyle'], text: '' })).toBeNull()
  })

  it('once id sonra sinif: id bulunursa kazanir', () => {
    const withId = `#hero-pr{
  padding: 0;
}
.hero-pr{
  margin: 0;
}`
    expect(findCssRule(withId, { tag: 'section', id: 'hero-pr', classes: ['hero-pr'], text: '' })?.label).toBe('#hero-pr')
  })
})

describe('liveFrameSrc', () => {
  const T = 'a'.repeat(24)

  it('yol yokken eski davranis korunur (ilk POST ucu)', () => {
    expect(liveFrameSrc(T, '')).toBe(`/admin/api/themes_live_frame.php?t=${T}`)
  })

  it('cerceve icinde gezinildiyse yol-tabanli jeton adresine gecer', () => {
    expect(liveFrameSrc(T, 'hizmetler')).toBe(`/admin/api/live/${T}/hizmetler`)
  })

  it('alt dizinli yol korunur', () => {
    expect(liveFrameSrc(T, 'kategori/yazi')).toBe(`/admin/api/live/${T}/kategori/yazi`)
  })

  it('anasayfa yolu index.html olarak korunur', () => {
    expect(liveFrameSrc(T, 'index.html')).toBe(`/admin/api/live/${T}/index.html`)
  })
})

describe('livePathFromReady', () => {
  const T = 'a'.repeat(24)

  it('yol-tabanli jeton adresinden yolu cikarir', () => {
    expect(livePathFromReady(`/admin/api/live/${T}/hizmetler`)).toBe('hizmetler')
  })

  it('alt dizinli yol cikarilir', () => {
    expect(livePathFromReady(`/admin/api/live/${T}/kategori/yazi`)).toBe('kategori/yazi')
  })

  it('ilk yukleme adresi yol sayilmaz (yoksa her kayitta ana sayfa)', () => {
    expect(livePathFromReady(`/admin/api/themes_live_frame.php?t=${T}`)).toBe('')
  })

  it('jeton kokunden yol cikmaz', () => {
    expect(livePathFromReady(`/admin/api/live/${T}/`)).toBe('')
  })

  it('gecersiz jeton bicimi reddedilir', () => {
    expect(livePathFromReady('/admin/api/live/ZZZ/hizmetler')).toBe('')
  })
})

describe('readEditorState/writeEditorState', () => {
  const KEY = 'hayos-test-preview'

  it('eski kaydi ({file, page}) bayraksiz okur', () => {
    window.sessionStorage.setItem(KEY, JSON.stringify({ file: 'assets/css/site.css', page: 'hizmetler.html' }))
    expect(readEditorState(KEY)).toEqual({ file: 'assets/css/site.css', page: 'hizmetler.html', live: false, inspect: false })
  })

  it('canli/incele bayraklari korunur (yenilemede onizleme ve Incele geri gelir)', () => {
    writeEditorState(KEY, { file: 'assets/css/site.css', page: 'hizmetler.html', live: true, inspect: true })
    expect(readEditorState(KEY)).toEqual({ file: 'assets/css/site.css', page: 'hizmetler.html', live: true, inspect: true })
  })

  it('bos kayit varsayilana duser', () => {
    window.sessionStorage.removeItem(KEY)
    expect(readEditorState(KEY)).toEqual({ file: '', page: '', live: false, inspect: false })
  })

  it('bozuk kayit varsayilana duser', () => {
    window.sessionStorage.setItem(KEY, '{bozuk')
    expect(readEditorState(KEY)).toEqual({ file: '', page: '', live: false, inspect: false })
  })
})

describe('pickTrailLevel jenerik kanca atlama', () => {
  // Gercek vaka: hero dolgusuna tiklaninca iz [div.wrap, section.hero-pr]
  // gelir; .wrap sayfada 18 kez eslesir, .hero-pr 1 kez. Beklenti: hero-pr.
  const css = `.wrap{
  max-width: 1200px;
}
.hero-pr{
  padding: 40px;
}
.btn{
  display: inline-block;
}
`
  const trail = [
    { tag: 'div', id: '', classes: ['wrap'] },
    { tag: 'section', id: '', classes: ['hero-pr'] },
  ]
  const counts = { '.wrap': 18, div: 30, '.hero-pr': 1, section: 4 }

  it('jenerik duzeyi atlayip bilesen duzeyine gider (wrap -> hero-pr)', () => {
    const pick = pickTrailLevel(css, trail, counts)
    expect(pick?.hit.label).toBe('.hero-pr')
    expect(pick?.level).toBe(1)
  })

  it('ozgun ilk duzeyde durur (btn sayfada 5 kez)', () => {
    const pick = pickTrailLevel(css, [{ tag: 'a', id: '', classes: ['btn'] }], { '.btn': 5, a: 12 })
    expect(pick?.hit.label).toBe('.btn')
    expect(pick?.level).toBe(0)
  })

  it('esikte durur (8), esik ustunde atlar (9)', () => {
    expect(pickTrailLevel(css, [{ tag: 'a', id: '', classes: ['btn'] }], { '.btn': 8, a: 12 })?.level).toBe(0)
    expect(pickTrailLevel(css, [{ tag: 'a', id: '', classes: ['btn'] }, { tag: 'div', id: '', classes: ['hero-pr'] }], { '.btn': 9, a: 12, '.hero-pr': 1, div: 30 })?.level).toBe(1)
  })

  it('sayim yoksa (eski denetci) ilk isabette durur', () => {
    const pick = pickTrailLevel(css, trail, {})
    expect(pick?.hit.label).toBe('.wrap')
    expect(pick?.level).toBe(0)
  })

  it('hic isabet yoksa null doner', () => {
    expect(pickTrailLevel(css, [{ tag: 'article', id: '', classes: ['yok'] }], { '.yok': 0, article: 0 })).toBeNull()
  })

  it('ham tiklamadan (sinifsiz h1) etiket kuralina gider', () => {
    const withH1 = `h1, h2{
  margin: 0;
}
${css}`
    const pick = pickTrailLevel(withH1, [{ tag: 'h1', id: '', classes: [] }], { h1: 2 })
    expect(pick?.hit.label).toBe('h1')
  })
})

describe('normalizeInspectTrail/normalizeInspectCounts', () => {
  it('gecersiz girdileri eler', () => {
    expect(normalizeInspectTrail(null)).toEqual([])
    expect(normalizeInspectTrail([{ tag: 'div', id: 'x y', classes: ['a', 1, 'b/c'] }])).toEqual([
      { tag: 'div', id: '', classes: ['a'] },
    ])
    expect(normalizeInspectCounts(null)).toEqual({})
    const longKey = 'x'.repeat(70)
    expect(normalizeInspectCounts({ '.a': 3, '.b': -1, '.c': 'x', [longKey]: 1 })).toEqual({ '.a': 3 })
  })
})

describe('resolveStoredPreviewPage', () => {
  const files = [{ path: 'page.html' }, { path: 'hizmetler.html' }, { path: 'kitap-detay.html' }]

  it('dosya aynen gecer', () => {
    expect(resolveStoredPreviewPage('hizmetler.html', files)).toBe('hizmetler.html')
  })

  it('uzantisiz cerceve yolunu dosyaya cozer (hizmetler -> hizmetler.html)', () => {
    expect(resolveStoredPreviewPage('hizmetler', files)).toBe('hizmetler.html')
  })

  it('sorgu/parcayi kirpip cozer', () => {
    expect(resolveStoredPreviewPage('kitap-detay.html?id=seo', files)).toBe('kitap-detay.html')
    expect(resolveStoredPreviewPage('hizmetler#y=120', files)).toBe('hizmetler.html')
  })

  it('listede yoksa bosa duser (422 yerine varsayilan sayfa)', () => {
    expect(resolveStoredPreviewPage('yok', files)).toBe('')
    expect(resolveStoredPreviewPage('', files)).toBe('')
    expect(resolveStoredPreviewPage('hizmetler.html', [])).toBe('')
  })
})

describe('livePathForTemplate', () => {
  it('sayfa sablonu canli yola cevrilir', () => {
    expect(livePathForTemplate('hizmetler.html')).toBe('hizmetler.html')
  })

  it('anasayfa sablonu canli yola cevrilir', () => {
    expect(livePathForTemplate('index.html')).toBe('index.html')
  })

  it('blok dosyasi canli yola cevrilir', () => {
    expect(livePathForTemplate('blocks/footer.html')).toBe('blocks/footer.html')
  })

  it('CSS/JS yolu canli yol olmaz (yoksa stil dosyasi sayfa sanilir)', () => {
    expect(livePathForTemplate('assets/css/site.css')).toBe('')
  })

  it('bos yol canli yol olmaz', () => {
    expect(livePathForTemplate('')).toBe('')
  })
})
