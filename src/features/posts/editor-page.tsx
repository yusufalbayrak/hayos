import { useEffect, useMemo, useRef, useState } from 'react'
import { Link, useBlocker, useNavigate, useParams } from 'react-router-dom'
import { useMutation, useQuery, useQueryClient, type UseMutationResult } from '@tanstack/react-query'
import { zodResolver } from '@hookform/resolvers/zod'
import { useFieldArray, useForm, useWatch, type FieldErrors } from 'react-hook-form'
import { z } from 'zod'
import { Eye, History, Loader2, Plus, Save, Send, X, Search } from 'lucide-react'
import { api } from '@/lib/api/client'
import type { Category, PostDetail } from '@/lib/api/types'
import MediaPicker from '@/components/shared/media-picker'
import { CodeEditor } from '@/components/shared/code-editor'
import { RichTextEditor, UnsavedDialog } from '@/components/shared/rich-text-editor'
import { SchedulePicker } from '@/components/shared/schedule-picker'
import { SeoScorePanel } from '@/components/shared/seo-score-panel'
import { scoreSeo, type SeoResult } from '@/lib/seo-score'
import { SeoGuardrailsPanel } from '@/components/shared/seo-guardrails-panel'
import { checkGuardrails } from '@/lib/seo-guardrails'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs'
import { Textarea } from '@/components/ui/textarea'
import { toast } from 'sonner'
import { ErrorState, LoadingState, PageBody, PageHeader } from '@/components/shared/page'
import { CategorySelector } from '@/components/shared/category-selector'
import { pt } from '@/lib/i18n'
import { formatWhen } from '@/lib/format-date'

const schema = z.object({
  title: z.string().trim().min(1, pt('baslik_zorunludur')).max(200),
  slug: z.string().trim().min(1, 'Slug zorunludur.').regex(/^[a-z0-9]+(?:-[a-z0-9]+)*$/, pt('slug_yalnizca_kucuk_harf_sayi_ve_tire_ic')),
  short: z.string().max(120), descr: z.string().max(200), category_id: z.number().nullable(),
  cover_alt: z.string().max(200), cover_image: z.string().max(200),
  ozet: z.string(), body: z.string(),
  faq: z.array(z.object({ q: z.string().max(200), a: z.string().max(2000) })).max(10),
  published_at: z.string().optional(),
  meta_title: z.string().max(200).optional(),
  meta_description: z.string().max(200).optional(),
  og_image: z.string().max(200).optional(),
  no_index: z.boolean(),
})
type FormValues = z.infer<typeof schema>
type FaqItem = FormValues['faq'][number]
type Target = 'draft' | 'published' | 'scheduled'
const emptyValues: FormValues = { title: '', slug: '', short: '', descr: '', category_id: null, cover_alt: '', cover_image: '', ozet: '', body: '', faq: [], published_at: '', meta_title: '', meta_description: '', og_image: '', no_index: false }
const wordCount = (value: string) => { const text = value.replace(/<[^>]*>/g, ' ').replace(/&[a-z]+;/gi, ' '); return text.trim() === '' ? 0 : text.trim().split(/\s+/u).length }
const toSlug = (value: string): string => value.trim().toLocaleLowerCase('tr').replace(/[şçğöüı]/g, (ch) => ({ ş: 's', ç: 'c', ğ: 'g', ö: 'o', ü: 'u', ı: 'i' })[ch] ?? ch).replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '')
const toFaqItems = (post: PostDetail): FaqItem[] => (post.faq ?? []).map(([q, a]) => q && a ? { q, a } : null).filter(Boolean) as FaqItem[]
const toFaqTuple = (values: FormValues) => values.faq.filter((item) => item.q.trim() !== '' && item.a.trim() !== '').map((item) => [item.q.trim(), item.a.trim()] as [string, string])
// SEO puani olculur, elle girilmez: form degerlerinden o an hesaplanir.
const toSeoScore = (values: FormValues): SeoResult => scoreSeo({
  title: values.title, slug: values.slug, descr: values.descr,
  metaDescription: values.meta_description, short: values.short, ozet: values.ozet,
  body: values.body, coverImage: values.cover_image, coverAlt: values.cover_alt,
  ogImage: values.og_image, faqCount: toFaqTuple(values).length,
})
const toValues = (post: PostDetail): FormValues => ({ title: post.title ?? '', slug: post.slug ?? '', short: post.short ?? '', descr: post.descr ?? '', category_id: post.category_id ?? null, cover_alt: post.cover_alt ?? '', cover_image: post.cover_image ?? '', ozet: post.ozet ?? '', body: post.body ?? '', faq: toFaqItems(post), published_at: post.published_at ? post.published_at.slice(0, 16).replace(' ', 'T') : '', meta_title: post.meta_title ?? '', meta_description: post.meta_description ?? '', og_image: post.og_image ?? '', no_index: Boolean(post.no_index) })
// Dogrulama hatalarinda ilk mesaji bulur (ref anahtari DOM'dur, atlanir).
const firstErrorMessage = (errors: unknown): string | null => {
  if (!errors || typeof errors !== 'object') return null
  const record = errors as Record<string, unknown>
  if (typeof record.message === 'string' && record.message !== '') return record.message
  for (const [key, value] of Object.entries(record)) {
    if (key === 'ref') continue
    const found = firstErrorMessage(value)
    if (found) return found
  }
  return null
}

