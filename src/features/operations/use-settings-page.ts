import { useEffect } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { zodResolver } from '@hookform/resolvers/zod'
import { useForm } from 'react-hook-form'
import { toast } from 'sonner'
import { api, ApiError } from '@/lib/api/client'
import { mergeSettings, schema, defaultSettings, type Settings } from './settings-schema'

export type SettingsResponse = Record<string, string | undefined> & {
  all_pages?: Array<{ id: number; title: string; slug: string }>
  static_pages?: Record<string, { id: number; title: string; slug: string; status: string } | null>
  timezones?: string[]
}

export function useSettingsPage() {
  const client = useQueryClient()
  const settings = useQuery({
    queryKey: ['settings'],
    queryFn: () => api.get<{ settings: SettingsResponse }>('settings_get.php').then((r) => r.settings),
  })
  const form = useForm<Settings>({ resolver: zodResolver(schema), defaultValues: defaultSettings })
  useEffect(() => { if (settings.data) form.reset(mergeSettings(settings.data)) }, [form, settings.data])
  const save = useMutation({
    mutationFn: (data: Settings) => api.post('settings_save.php', data),
    onSuccess: () => { form.reset(form.getValues()); toast.success('Ayarlar kaydedildi.'); void client.invalidateQueries({ queryKey: ['settings'] }) },
    onError: (error: Error) => {
      if (error instanceof ApiError && typeof error.field === 'string' && error.field in schema.shape) {
        form.setError(error.field as keyof Settings, { type: 'server', message: error.message })
      }
      toast.error(error.message)
    },
  })
  return { settings, form, save }
}
