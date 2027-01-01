import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query'
import { Plus } from 'lucide-react'
import { api } from '@/lib/api/client'
import type { Category } from '@/lib/api/types'
import { Button } from '@/components/ui/button'
import { Select, SelectContent, SelectItem, SelectSeparator, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { toast } from 'sonner'
import { validateFirst } from '@/lib/form-guard'
import { useState } from 'react'
import { pt } from '@/lib/i18n'

interface CategorySelectorProps {
  value: number | null
  onChange: (value: number | null) => void
  placeholder?: string
  allowCreate?: boolean
}

export function CategorySelector({ value, onChange, placeholder = pt('kategori_sec'), allowCreate = true }: CategorySelectorProps) {
  const [createOpen, setCreateOpen] = useState(false)
  const queryClient = useQueryClient()

  const categories = useQuery({
    queryKey: ['categories'],
    queryFn: () => api.get<{ categories: Category[] }>('categories_list.php').then((r) => r.categories),
  })

  const create = useMutation({
    mutationFn: (data: { name: string }) => api.post<Category>('categories.php', data),
    onSuccess: (data) => {
      toast.success(pt('kategori_olusturuldu'))
      setCreateOpen(false)
      queryClient.setQueryData(['categories'], (old: Category[] | undefined) => [...(old ?? []), data])
      onChange(data.id)
    },
    onError: (error: Error) => toast.error(error.message),
  })

  const rows = categories.data ?? []
  const selected = rows.find((c) => c.id === value)

  return (
    <>
      <div className="flex items-center gap-2">
        <Select
          value={value ? String(value) : ''}
          disabled={categories.isLoading}
          onValueChange={(v) => {
            // Kategori listesi henuz gelmeden Radix, tanimadigi mevcut degeri ''
            // ile esitleyip onValueChange tetikliyor; bu, yazi duzenlerken
            // category_id'yi (ve kayitli kategoriyi) sessizce siliyordu.
            if (v === '' && value !== null && !categories.isSuccess) return
            onChange(v === '' ? null : Number(v))
          }}
        >
          <SelectTrigger className="w-full">
            <SelectValue placeholder={placeholder}>
              {selected ? selected.name : null}
            </SelectValue>
          </SelectTrigger>
          <SelectContent>
            <SelectItem value="">{pt('kategorisiz')}</SelectItem>
            {rows.map((c) => (
              <SelectItem key={c.id} value={String(c.id)}>
                {c.name}
              </SelectItem>
            ))}
            {allowCreate && (
              <>
                <SelectSeparator />
                <button
                  type="button"
                  className="flex w-full items-center gap-2 rounded-sm px-2 py-1.5 text-sm hover:bg-muted"
                  onClick={() => setCreateOpen(true)}
                >
                  <Plus className="size-4" /> {pt('cat_add_new')}
                </button>
              </>
            )}
          </SelectContent>
        </Select>
      </div>

      <Dialog open={createOpen} onOpenChange={setCreateOpen}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>{pt('yeni_kategori')}</DialogTitle>
            <DialogDescription>{pt('hizlica_bir_kategori_olusturun')}</DialogDescription>
          </DialogHeader>
          <QuickCreateForm
            onSubmit={(data) => create.mutate(data)}
            loading={create.isPending}
          />
        </DialogContent>
      </Dialog>
    </>
  )
}

function QuickCreateForm({
  onSubmit,
  loading,
}: {
  onSubmit: (data: { name: string }) => void
  loading: boolean
}) {
  const [name, setName] = useState('')

  return (
    <>
      <div className="space-y-4">
        <div className="space-y-2">
          <Label htmlFor="quick-cat-name">{pt('ad')}</Label>
          <Input id="quick-cat-name" value={name} onChange={(e) => setName(e.target.value)} placeholder={pt("orn_reklam")} />
        </div>
      </div>
      <DialogFooter className="mt-4">
        <Button variant="outline" onClick={() => { const g = validateFirst([{ bad: name.trim() === '', message: pt('ad_alani_gerekli'), id: 'quick-cat-name' }]); if (!g.ok) { toast.error(g.message); return } onSubmit({ name }) }} disabled={loading}>
          {loading ? pt('olusturuluyor') : pt('olustur')}
        </Button>
      </DialogFooter>
    </>
  )
}
