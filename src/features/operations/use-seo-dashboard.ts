import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { toast } from 'sonner'
import { api } from '@/lib/api/client'
import { pt } from '@/lib/i18n'
import type { Dashboard } from './seo-dashboard-types'

export function useSeoDashboard() {
  const client = useQueryClient()
  const dash = useQuery({
    queryKey: ['seo-dashboard'],
    queryFn: () => api.get<{ ok: true; dashboard: Dashboard }>('seo_dashboard.php').then((r) => r.dashboard),
  })

  const uploadKey = useMutation({
    mutationFn: (file: File) => {
      const data = new FormData()
      data.append('file', file)
      return api.upload<{ ok: true }>('gsc.php', data)
    },
    onSuccess: () => {
      toast.success(pt('gsc_anahtar_yuklendi'))
      void client.invalidateQueries({ queryKey: ['seo-dashboard'] })
    },
    onError: (error: Error) => toast.error(error.message),
  })
  const refresh = useMutation({
    mutationFn: () => api.post<{ ok: true }>('gsc.php', { action: 'refresh' }),
    onSuccess: () => {
      toast.success(pt('gsc_veri_guncellendi'))
      void client.invalidateQueries({ queryKey: ['seo-dashboard'] })
    },
    onError: (error: Error) => toast.error(error.message),
  })
  const disconnect = useMutation({
    mutationFn: () => api.delete<{ ok: true }>('gsc.php', {}),
    onSuccess: () => {
      toast.success(pt('gsc_baglanti_kaldirildi'))
      void client.invalidateQueries({ queryKey: ['seo-dashboard'] })
    },
    onError: (error: Error) => toast.error(error.message),
  })
  return { dash, uploadKey, refresh, disconnect }
}