export default function EditorPage() {
  const { id } = useParams()
  const postId = Number(id ?? 0)
  const navigate = useNavigate()
  const client = useQueryClient()
  const [target, setTarget] = useState<Target>('draft')
  const [slugEditing, setSlugEditing] = useState(false)
  const [revisionsOpen, setRevisionsOpen] = useState(false)
  const lastAutosave = useRef('')
  const loadedPostKey = useRef<string | null>(null)
  const autosaveSnapshot = useRef('')
  const form = useForm<FormValues>({ resolver: zodResolver(schema), defaultValues: emptyValues })
  const faqFields = useFieldArray({ control: form.control, name: 'faq' })
  const post = useQuery({ queryKey: ['post', postId], enabled: postId > 0, queryFn: () => api.get<{ post: PostDetail }>(`posts_get.php?id=${postId}`).then((response) => response.post) })
  const revisions = useQuery({ queryKey: ['post', postId, 'revisions'], enabled: postId > 0 && revisionsOpen, queryFn: () => api.get<{ revisions: Revision[] }>(`revisions.php?action=list&id=${postId}`).then((response) => response.revisions) })
  // Kategori adı çözümleme: kayıt hem id hem adla tutulur; kaydetmede ikisi birlikte gider.
  // Yoksa sayı id ad kolonunu ezer, otomatik kayıt ise boşaltırdı.
  const categories = useQuery({ queryKey: ['categories'], queryFn: () => api.get<{ categories: Category[] }>('categories_list.php').then((response) => response.categories), staleTime: 5 * 60 * 1000 })
  const categoryName = (id: number | null): string => categories.data?.find((c) => c.id === id)?.name ?? ''
  const blocker = useBlocker(form.formState.isDirty)

  useEffect(() => {
    if (!post.data) return
    // NOT: form yalnızca yeni bir kayıt sürümü geldiğinde sıfırlanır.
    // Yoksa autosave/query dönüşü arasına yazılanlar silinirdi.
    const key = `${post.data.id}@${post.data.updated_at}`
    if (loadedPostKey.current === key) return
    loadedPostKey.current = key
    form.reset(toValues(post.data))
    setTarget(post.data.status === 'scheduled' ? 'scheduled' : post.data.status === 'published' ? 'published' : 'draft')
  }, [form, post.data])

  const save = useMutation({
    mutationFn: (values: FormValues) => savePost(values, postId, target, categoryName(values.category_id), toSeoScore(values).score),
    onSuccess: (response) => {
      form.reset(form.getValues())
      toast.success(target === 'published' ? pt('yazi_yayinlandi') : target === 'scheduled' ? pt('yazi_planlandi') : pt('taslak_kaydedildi'))
      void client.invalidateQueries({ queryKey: ['posts'] })
      void client.invalidateQueries({ queryKey: ['post', postId] })
      if (!postId) navigate(`/posts/${response.id}`, { replace: true })
    },
    onError: (error: Error) => toast.error(error.message),
  })
  const preview = useMutation({
    mutationFn: (values: FormValues) => api.post<{ preview: string }>('preview.php', { ...values, faq: toFaqTuple(values) }),
    onSuccess: (response) => { window.open(`/admin/preview-view.php?p=${encodeURIComponent(response.preview)}`, '_blank', 'noopener,noreferrer') },
    onError: (error: Error) => toast.error(error.message),
  })
  const autosaveRef = useRef<UseMutationResult<{ id: number; saved_at: string }, Error, FormValues>>(null as never)
  const timerRef = useRef(0)
  const autosave = useMutation({
    mutationFn: (values: FormValues) => {
      // Bu anki değerlerin anlık görüntüsünü tut: onSuccess bu varlıkla
      // karşılaştırarak istek havada iken yazılanları "temiz" saymaz.
      autosaveSnapshot.current = JSON.stringify(values)
      return api.post<{ id: number; saved_at: string }>('posts_autosave.php', { ...values, category: categoryName(values.category_id), id: postId || undefined, faq: toFaqTuple(values), seo_score: toSeoScore(values).score })
    },
    onSuccess: (response) => {
      lastAutosave.current = response.saved_at
      // Gönderilen değerler hâlâ formdakiyle aynıysa temiz işaretle.
      // Fark varsa o tuşlar sunucuya ulaşmadı: isDirty korunur ve yeniden kuyruğa alınır.
      const unchanged = autosaveSnapshot.current === JSON.stringify(form.getValues())
      if (unchanged) {
        form.reset(form.getValues())
      } else {
        window.clearTimeout(timerRef.current)
        timerRef.current = window.setTimeout(() => {
          const mutation = autosaveRef.current
          if (!mutation.isPending && form.formState.isDirty && form.formState.isValid) mutation.mutate(form.getValues())
        }, 1000)
      }
      if (!postId && response.id) navigate(`/posts/${response.id}`, { replace: true })
    },
    onError: (error: Error) => toast.error(pt('otomatik_kayit_basarisiz') + error.message),
  })
  const bodyValue = useWatch({ control: form.control, name: 'body' })
  const watchedTitle = useWatch({ control: form.control, name: 'title' })
  const watchedSlug = useWatch({ control: form.control, name: 'slug' })
  const watchedDescr = useWatch({ control: form.control, name: 'descr' })
  const watchedCoverImage = useWatch({ control: form.control, name: 'cover_image' })
  const watchedCoverAlt = useWatch({ control: form.control, name: 'cover_alt' })
  const watchedOzet = useWatch({ control: form.control, name: 'ozet' })
  const watchedMetaDescr = useWatch({ control: form.control, name: 'meta_description' })
  const watchedMetaTitle = useWatch({ control: form.control, name: 'meta_title' })
  const watchedNoIndex = useWatch({ control: form.control, name: 'no_index' })
  const watchedOgImage = useWatch({ control: form.control, name: 'og_image' })
  const watchedFaq = useWatch({ control: form.control, name: 'faq' })

  const seo = scoreSeo({
    title: watchedTitle ?? '', slug: watchedSlug ?? '', descr: watchedDescr ?? '',
    metaDescription: watchedMetaDescr, short: useWatch({ control: form.control, name: 'short' }) ?? '', ozet: watchedOzet ?? '',
    body: bodyValue ?? '', coverImage: watchedCoverImage, coverAlt: watchedCoverAlt ?? '',
    ogImage: watchedOgImage, faqCount: watchedFaq?.filter((f) => f.q.trim() !== '' && f.a.trim() !== '').length ?? 0,
  })
const guardrails = checkGuardrails({
    title: watchedTitle ?? '', metaTitle: watchedMetaTitle ?? '', descr: watchedDescr ?? '',
    metaDescription: watchedMetaDescr ?? '', slug: watchedSlug ?? '', body: bodyValue ?? '',
    coverImage: watchedCoverImage, coverAlt: watchedCoverAlt ?? '', noIndex: Boolean(watchedNoIndex),
  })
  const words = useMemo(() => wordCount(bodyValue ?? ''), [bodyValue])
  autosaveRef.current = autosave
  useEffect(() => {
    // Degisiklik aboneligi: tum formu izlemeden (re-render yok) debounce'lu kayit.
    // Yeni yazida da calisir: backend id'siz cagrida taslak olusturur, onSuccess URL'yi replace eder.
    const subscription = form.watch(() => {
      window.clearTimeout(timerRef.current)
      timerRef.current = window.setTimeout(() => {
        const mutation = autosaveRef.current
        if (!mutation.isPending && form.formState.isDirty && form.formState.isValid) mutation.mutate(form.getValues())
      }, 2500)
    })
    return () => { subscription.unsubscribe(); window.clearTimeout(timerRef.current) }
  }, [form, postId])
  useEffect(() => {
    if (postId) return
    if (form.formState.dirtyFields.slug) return
    const slug = toSlug(watchedTitle ?? '')
    if (slug && form.getValues('slug') !== slug) form.setValue('slug', slug, { shouldValidate: true })
  }, [form, postId, watchedTitle, form.formState.dirtyFields.slug])

  if (post.isLoading) return <PageBody><LoadingState /></PageBody>
  if (post.error) return <PageBody><ErrorState error={post.error} retry={() => void post.refetch()} /></PageBody>
  const register = <K extends keyof FormValues>(name: K) => form.register(name)
  const saveCurrent = form.handleSubmit((data) => save.mutate(data), (errors: FieldErrors<FormValues>) => {
    toast.error(firstErrorMessage(errors) ?? pt('formda_eksik_ya_da_hatali_alan_var_kirmi'))
  })
  const previewCurrent = form.handleSubmit((data) => preview.mutate(data), (errors: FieldErrors<FormValues>) => {
    toast.error(firstErrorMessage(errors) ?? pt('onizleme_icin_formdaki_hatali_alanlari_d'))
  })

  return <PageBody>
    <PageHeader title={postId ? pt('yaziyi_duzenle') : pt('yeni_yazi')} action={<div className="flex flex-wrap gap-2"><Button variant="outline" asChild><Link to="/posts"><X aria-hidden="true" />{pt('kapat')}</Link></Button><Button variant="outline" onClick={() => setRevisionsOpen(true)} disabled={!postId}><History aria-hidden="true" />{pt('revizyonlar')}</Button><Button variant="outline" onClick={previewCurrent} disabled={preview.isPending}>{preview.isPending ? <Loader2 className="animate-spin" aria-hidden="true" /> : <Eye aria-hidden="true" />}{pt('onizleme_btn')}</Button><Button onClick={saveCurrent} disabled={save.isPending}>{save.isPending ? <Loader2 className="animate-spin" aria-hidden="true" /> : target === 'published' ? <Send aria-hidden="true" /> : <Save aria-hidden="true" />}{target === 'published' ? pt('yayinla') : pt('kaydet')}</Button></div>} />
    <form className="grid gap-[13px] lg:grid-cols-[minmax(0,1fr)_18rem]" onSubmit={saveCurrent}>
      <div className="space-y-[13px]"><Card className="shadow-none"><CardContent className="space-y-[13px]"><div className="space-y-[5px]"><Field label={pt("baslik")} id="title" error={form.formState.errors.title?.message}><Input id="title" aria-invalid={Boolean(form.formState.errors.title)} {...register('title')} /></Field><div className="space-y-2"><div className="flex flex-wrap items-center gap-[5px] text-xs">{(watchedSlug ?? '').trim() === '' ? <span className="min-w-0 flex-1 truncate font-mono text-muted-foreground">{window.location.origin}/…</span> : <a href={`${window.location.origin}/${(watchedSlug ?? '').trim()}`} target="_blank" rel="noreferrer" title={pt("yaziyi_yeni_sekmede_ac")} className="min-w-0 flex-1 truncate font-mono text-muted-foreground hover:text-foreground hover:underline">{window.location.origin}/{(watchedSlug ?? '').trim()}</a>}<Button type="button" variant="outline" size="xs" onClick={() => setSlugEditing((value) => !value)}>{slugEditing ? pt('kapat') : pt('duzenle')}</Button></div>{slugEditing ? <div className="space-y-1"><Input id="slug" aria-label="Slug" aria-invalid={Boolean(form.formState.errors.slug)} {...register('slug')} onPaste={(event) => { event.preventDefault(); const el = event.currentTarget; const text = event.clipboardData.getData('text'); const start = el.selectionStart ?? el.value.length; const end = el.selectionEnd ?? el.value.length; form.setValue('slug', toSlug(el.value.slice(0, start) + text + el.value.slice(end)), { shouldDirty: true, shouldTouch: true, shouldValidate: true }) }} onBlur={(event) => { const clean = toSlug(event.target.value); if (clean !== event.target.value) form.setValue('slug', clean, { shouldTouch: true, shouldValidate: true }) }} />{form.formState.errors.slug?.message ? <p className="text-xs text-destructive">{form.formState.errors.slug.message}</p> : null}</div> : null}</div></div><Field label={pt("kisa_aciklama_2")} id="short" error={form.formState.errors.short?.message}><Input id="short" {...register('short')} /></Field><Field label={pt("meta_aciklama")} id="descr" error={form.formState.errors.descr?.message}><Textarea id="descr" rows={2} {...register('descr')} /></Field></CardContent></Card><Card className="shadow-none"><CardContent><Tabs defaultValue="content"><TabsList><TabsTrigger value="content">{pt('editor')}</TabsTrigger><TabsTrigger value="code">{pt('kod')}</TabsTrigger></TabsList><TabsContent value="content" className="mt-[5px] space-y-2"><RichTextEditor id="body" value={bodyValue ?? ''} onChange={(html) => form.setValue('body', html, { shouldDirty: true, shouldValidate: true })} /><p className="text-xs text-muted-foreground">{pt('okuma_suresi', { kelime: words, dk: Math.max(1, Math.ceil(words / 220)) })}</p></TabsContent><TabsContent value="code" className="mt-[5px] space-y-2"><CodeEditor id="body-code" value={bodyValue ?? ''} onChange={(value) => form.setValue('body', value, { shouldDirty: true, shouldValidate: true })} fixedHeight={500} /><p className="text-xs text-muted-foreground">{pt('bicimlendirmeyi_dogrudan_html_isaretleme')}</p></TabsContent></Tabs></CardContent></Card><Card className="shadow-none"><CardHeader><CardTitle>{pt('sss')}</CardTitle></CardHeader><CardContent className="space-y-4">{faqFields.fields.map((field, index) => (<div key={field.id} className="space-y-3 rounded-md border border-border p-3"><div className="grid gap-3 sm:grid-cols-[1fr_auto]"><div className="min-w-0"><Field label={pt('soru_sayi', { sayi: index + 1 })} id={`faq-q-${index}`} error={form.formState.errors.faq?.[index]?.q?.message}><Input id={`faq-q-${index}`} {...form.register(`faq.${index}.q` as `faq.${number}.q`)} /></Field></div><Button type="button" variant="ghost" size="icon" className="mt-6" onClick={() => faqFields.remove(index)} aria-label={pt('soruyu_sil', { sayi: index + 1 })}><X aria-hidden="true" /></Button></div><Field label={pt("cevap")} id={`faq-a-${index}`} error={form.formState.errors.faq?.[index]?.a?.message}><Textarea id={`faq-a-${index}`} rows={2} {...form.register(`faq.${index}.a` as `faq.${number}.a`)} /></Field></div>))}<Button type="button" variant="outline" size="sm" onClick={() => faqFields.append({ q: '', a: '' })}><Plus aria-hidden="true" />{pt('soru_ekle')}</Button></CardContent></Card></div>
      <aside className="space-y-[13px]"><Card className="shadow-none"><CardContent className="space-y-4"><Select value={target} onValueChange={(value) => { if (value === 'draft' || value === 'published' || value === 'scheduled') setTarget(value) }}><SelectTrigger className="w-full" aria-label={pt("durum")}><SelectValue placeholder={pt("durum_secin")}>{target === 'published' ? pt('yayinda') : target === 'scheduled' ? pt('planla') : pt('taslak')}</SelectValue></SelectTrigger><SelectContent><SelectItem value="draft">{pt('taslak')}</SelectItem><SelectItem value="published">{target === 'published' ? pt('yayinda') : pt('hemen_yayinla')}</SelectItem><SelectItem value="scheduled">{pt('planla')}</SelectItem></SelectContent></Select>{target === 'scheduled' ? <div className="border-t border-border pt-4"><SchedulePicker value={form.watch('published_at') ?? ''} onChange={(v) => form.setValue('published_at', v, { shouldDirty: true, shouldValidate: true })} /></div> : null}<div role="group" aria-label={pt('kategori')}><CategorySelector value={form.watch('category_id')} onChange={(v) => form.setValue('category_id', v, { shouldDirty: true })} /></div></CardContent></Card><Card className="shadow-none"><CardHeader><CardTitle className="flex items-center gap-2"><Search className="size-4" />SEO</CardTitle></CardHeader><CardContent className="space-y-4"><Field label={pt("meta_baslik")} id="meta_title"><Input id="meta_title" placeholder={pt("bos_birakilirsa_baslik_kullanilir")} {...register('meta_title')} /></Field><Field label={pt("meta_aciklama")} id="meta_description"><Textarea id="meta_description" rows={2} placeholder={pt("bos_birakilirsa_aciklama_kullanilir")} {...register('meta_description')} /></Field><Field label="OG image" id="og_image"><MediaPicker value={form.watch('og_image') ?? ''} onChange={(value) => form.setValue('og_image', value, { shouldDirty: true, shouldValidate: true })} /></Field><Field label={pt("kapak_gorseli")} id="cover_image"><MediaPicker value={form.watch('cover_image') ?? ''} onChange={(value) => form.setValue('cover_image', value, { shouldDirty: true, shouldValidate: true })} /></Field><Field label={pt("kapak_alt_metni")} id="cover_alt"><Input id="cover_alt" maxLength={200} placeholder={pt("en_az_10_karakter_yayin_icin_gerekli")} {...form.register('cover_alt')} /></Field><div className="flex items-center gap-2 pt-1"><input type="checkbox" id="no_index" {...register('no_index')} /><Label htmlFor="no_index" className="font-normal">No index</Label></div><SeoGuardrailsPanel issues={guardrails} /><SeoScorePanel result={seo} /></CardContent></Card></aside>
    </form>
    <UnsavedDialog blocker={blocker} />
    <RevisionsDialog open={revisionsOpen} setOpen={setRevisionsOpen} postId={postId} revisions={revisions.data} loading={revisions.isLoading} />
  </PageBody>
}

