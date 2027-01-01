import { useState } from 'react'
import { Rocket } from 'lucide-react'
import { toast } from 'sonner'

import { Button } from '@/components/ui/button'
import { api } from '@/lib/api/client'
import { pt } from '@/lib/i18n'

/**
 * Panelden tek tikla yayin.
 *
 * POST /admin/api/site_publish.php aktif temayi yeniden uretir.
 * Koruma API ucunun icinde: panel, admin, app, storage, api ve .htaccess
 * yayindan once ayrilir, yayin bitince (hata olsa bile) geri konur.
 *
 * AppShell'de durur; tum sayfalarin ust cubugunda gorunur.
 */
export function PublishButton({ size = 'sm', onPublished, showLabel = false }: { size?: 'sm' | 'default'; onPublished?: () => void; showLabel?: boolean }) {
  const [calisiyor, setCalisiyor] = useState(false)

  async function yayinla(): Promise<void> {
    setCalisiyor(true)
    try {
      const r = await api.post<{ ok: boolean; release?: string; message?: string }>('site_publish.php', {})
      toast.success(r.message ?? pt('yayinlandi'), {
        description: r.release ?? undefined,
      })
      onPublished?.()
    } catch (error: unknown) {
      toast.error(pt('yayinlama_hatasi'), {
        description: error instanceof Error ? error.message : String(error),
      })
    } finally {
      setCalisiyor(false)
    }
  }

  return (
    <Button
      variant="outline"
      size={size}
      onClick={() => { void yayinla() }}
      disabled={calisiyor}
      aria-label={calisiyor ? pt('yayinlaniyor') : pt('yayinla')}
    >
      <Rocket aria-hidden="true" />
      <span className={showLabel ? 'inline' : 'hidden sm:inline'}>{calisiyor ? pt('yayinlaniyor') : pt('yayinla')}</span>
    </Button>
  )
}
