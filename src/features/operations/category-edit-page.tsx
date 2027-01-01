import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useNavigate, useParams } from 'react-router-dom'
import { toast } from 'sonner'
import { validateFirst } from '@/lib/form-guard'
import { api } from '@/lib/api/client'
import type { Category } from '@/lib/api/types'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Textarea } from '@/components/ui/textarea'
import MediaPicker from '@/components/shared/media-picker'
import { PageBody, PageHeader, LoadingState, ErrorState } from '@/components/shared/page'
import { pt } from '@/lib/i18n'
import { Search } from 'lucide-react'

function Field({ label, id, children }: { label: string; id: string; children: React.ReactNode }) { return <div className="space-y-2"><Label htmlFor={id}>{label}</Label>{children}</div> }

export default function CategoryEditPage() {
  const { id = '' } = useParams()
  const navigate = useNavigate()
  const queryClient = useQueryClient()

  const category = useQuery({
    queryKey: ['categories', id],
    queryFn: () => api.get<{ ok: true; category: Category }>(`categories.php?id=${encodeURIComponent(id)}`).then((r) => r.category),
  })

  const update = useMutation({
    mutationFn: (data: { id: number; name: string; slug: string; descr: string; meta_title: string; meta_description: string; og_image: string; no_index: boolean }) => api.put<{ ok: true }>('categories.php', data),
    onSuccess: () => {
      toast.success(pt('kategori_guncellendi'))
      void queryClient.invalidateQueries({ queryKey: ['categories'] })
      navigate('/categories')
    },
    onError: (error: Error) => toast.error(error.message),
  })

  if (category.isLoading) return <PageBody><LoadingState /></PageBody>
  if (category.isError || !category.data) return <PageBody><ErrorState error={category.error ?? new Error('category')} retry={() => void category.refetch()} /></PageBody>

  return <CategoryForm key={category.data.id} category={category.data} onSubmit={(data) => update.mutate(data)} loading={update.isPending} />
}

function CategoryForm({ category, onSubmit, loading }: { category: Category; onSubmit: (data: { id: number; name: string; slug: string; descr: string; meta_title: string; meta_description: string; og_image: string; no_index: boolean }) => void; loading: boolean }) {
  const navigate = useNavigate()
  const [name, setName] = useState(category.name)
  const [slug, setSlug] = useState(category.slug)
  const [descr, setDescr] = useState(category.descr ?? '')
  const [metaTitle, setMetaTitle] = useState(category.meta_title ?? '')
  const [metaDescription, setMetaDescription] = useState(category.meta_description ?? '')
  const [ogImage, setOgImage] = useState(category.og_image ?? '')
  const [noIndex, setNoIndex] = useState(Boolean(category.no_index))

  return (
    <PageBody className="mx-auto w-full max-w-4xl">
      <PageHeader title={pt('kategoriyi_duzenle')} action={<Button variant="outline" onClick={() => navigate('/categories')}>{pt('geri')}</Button>} />
      <div className="space-y-6">
        <Card className="shadow-none">
          <CardHeader><CardTitle>{pt('kategori_ayarlari')}</CardTitle></CardHeader>
          <CardContent className="space-y-4">
            <Field label={pt('ad')} id="cat-name">
              <Input id="cat-name" value={name} onChange={(e) => setName(e.target.value)} maxLength={64} />
            </Field>
            <Field label="Slug" id="cat-slug">
              <Input id="cat-slug" value={slug} onChange={(e) => setSlug(e.target.value)} className="font-mono text-xs" maxLength={64} />
            </Field>
            <Field label={pt('kisa_aciklama_2')} id="cat-descr">
              <Input id="cat-descr" value={descr} onChange={(e) => setDescr(e.target.value)} maxLength={4000} placeholder={pt("aciklama_pla")} />
            </Field>
            <div className="rounded-lg border border-border bg-muted/40 px-4 py-3 text-sm text-muted-foreground">{pt('kategori_yazi_sayisi', { sayi: category.post_count })}</div>
          </CardContent>
        </Card>

        <Card className="shadow-none">
          <CardHeader><CardTitle className="flex items-center gap-2"><Search className="size-4" />{pt('kategori_seo')}</CardTitle></CardHeader>
          <CardContent className="space-y-4">
            <Field label={pt('meta_baslik')} id="cat-meta-title">
              <Input id="cat-meta-title" value={metaTitle} onChange={(e) => setMetaTitle(e.target.value)} maxLength={160} placeholder={pt("bos_birakilirsa_baslik_kullanilir")} />
            </Field>
            <Field label={pt('meta_aciklama')} id="cat-meta-description">
              <Textarea id="cat-meta-description" rows={3} value={metaDescription} onChange={(e) => setMetaDescription(e.target.value)} maxLength={300} placeholder={pt("bos_birakilirsa_aciklama_kullanilir")} />
            </Field>
            <Field label="OG image" id="cat-og-image">
              <MediaPicker value={ogImage} onChange={setOgImage} />
            </Field>
            <div className="flex items-center gap-2 pt-1">
              <input type="checkbox" id="cat-no-index" checked={noIndex} onChange={(e) => setNoIndex(e.target.checked)} />
              <Label htmlFor="cat-no-index" className="font-normal">No-index</Label>
            </div>
          </CardContent>
        </Card>

        <div className="flex items-center justify-end gap-2">
          <Button variant="outline" onClick={() => navigate('/categories')}>{pt('vazgec')}</Button>
          <Button onClick={() => { const g = validateFirst([{ bad: name.trim() === '', message: pt('ad_alani_gerekli'), id: 'cat-name' }, { bad: slug.trim() === '', message: pt('adres_gerekli'), id: 'cat-slug' }]); if (!g.ok) { toast.error(g.message); return } onSubmit({ id: category.id, name, slug, descr, meta_title: metaTitle, meta_description: metaDescription, og_image: ogImage, no_index: noIndex }) }} disabled={loading}>{loading ? pt('kaydediliyor') : pt('kaydet')}</Button>
        </div>
      </div>
    </PageBody>
  )
}