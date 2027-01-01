import { Link } from 'react-router-dom'
import { Eye, History, Loader2, Plus, Save, Search, Send, X } from 'lucide-react'
import MediaPicker from '@/components/shared/media-picker'
import { CodeEditor } from '@/components/shared/code-editor'
import { RichTextEditor, UnsavedDialog } from '@/components/shared/rich-text-editor'
import { SchedulePicker } from '@/components/shared/schedule-picker'
import { SeoScorePanel } from '@/components/shared/seo-score-panel'
import { SeoGuardrailsPanel } from '@/components/shared/seo-guardrails-panel'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs'
import { Textarea } from '@/components/ui/textarea'
import { PageBody, PageHeader, LoadingState, ErrorState } from '@/components/shared/page'
import { RevisionsDialog } from './revisions-dialog'
import { usePageEditor } from './use-page-editor'
import { purposeNote, slugifyTr, type PagePurpose, type PageStatus } from './page-editor-utils'
import { pt } from '@/lib/i18n'

export default function PageEditorPage() {
  const {
    isNew, pageId, navigate, notFound,
    revisionsOpen, setRevisionsOpen, tab, setTab,
    page, revisions, allPages,
    title, setTitle, slug, setSlug, short, setShort,
    body, setBody, status, setStatus, template, setTemplate,
    purpose, setPurpose,
    coverImage, setCoverImage, coverAlt, setCoverAlt,
    descr, setDescr, faqItems, setFaqItems,
    scheduledAt, setScheduledAt, metaTitle, setMetaTitle, metaDescr, setMetaDescr,
    ogImage, setOgImage, noIndex, setNoIndex,
    heroTitle, setHeroTitle, heroSubtitle, setHeroSubtitle,
    ctaShow, setCtaShow, ctaTitle, setCtaTitle, ctaText, setCtaText, ctaButton, setCtaButton, ctaLink, setCtaLink,
    parentId, setParentId, sortOrder, setSortOrder,
    slugTouched, setSlugTouched, slugEditing, setSlugEditing,
    blocker, slugOk, submitSave,
    save, preview,
    words, isDoc, docParts, setDocInner, seo, guardrails,
  } = usePageEditor()

  if (page.isLoading) return <PageBody><LoadingState /></PageBody>
  if (page.error) return <PageBody><ErrorState error={page.error} retry={() => void page.refetch()} /></PageBody>

  if (notFound) {
    return (
      <PageBody>
        <div className="flex min-h-48 flex-col items-center justify-center gap-3 rounded-lg border border-dashed border-border p-8 text-center">
          <p className="text-muted-foreground">{pt('sayfa_bulunamadi')}</p>
          <Button variant="outline" onClick={() => navigate('/pages')}>{pt('sayfalara_don')}</Button>
        </div>
      </PageBody>
    )
  }

  return (
    <PageBody>
      <PageHeader
        title={isNew ? pt('yeni_sayfa') : pt('sayfayi_duzenle')}
        action={
          <div className="flex flex-wrap gap-2">
            <Button variant="outline" asChild><Link to="/pages"><X aria-hidden="true" />{pt('kapat')}</Link></Button>
            <Button variant="outline" onClick={() => setRevisionsOpen(true)} disabled={!pageId}><History aria-hidden="true" />{pt('revizyonlar')}</Button>
            <Button variant="outline" onClick={() => preview.mutate()} disabled={preview.isPending}>{preview.isPending ? <Loader2 className="animate-spin" aria-hidden="true" /> : <Eye aria-hidden="true" />}{pt('onizleme')}</Button>
            <Button onClick={submitSave} disabled={save.isPending}>{save.isPending ? <Loader2 className="animate-spin" aria-hidden="true" /> : status === 'published' ? <Send aria-hidden="true" /> : <Save aria-hidden="true" />}{status === 'published' ? pt('yayinla') : pt('kaydet')}</Button>
          </div>
        }
      />
      <div className="grid gap-[13px] lg:grid-cols-[minmax(0,1fr)_18rem]">
        <div className="space-y-[13px]">
          <Card className="shadow-none"><CardContent className="space-y-[13px]">
          <div className="space-y-[5px]">
          <div className="space-y-2">
              <Label htmlFor="title">{pt('baslik')}</Label>
              <Input
                id="title"
                value={title}
                aria-invalid={title.trim() === ''}
                onChange={(e) => {
                  const next = e.target.value
                  setTitle(next)
                  if (isNew && !slugTouched) setSlug(slugifyTr(next))
                }}
              />
              {title.trim() === '' ? <p role="alert" className="text-sm text-destructive">{pt('baslik_zorunludur')}</p> : null}
            </div>
            <div className="space-y-2">
              <div className="flex flex-wrap items-center gap-[5px] text-xs">{slug.trim() === '' ? <span className="min-w-0 flex-1 truncate font-mono text-muted-foreground">{window.location.origin}/…</span> : <a href={`${window.location.origin}/${slug.trim()}`} target="_blank" rel="noreferrer" title={pt('sayfayi_yeni_sekmede_ac')} className="min-w-0 flex-1 truncate font-mono text-muted-foreground hover:text-foreground hover:underline">{window.location.origin}/{slug.trim()}</a>}<Button type="button" variant="outline" size="xs" onClick={() => setSlugEditing((value) => !value)}>{slugEditing ? pt('kapat') : pt('duzenle')}</Button></div>
              {slugEditing ? <div className="space-y-1"><Input id="slug" aria-label="Slug" aria-invalid={!slugOk} value={slug} onChange={(e) => { setSlug(e.target.value); setSlugTouched(true) }} onPaste={(e) => { e.preventDefault(); const el = e.currentTarget; const text = e.clipboardData.getData('text'); const start = el.selectionStart ?? el.value.length; const end = el.selectionEnd ?? el.value.length; setSlug(slugifyTr(el.value.slice(0, start) + text + el.value.slice(end))); setSlugTouched(true) }} onBlur={() => { const clean = slugifyTr(slug); if (clean !== slug) setSlug(clean) }} />{!slugOk ? <p role="alert" className="text-sm text-destructive">{pt('slug_kural')}</p> : null}</div> : null}
            </div>
            </div>


          <div className="space-y-2">
              <Label htmlFor="short">{pt('kisa_aciklama_2')}</Label>
              <Input id="short" value={short} maxLength={120} onChange={(e) => setShort(e.target.value)} />
            </div>
          <div className="space-y-2">
            <Label htmlFor="descr">{pt('meta_aciklama')}</Label>
            <Textarea id="descr" rows={2} maxLength={200} value={descr} onChange={(e) => setDescr(e.target.value)} />
          </div>

          </CardContent></Card>
          <Card className="shadow-none"><CardContent>
            <Tabs value={tab} onValueChange={setTab}>
              <TabsList><TabsTrigger value="visual">{pt('editor')}</TabsTrigger><TabsTrigger value="code">{pt('kod')}</TabsTrigger></TabsList>
              <TabsContent value="visual" className="mt-[5px] space-y-2">
                {isDoc
                  ? <RichTextEditor key={`doc-${pageId}`} id="body" label={pt('sayfa_icerigi')} value={docParts?.inner ?? ''} onChange={(html) => setDocInner(html)} />
                  : <RichTextEditor id="body" label={pt('sayfa_icerigi')} value={body} onChange={(html) => setBody(html)} />}
                <p className="text-xs text-muted-foreground">{pt('okuma_suresi', { kelime: words, dk: Math.max(1, Math.ceil(words / 220)) })}</p>
              </TabsContent>
              <TabsContent value="code" className="mt-[5px] space-y-2">
                <CodeEditor id="body-code" value={body} onChange={(value) => setBody(value)} fixedHeight={500} />
                <p className="text-xs text-muted-foreground">{words} kelime.</p>
              </TabsContent>

            </Tabs>
          </CardContent></Card>
          <Card className="shadow-none"><CardHeader><CardTitle>{pt('blok_sss')}</CardTitle></CardHeader><CardContent className="space-y-4">
            {faqItems.map((item, index) => (
              <div key={item._uid} className="space-y-3 rounded-md border border-border p-3">
                <div className="grid gap-3 sm:grid-cols-[1fr_auto]">
                  <div className="min-w-0 space-y-2">
                    <Label htmlFor={`faq-q-${item._uid}`}>Soru {index + 1}</Label>
                    <Input id={`faq-q-${item._uid}`} value={item.q} maxLength={200} onChange={(e) => setFaqItems((cur) => cur.map((f) => f._uid === item._uid ? { ...f, q: e.target.value } : f))} />
                  </div>
                  <Button type="button" variant="ghost" size="icon" className="mt-6" onClick={() => setFaqItems((cur) => cur.filter((f) => f._uid !== item._uid))} aria-label={`${index + 1}. soruyu sil`}><X aria-hidden="true" /></Button>
                </div>
                <div className="space-y-2">
                  <Label htmlFor={`faq-a-${item._uid}`}>{pt('cevap')}</Label>
                  <Textarea id={`faq-a-${item._uid}`} rows={2} value={item.a} maxLength={2000} onChange={(e) => setFaqItems((cur) => cur.map((f) => f._uid === item._uid ? { ...f, a: e.target.value } : f))} />
                </div>
              </div>
            ))}
            {faqItems.length < 10 ? <Button type="button" variant="outline" size="sm" onClick={() => setFaqItems((cur) => [...cur, { _uid: crypto.randomUUID(), q: '', a: '' }])}><Plus aria-hidden="true" />{pt('soru_ekle')}</Button> : null}
          </CardContent></Card>
          <Card className="shadow-none"><CardHeader><CardTitle>{pt('hero_bolumu')}</CardTitle></CardHeader><CardContent className="space-y-4"><div className="space-y-2"><Label htmlFor="hero_title">{pt('ust_baslik')}</Label><Input id="hero_title" value={heroTitle} maxLength={200} placeholder={pt('hero_bos_baslik')} onChange={(e) => setHeroTitle(e.target.value)} /></div><div className="space-y-2"><Label htmlFor="hero_subtitle">{pt('ust_aciklama')}</Label><Textarea id="hero_subtitle" rows={2} maxLength={300} value={heroSubtitle} placeholder={pt('hero_bos_aciklama')} onChange={(e) => setHeroSubtitle(e.target.value)} /></div><p className="text-xs text-muted-foreground">{pt('hero_aciklama_uzun')}</p></CardContent></Card>
          <Card className="shadow-none"><CardHeader><CardTitle>{pt('cta_kutusu')}</CardTitle></CardHeader><CardContent className="space-y-4"><div className="flex items-center gap-2"><input type="checkbox" id="cta_show" checked={ctaShow} onChange={(e) => setCtaShow(e.target.checked)} /><Label htmlFor="cta_show" className="font-normal">{pt('kutuyu_goster')}</Label></div><div className="space-y-2"><Label htmlFor="cta_title">{pt('baslik')}</Label><Input id="cta_title" value={ctaTitle} maxLength={200} placeholder={pt('cta_bos_baslik')} onChange={(e) => setCtaTitle(e.target.value)} /></div><div className="space-y-2"><Label htmlFor="cta_text">{pt('aciklama')}</Label><Textarea id="cta_text" rows={2} maxLength={300} value={ctaText} placeholder={pt('cta_bos_aciklama')} onChange={(e) => setCtaText(e.target.value)} /></div><div className="space-y-2"><Label htmlFor="cta_button">{pt('dugme_yazisi')}</Label><Input id="cta_button" value={ctaButton} maxLength={80} placeholder={pt('cta_bos_dugme')} onChange={(e) => setCtaButton(e.target.value)} /></div><div className="space-y-2"><Label htmlFor="cta_link">{pt('dugme_baglantisi')}</Label><Input id="cta_link" value={ctaLink} maxLength={255} placeholder={pt('cta_bos_baglanti')} list="hayos-cta-urls" onChange={(e) => setCtaLink(e.target.value)} /></div><datalist id="hayos-cta-urls"><option value="/">{pt('anasayfa')}</option>{(allPages.data ?? []).map((p) => <option key={p.id} value={`/${p.slug}`}>{p.title}</option>)}</datalist><p className="text-xs text-muted-foreground">{pt('cta_bos_metin')}</p></CardContent></Card>
        </div>
        <aside className="space-y-[13px]">
          <Card className="shadow-none"><CardContent className="space-y-4"><div className="space-y-2"><Label htmlFor="status">{pt('durum')}</Label><Select value={status} onValueChange={(value) => setStatus(value as PageStatus)}><SelectTrigger id="status" className="w-full" aria-label={pt('durum')}><SelectValue placeholder={pt('durum_secin')} /></SelectTrigger><SelectContent><SelectItem value="draft">{pt('taslak')}</SelectItem><SelectItem value="published">{status === 'published' ? pt('yayinda') : pt('hemen_yayinla')}</SelectItem><SelectItem value="scheduled">{pt('planla')}</SelectItem>{status === 'archived' ? <SelectItem value="archived">{pt('arsiv')}</SelectItem> : null}</SelectContent></Select></div>{status === 'scheduled' ? <div className="border-t border-border pt-4"><SchedulePicker value={scheduledAt} onChange={setScheduledAt} /></div> : null}<div className="space-y-2"><Label htmlFor="template">{pt('sablon')}</Label><Select value={template} onValueChange={setTemplate}><SelectTrigger id="template" className="w-full"><SelectValue /></SelectTrigger><SelectContent><SelectItem value="standard">{pt('standart')}</SelectItem><SelectItem value="document">{pt('tam_belge_html')}</SelectItem></SelectContent></Select></div><div className="space-y-2"><Label htmlFor="purpose">{pt('sayfa_amaci')}</Label><Select value={purpose} onValueChange={(value) => setPurpose(value as PagePurpose)}><SelectTrigger id="purpose" className="w-full"><SelectValue /></SelectTrigger><SelectContent><SelectItem value="normal">{pt('standart')}</SelectItem><SelectItem value="home">{pt('anasayfa')}</SelectItem><SelectItem value="posts">{pt('yazilar_listesi')}</SelectItem><SelectItem value="checkout">{pt('odeme')}</SelectItem><SelectItem value="privacy">{pt('gizlilik_politikasi_2')}</SelectItem><SelectItem value="terms">{pt('sartlar_ve_kosullar_2')}</SelectItem><SelectItem value="distance">{pt('mesafeli_satis')}</SelectItem></SelectContent></Select><p className="text-xs text-muted-foreground">{purposeNote(purpose)}</p></div><div className="space-y-2"><Label htmlFor="parent">{pt('ust_sayfa')}</Label><Select value={String(parentId)} onValueChange={(v) => setParentId(Number(v))}><SelectTrigger id="parent" className="w-full"><SelectValue /></SelectTrigger><SelectContent><SelectItem value="0">{pt('yok_ana_duzey')}</SelectItem>{(allPages.data ?? []).filter((p) => p.id !== pageId).map((p) => <SelectItem key={p.id} value={String(p.id)}>{p.path ?? p.slug}</SelectItem>)}</SelectContent></Select></div><div className="space-y-2"><Label htmlFor="sort_order">{pt('siralama')}</Label><Input id="sort_order" type="number" value={sortOrder} onChange={(e) => setSortOrder(Number(e.target.value) || 0)} /></div></CardContent></Card>
          <Card className="shadow-none"><CardHeader><CardTitle className="flex items-center gap-2"><Search className="size-4" />SEO</CardTitle></CardHeader><CardContent className="space-y-4">
            <div className="space-y-2">
              <Label htmlFor="meta_title">{pt('meta_baslik')}</Label>
              <Input id="meta_title" value={metaTitle} maxLength={200} placeholder={pt('meta_baslik_bos')} onChange={(e) => setMetaTitle(e.target.value)} />
            </div>
            <div className="space-y-2">
              <Label htmlFor="meta_description">{pt('meta_aciklama')}</Label>
              <Textarea id="meta_description" rows={2} value={metaDescr} maxLength={200} placeholder={pt('meta_aciklama_bos')} onChange={(e) => setMetaDescr(e.target.value)} />
            </div>
            <div className="space-y-2">
              <Label htmlFor="og_image">OG image</Label>
              <MediaPicker inputId="og_image" value={ogImage} onChange={(value) => setOgImage(value)} />
            </div>
            <div className="space-y-2">
              <Label htmlFor="cover_image">{pt('kapak_gorseli')}</Label>
              <MediaPicker inputId="cover_image" value={coverImage} onChange={(value) => setCoverImage(value)} />
            </div>
            <div className="space-y-2">
              <Label htmlFor="cover_alt">{pt('kapak_alt_metni')}</Label>
              <Input id="cover_alt" value={coverAlt} maxLength={200} placeholder={pt('kapak_alt_min')} onChange={(e) => setCoverAlt(e.target.value)} />
            </div>
            <div className="flex items-center gap-2 pt-1">
              <input type="checkbox" id="no_index" checked={noIndex} onChange={(e) => setNoIndex(e.target.checked)} />
              <Label htmlFor="no_index" className="font-normal">No-index</Label>
            </div>
            <SeoGuardrailsPanel issues={guardrails} />
            <SeoScorePanel result={seo} />
          </CardContent></Card>
        </aside>
      </div>
      <UnsavedDialog blocker={blocker} />
      <RevisionsDialog open={revisionsOpen} setOpen={setRevisionsOpen} pageId={pageId} revisions={revisions.data} loading={revisions.isLoading} />
    </PageBody>
  )
}
