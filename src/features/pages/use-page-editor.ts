import { useCallback, useEffect, useMemo, useRef, useState } from 'react'
import { useBlocker, useNavigate, useParams } from 'react-router-dom'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { toast } from 'sonner'
import { api, ApiError } from '@/lib/api/client'
import { validateFirst, type FieldCheck } from '@/lib/form-guard'
import { scoreSeo } from '@/lib/seo-score'
import { checkGuardrails } from '@/lib/seo-guardrails'
import {
  joinDoc,
  splitDoc,
  toFaqItems,
  toFaqTuple,
  toDbDate,
  toInputDate,
  wordCount,
  type FaqItem,
  type PageDetail,
  type PagePurpose,
  type PageStatus,
  type Revision,
} from './page-editor-utils'

export function usePageEditor() {
  const { id } = useParams()
  const isNew = id === 'new'
  const pageId = isNew ? 0 : Number(id ?? 0)
  const navigate = useNavigate()
  const client = useQueryClient()
  const [notFound, setNotFound] = useState(false)
  const [revisionsOpen, setRevisionsOpen] = useState(false)
  const [tab, setTab] = useState('visual')

  const page = useQuery<PageDetail | null>({
    queryKey: ['page', pageId],
    queryFn: async () => {
      const all = await api.get<{ ok: true; pages: PageDetail[] }>(`pages_list.php?id=${pageId}`).then((r) => r.pages)
      return all.length > 0 ? all[0] : null
    },
    enabled: pageId > 0,
  })
  const revisions = useQuery({
    queryKey: ['page', pageId, 'revisions'],
    enabled: pageId > 0 && revisionsOpen,
    queryFn: () => api.get<{ revisions: Revision[] }>(`revisions.php?scope=page&action=list&id=${pageId}`).then((r) => r.revisions),
  })
  const allPages = useQuery({
    queryKey: ['pages'],
    queryFn: () => api.get<{ ok: true; pages: PageDetail[] }>('pages_list.php').then((r) => r.pages),
  })

  const [title, setTitle] = useState('')
  const [slug, setSlug] = useState('')
  const [short, setShort] = useState('')
  const [categoryId, setCategoryId] = useState<number | null>(null)
  // Kategori ekranda yok; kayitli deger kaybolmasin diye aynen geri yazilir.
  const [category, setCategory] = useState('')
  const [body, setBody] = useState('')
  const [status, setStatus] = useState<PageStatus>('published')
  const [template, setTemplate] = useState('standard')
  const [purpose, setPurpose] = useState<PagePurpose>('normal')
  const [coverImage, setCoverImage] = useState('')
  const [coverAlt, setCoverAlt] = useState('')
  const [descr, setDescr] = useState('')
  const [ozet, setOzet] = useState('')
  const [faqItems, setFaqItems] = useState<FaqItem[]>([])
  const [scheduledAt, setScheduledAt] = useState('')
  const [metaTitle, setMetaTitle] = useState('')
  const [metaDescr, setMetaDescr] = useState('')
  const [ogImage, setOgImage] = useState('')
  const [noIndex, setNoIndex] = useState(false)
  const [heroTitle, setHeroTitle] = useState('')
  const [heroSubtitle, setHeroSubtitle] = useState('')
  const [ctaShow, setCtaShow] = useState(true)
  const [ctaTitle, setCtaTitle] = useState('')
  const [ctaText, setCtaText] = useState('')
  const [ctaButton, setCtaButton] = useState('')
  const [ctaLink, setCtaLink] = useState('')
  const [parentId, setParentId] = useState(0)
  const [sortOrder, setSortOrder] = useState(0)
  const [slugTouched, setSlugTouched] = useState(false)
  const [slugEditing, setSlugEditing] = useState(false)
  const baseline = useRef('')
  const loadedKey = useRef<string | null>(null)

  const snapshot = useCallback(() => JSON.stringify({ title, slug, short, category, categoryId, body, status, template, purpose, coverImage, coverAlt, descr, ozet, heroTitle, heroSubtitle, faq: toFaqTuple(faqItems), scheduledAt, metaTitle, metaDescr, ogImage, noIndex, ctaShow, ctaTitle, ctaText, ctaButton, ctaLink, parentId, sortOrder }), [title, slug, short, category, categoryId, body, status, template, purpose, coverImage, coverAlt, descr, ozet, heroTitle, heroSubtitle, faqItems, scheduledAt, metaTitle, metaDescr, ogImage, noIndex, ctaShow, ctaTitle, ctaText, ctaButton, ctaLink, parentId, sortOrder])
  const [dirty, setDirty] = useState(false)
  useEffect(() => {
    if (baseline.current === '') return
    setDirty(baseline.current !== snapshot())
  }, [snapshot])
  const blocker = useBlocker(dirty)
  const slugOk = /^[a-z0-9]+(?:-[a-z0-9]+)*$/.test(slug)
  const schedOk = status !== 'scheduled' || (/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/.test(scheduledAt) && new Date(scheduledAt).getTime() > Date.now())
  // Kaydet butonu ARTİK doğrulamaya göre kapalı değil: kullanıcı tıklar,
  // ilk geçersiz alan mesajı toast ile gelir ve o alana odaklanır.
  // Önceki hali (!formOk ile disabled) tıklamayı yutuyordu.
  const formChecks: FieldCheck[] = [
    { bad: title.trim() === '', message: 'Kaydetmek için başlık gerekli.', id: 'title' },
    { bad: !slugOk, message: 'Adres (slug) yalnızca küçük harf, sayı ve tire içerebilir.', id: 'slug' },
    { bad: !schedOk, message: 'Zamanlanmış yayın için gelecekte bir tarih ve saat seçin.', id: 'sched-day' },
  ]
  const submitSave = () => {
    const guard = validateFirst(formChecks)
    if (!guard.ok) {
      toast.error(guard.message)
      return
    }
    save.mutate()
  }

  useEffect(() => {
    if (page.data) {
      // NOT: sunucu değerleri yalnızca yeni bir kayıt sürümü geldiğinde
      // yazılır (sayfa değişimi / revizyon geri yükleme). snapshot bağımlılığı
      // her tuşta effect'i ateşlerdi ve yazılanı geri sarardı.
      const key = `${page.data.id}@${page.data.updated_at}`
      if (loadedKey.current === key) return
      loadedKey.current = key
      const d = page.data
      setTitle(d.title)
      setSlug(d.slug)
      setShort(d.short ?? '')
      setCategory(d.category ?? '')
      setCategoryId(typeof d.category_id === 'number' ? d.category_id : null)
      setBody(d.body)
      setStatus((d.status || 'published') as PageStatus)
      setTemplate(d.template === 'document' ? 'document' : 'standard')
      setPurpose(d.purpose === 'home' || d.purpose === 'posts' || d.purpose === 'checkout' || d.purpose === 'privacy' || d.purpose === 'terms' || d.purpose === 'distance' ? d.purpose : 'normal')
      setCoverImage(d.cover_image ?? '')
      setCoverAlt(d.cover_alt ?? '')
      setDescr(d.descr ?? '')
      setOzet(d.ozet ?? '')
      setHeroTitle(d.hero_title ?? '')
      setHeroSubtitle(d.hero_subtitle ?? '')
      setFaqItems(toFaqItems(d.faq))
      setScheduledAt(toInputDate(d.scheduled_at))
      setMetaTitle(d.meta_title ?? '')
      setMetaDescr(d.meta_description ?? '')
      setOgImage(d.og_image ?? '')
      setNoIndex(Boolean(d.no_index))
      setCtaShow(d.cta_show === undefined || d.cta_show === null ? true : Boolean(d.cta_show))
      setCtaTitle(d.cta_title ?? '')
      setCtaText(d.cta_text ?? '')
      setCtaButton(d.cta_button ?? '')
      setCtaLink(d.cta_link ?? '')
      setParentId(d.parent_id ?? 0)
      setSortOrder(d.sort_order ?? 0)
      baseline.current = JSON.stringify({
        title: d.title, slug: d.slug, short: d.short ?? '', category: d.category ?? '', categoryId: typeof d.category_id === 'number' ? d.category_id : null, body: d.body, status: d.status || 'published',
        template: d.template === 'document' ? 'document' : 'standard',
        purpose: d.purpose === 'home' || d.purpose === 'posts' || d.purpose === 'checkout' || d.purpose === 'privacy' || d.purpose === 'terms' || d.purpose === 'distance' ? d.purpose : 'normal',
        coverImage: d.cover_image ?? '', coverAlt: d.cover_alt ?? '', descr: d.descr ?? '',
        heroTitle: d.hero_title ?? '', heroSubtitle: d.hero_subtitle ?? '',
        ozet: d.ozet ?? '', faq: toFaqTuple(toFaqItems(d.faq)),
        scheduledAt: toInputDate(d.scheduled_at),
        metaTitle: d.meta_title ?? '', metaDescr: d.meta_description ?? '', ogImage: d.og_image ?? '',
        noIndex: Boolean(d.no_index),
        ctaShow: d.cta_show === undefined || d.cta_show === null ? true : Boolean(d.cta_show),
        ctaTitle: d.cta_title ?? '', ctaText: d.cta_text ?? '', ctaButton: d.cta_button ?? '', ctaLink: d.cta_link ?? '',
        parentId: d.parent_id ?? 0, sortOrder: d.sort_order ?? 0,
      })
    } else if (page.isSuccess && !page.data) {
      setNotFound(true)
    } else if (isNew && baseline.current === '') {
      baseline.current = snapshot()
    }
  }, [page.data, page.isSuccess, isNew, snapshot])

  const save = useMutation({
    mutationFn: () => api.post<{ ok: true; id: number; publication?: { ok?: boolean; message?: string } }>('pages_save.php', { id: pageId, title, slug, short, category, category_id: categoryId, body, status, template, purpose, cover_image: coverImage, cover_alt: coverAlt, descr, ozet, hero_title: heroTitle, hero_subtitle: heroSubtitle, faq: toFaqTuple(faqItems), seo_score: computeSeo().score, scheduled_at: status === 'scheduled' ? toDbDate(scheduledAt) : undefined, meta_title: metaTitle, meta_description: metaDescr, og_image: ogImage, no_index: noIndex ? 1 : 0, cta_show: ctaShow ? 1 : 0, cta_title: ctaTitle, cta_text: ctaText, cta_button: ctaButton, cta_link: ctaLink, parent_id: parentId, sort_order: sortOrder }),
    onSuccess: (response) => {
      baseline.current = snapshot()
      if (response.publication && response.publication.ok === false) {
        toast.warning('Sayfa kaydedildi, fakat site üretilemedi.' + (response.publication.message ? ' ' + response.publication.message : ''))
      } else if (status === 'published') {
        toast.success('Sayfa yayınlandı.')
      } else if (status === 'scheduled') {
        toast.success('Yayın planlandı.')
      } else {
        toast.success('Sayfa kaydedildi.')
      }
      void client.invalidateQueries({ queryKey: ['pages'] })
      if (!pageId) navigate(`/pages/${response.id}`, { replace: true })
    },
    onError: (error: Error) => {
      // Kayit dusup site uretimi patlarsa (publish_failed) veri kaybolmaz:
      // hata degil uyari goster.
      if (error instanceof ApiError && error.code === 'publish_failed') {
        baseline.current = snapshot()
        void client.invalidateQueries({ queryKey: ['pages'] })
        toast.warning('Sayfa kaydedildi, fakat site üretilemedi. ' + error.message)
        return
      }
      toast.error(error.message)
    },
  })
  const autosave = useMutation({
    mutationFn: () => api.post<{ ok: true; id: number; saved_at: string }>('pages_autosave.php', { id: pageId || undefined, title, slug, short, category, category_id: categoryId, body, template, cover_image: coverImage, cover_alt: coverAlt, descr, ozet, faq: toFaqTuple(faqItems), seo_score: computeSeo().score, scheduled_at: scheduledAt !== '' ? toDbDate(scheduledAt) : undefined, meta_title: metaTitle, meta_description: metaDescr, og_image: ogImage, no_index: noIndex ? 1 : 0, parent_id: parentId, sort_order: sortOrder }),
    onSuccess: (response) => {
      baseline.current = snapshot()
      void client.invalidateQueries({ queryKey: ['pages'] })
      if (!pageId && response.id) navigate(`/pages/${response.id}`, { replace: true })
    },
    onError: (error: Error) => toast.error('Otomatik kayıt başarısız: ' + error.message),
  })
  const preview = useMutation({
    mutationFn: () => api.post<{ preview: string }>('preview.php', { kind: 'page', template, title, slug, body, descr, ozet, faq: toFaqTuple(faqItems), cover_image: coverImage, cover_alt: coverAlt }),
    onSuccess: (response) => { window.open(`/admin/preview-view.php?p=${encodeURIComponent(response.preview)}`, '_blank', 'noopener,noreferrer') },
    onError: (error: Error) => toast.error(error.message),
  })

  const autosaveRef = useRef(autosave)
  autosaveRef.current = autosave
  const timerRef = useRef(0)
  useEffect(() => {
    if (baseline.current === '') return
    window.clearTimeout(timerRef.current)
    timerRef.current = window.setTimeout(() => {
      if (!dirty || autosaveRef.current.isPending) return
      if (!title.trim() || !/^[a-z0-9]+(?:-[a-z0-9]+)*$/.test(slug)) return
      autosaveRef.current.mutate()
    }, 2500)
    return () => window.clearTimeout(timerRef.current)
  }, [dirty, title, slug])

  const words = useMemo(() => wordCount(body), [body])
  const isDoc = template === 'document'
  const docParts = useMemo(() => (isDoc ? splitDoc(body) : null), [isDoc, body])
  const setDocInner = useCallback((inner: string) => {
    setBody((current) => {
      const parts = splitDoc(current)
      return joinDoc({ ...parts, inner })
    })
  }, [])
  // SEO puani olculur, elle girilmez: her kayitta o anki icerikten hesaplanir.
  const computeSeo = useCallback(() => scoreSeo({
    title, slug, descr, metaDescription: metaDescr, short, ozet,
    body: docParts?.inner ?? body, coverImage, coverAlt, ogImage,
    faqCount: toFaqTuple(faqItems).filter(([, a]) => a.trim() !== '').length,
  }), [title, slug, descr, metaDescr, short, ozet, body, docParts, coverImage, coverAlt, ogImage, faqItems])
  const seo = computeSeo()
  const guardrails = useMemo(() => checkGuardrails({
    title, metaTitle, descr, metaDescription: metaDescr, slug,
    body: docParts?.inner ?? body, coverImage, coverAlt, noIndex,
  }), [title, metaTitle, descr, metaDescr, slug, docParts, body, coverImage, coverAlt, noIndex])
  return {
    isNew, pageId, navigate, notFound,
    revisionsOpen, setRevisionsOpen, tab, setTab,
    page, revisions, allPages,
    title, setTitle, slug, setSlug, short, setShort,
    categoryId, setCategoryId, category, setCategory,
    body, setBody, status, setStatus, template, setTemplate, purpose, setPurpose,
    coverImage, setCoverImage, coverAlt, setCoverAlt,
    descr, setDescr, ozet, setOzet, faqItems, setFaqItems,
    scheduledAt, setScheduledAt, metaTitle, setMetaTitle, metaDescr, setMetaDescr,
    ogImage, setOgImage, noIndex, setNoIndex,
    heroTitle, setHeroTitle, heroSubtitle, setHeroSubtitle,
    ctaShow, setCtaShow, ctaTitle, setCtaTitle, ctaText, setCtaText, ctaButton, setCtaButton, ctaLink, setCtaLink,
    parentId, setParentId, sortOrder, setSortOrder,
    slugTouched, setSlugTouched, slugEditing, setSlugEditing,
    dirty, blocker, slugOk, schedOk, submitSave,
    save, autosave, preview,
    words, isDoc, docParts, setDocInner, seo, guardrails,
  }
}
