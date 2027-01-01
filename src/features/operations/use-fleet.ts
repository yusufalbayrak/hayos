import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { toast } from 'sonner'
import { api } from '@/lib/api/client'
import type { BatchResp, BatchResult, FleetSchedule, FleetSite, Resp } from './fleet-types'

export function useFleet() {
  const client = useQueryClient()
  const q = useQuery({ queryKey: ['fleet'], queryFn: () => api.get<Resp>('fleet.php') })
  const [form, setForm] = useState({ name: '', url: '', panel_url: '', key: '' })
  const [selected, setSelected] = useState<number[]>([])
  const [batchAction, setBatchAction] = useState('rebuild')
  const [lastResults, setLastResults] = useState<BatchResult[] | null>(null)
  const [schedForm, setSchedForm] = useState({ name: '', action: 'rebuild', site_ids: [] as number[], frequency: 'once', run_at: '', time_of_day: '09:00', weekday: '1', interval_minutes: '60' })
  const invalidate = () => void client.invalidateQueries({ queryKey: ['fleet'] })
  const rotate = useMutation({
    mutationFn: () => api.post<{ ok: true; key: string }>('fleet.php', { action: 'key_rotate' }),
    onSuccess: () => { toast.success('Yeni Fleet anahtarı üretildi.'); invalidate() },
    onError: (e: Error) => toast.error(e.message),
  })
  const add = useMutation({
    mutationFn: () => api.post<{ ok: true; site: FleetSite }>('fleet.php', { action: 'add', ...form }),
    onSuccess: (res) => {
      toast[res.site.status === 'online' ? 'success' : 'warning'](res.site.status === 'online' ? `Site eklendi ve çevrimiçi: ${res.site.name}` : `Site eklendi fakat yoklanamadı: ${res.site.last_error}`)
      setForm({ name: '', url: '', panel_url: '', key: '' })
      invalidate()
    },
    onError: (e: Error) => toast.error(e.message),
  })
  const ping = useMutation({
    mutationFn: (id: number) => api.post<{ ok: true; site: FleetSite }>('fleet.php', { action: 'ping', id }),
    onSuccess: (res) => { toast[res.site.status === 'online' ? 'success' : 'error'](res.site.status === 'online' ? `${res.site.name}: çevrimiçi` : `${res.site.name}: ${res.site.last_error}`); invalidate() },
    onError: (e: Error) => toast.error(e.message),
  })
  const pingAll = useMutation({
    mutationFn: () => api.post<{ ok: true; checked: number; online: number }>('fleet.php', { action: 'ping_all' }),
    onSuccess: (res) => { toast.success(`${res.online}/${res.checked} site çevrimiçi.`); invalidate() },
    onError: (e: Error) => toast.error(e.message),
  })
  const batch = useMutation({
    mutationFn: (vars: { action: string; ids: number[] }) => api.post<BatchResp>('fleet.php', { action: 'run_action', batch_action: vars.action, ids: vars.ids }),
    onSuccess: (res) => {
      setLastResults(res.results)
      const s = res.summary
      const extra = s.failed > 0 ? `, ${s.failed} başarısız` : s.skipped > 0 ? `, ${s.skipped} atlandı` : ''
      toast[s.failed > 0 ? 'warning' : 'success'](`Toplu işlem: ${s.success}/${s.total} başarılı${extra}.`)
      invalidate()
    },
    onError: (e: Error) => toast.error(e.message),
  })
  const scheduleCreate = useMutation({
    mutationFn: () => api.post<{ ok: true }>('fleet.php', {
      action: 'schedule_create',
      name: schedForm.name,
      batch_action: schedForm.action,
      site_ids: schedForm.site_ids,
      frequency: schedForm.frequency,
      run_at: schedForm.run_at,
      time_of_day: schedForm.time_of_day,
      weekday: schedForm.weekday,
      interval_minutes: schedForm.interval_minutes,
    }),
    onSuccess: () => { toast.success('Zamanlanmış plan kaydedildi.'); setSchedForm((f) => ({ ...f, name: '', site_ids: [] })); invalidate() },
    onError: (e: Error) => toast.error(e.message),
  })
  const scheduleRun = useMutation({
    mutationFn: (id: number) => api.post<{ ok: true; last_status: string; summary: { total: number; success: number; skipped: number; failed: number } }>('fleet.php', { action: 'schedule_run', id }),
    onSuccess: (res) => { toast[res.summary.failed > 0 ? 'warning' : 'success'](`Plan çalıştırıldı: ${res.summary.success}/${res.summary.total} başarılı.`); invalidate() },
    onError: (e: Error) => toast.error(e.message),
  })
  const scheduleToggle = useMutation({
    mutationFn: (id: number) => api.post<{ ok: true; schedule: FleetSchedule }>('fleet.php', { action: 'schedule_toggle', id }),
    onSuccess: (res) => { toast.success(res.schedule.status === 'paused' ? 'Plan duraklatıldı.' : 'Plan etkinleştirildi.'); invalidate() },
    onError: (e: Error) => toast.error(e.message),
  })
  const scheduleRunDue = useMutation({
    mutationFn: () => api.post<{ ok: true; due: number; ran: number; summary: { total: number; success: number; skipped: number; failed: number } }>('fleet.php', { action: 'schedule_run_due' }),
    onSuccess: (res) => { toast.success(res.ran > 0 ? `${res.ran} vadesi gelen plan çalıştırıldı (${res.summary.success}/${res.summary.total} başarılı).` : 'Vadesi gelen plan yok.'); invalidate() },
    onError: (e: Error) => toast.error(e.message),
  })
  const scheduleDelete = useMutation({
    mutationFn: (id: number) => api.post<{ ok: true }>('fleet.php', { action: 'schedule_delete', id }),
    onSuccess: () => { toast.success('Plan silindi.'); invalidate() },
    onError: (e: Error) => toast.error(e.message),
  })
  const remove = useMutation({
    mutationFn: (id: number) => api.post<{ ok: true }>('fleet.php', { action: 'delete', id }),
    onSuccess: () => { toast.success('Site Fleet listesinden çıkarıldı.'); invalidate() },
    onError: (e: Error) => toast.error(e.message),
  })
  const copy = async (value: string, label: string) => {
    try { await navigator.clipboard.writeText(value); toast.success(`${label} kopyalandı.`) } catch { toast.error('Kopyalanamadı; alanı elle seçebilirsiniz.') }
  }
  return {
    q, form, setForm, selected, setSelected, batchAction, setBatchAction,
    lastResults, setLastResults, schedForm, setSchedForm,
    rotate, add, ping, pingAll, batch, scheduleCreate, scheduleRun, scheduleToggle, scheduleRunDue, scheduleDelete, remove, copy,
  }
}