async function savePost(values: FormValues, id: number, target: Target, category: string, seoScore: number): Promise<{ id: number }> {
  const words = wordCount(values.body)
  return api.post('posts_publish.php', { ...values, category, id: id || undefined, words, reading_min: Math.max(1, Math.ceil(words / 220)), faq: toFaqTuple(values), target, published_at: values.published_at?.replace('T', ' '), no_index: values.no_index ? 1 : 0, seo_score: seoScore })
}
function Field({ label, id, error, children }: { label: string; id: string; error?: string; children: React.ReactNode }) { return <div className="space-y-2"><Label htmlFor={id}>{label}</Label>{children}{error ? <p role="alert" className="text-sm text-destructive">{error}</p> : null}</div> }
type Revision = { id: number; title: string; created_at: string }
function RevisionsDialog({ open, setOpen, postId, revisions, loading }: { open: boolean; setOpen: (open: boolean) => void; postId: number; revisions?: Revision[]; loading: boolean }) {
  const client = useQueryClient()
  const restore = useMutation({
    mutationFn: (revisionId: number) => api.post('revisions.php?action=restore', { revision_id: revisionId, id: postId }),
    onSuccess: () => { toast.success(pt('revizyon_geri_yuklendi')); setOpen(false); void client.invalidateQueries({ queryKey: ['post'] }) },
    onError: (error: Error) => toast.error(error.message),
  })
  return <Dialog open={open} onOpenChange={setOpen}><DialogContent><DialogHeader><DialogTitle>{pt('revizyonlar')}</DialogTitle></DialogHeader><div className="max-h-72 space-y-2 overflow-auto">{loading ? pt('yukleniyor') : revisions?.map((revision) => <div key={revision.id} className="flex items-center justify-between gap-3 rounded-md border border-border p-3 text-sm"><div className="min-w-0"><p className="truncate font-medium">{revision.title}</p><p className="text-muted-foreground">{formatWhen(revision.created_at)}</p></div><Button variant="outline" size="sm" disabled={restore.isPending} onClick={() => restore.mutate(revision.id)}>{pt('geri_yukle')}</Button></div>) ?? pt('revizyon_bulunamadi')}</div></DialogContent></Dialog>
}

