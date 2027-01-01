import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { toast } from 'sonner'
import { api } from '@/lib/api/client'
import { pt } from '@/lib/i18n'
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
    onSuccess: () => { toast.success(pt('uf_key_generated')); invalidate() },
    onError: (e: Error) => toast.error(e.message),
  })
  const add = useMutation({
    mutationFn: () => api.post<{ ok: true; site: FleetSite }>('fleet.php', { action: 'add', ...form }),
    onSuccess: (res) => {
      toast[res.site.status === 'online' ? 'success' : 'warning'](res.site.status === 'online' ? pt('uf_site_added_online', { ad: res.site.name }) : pt('uf_site_added_offline', { hata: res.site.last_error }))
      setForm({ name: '', url: '', panel_url: '', key: '' })
      invalidate()
    },
    onError: (e: Error) => toast.error(e.message),
  })
  const ping = useMutation({
    mutationFn: (id: number) => api.post<{ ok: true; site: FleetSite }>('fleet.php', { action: 'ping', id }),
    onSuccess: (res) => { toast[res.site.status === 'online' ? 'success' : 'error'](res.site.status === 'online' ? pt('uf_site_online', { ad: res.site.name }) : `${res.site.name}: ${res.site.last_error}`); invalidate() },
    onError: (e: Error) => toast.error(e.message),
  })
  const pingAll = useMutation({
    mutationFn: () => api.post<{ ok: true; checked: number; online: number }>('fleet.php', { action: 'ping_all' }),
    onSuccess: (res) => { toast.success(pt('uf_ping_summary', { online: res.online, checked: res.checked })); invalidate() },
    onError: (e: Error) => toast.error(e.message),
  })
  const batch = useMutation({
    mutationFn: (vars: { action: string; ids: number[] }) => api.post<BatchResp>('fleet.php', { action: 'run_action', batch_action: vars.action, ids: vars.ids }),
    onSuccess: (res) => {
      setLastResults(res.results)
      const s = res.summary
      const extra = s.failed > 0 ? pt('uf_failed_suffix', { sayi: s.failed }) : s.skipped > 0 ? pt('uf_skipped_suffix', { sayi: s.skipped }) : ''
      toast[s.failed > 0 ? 'warning' : 'success'](pt('uf_batch_summary', { basarili: s.success, toplam: s.total, ek: extra }))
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
    onSuccess: () => { toast.success(pt('uf_schedule_saved')); setSchedForm((f) => ({ ...f, name: '', site_ids: [] })); invalidate() },
    onError: (e: Error) => toast.error(e.message),
  })
  const scheduleRun = useMutation({
    mutationFn: (id: number) => api.post<{ ok: true; last_status: string; summary: { total: number; success: number; skipped: number; failed: number } }>('fleet.php', { action: 'schedule_run', id }),
    onSuccess: (res) => { toast[res.summary.failed > 0 ? 'warning' : 'success'](pt('uf_plan_ran', { basarili: res.summary.success, toplam: res.summary.total })); invalidate() },
    onError: (e: Error) => toast.error(e.message),
  })
  const scheduleToggle = useMutation({
    mutationFn: (id: number) => api.post<{ ok: true; schedule: FleetSchedule }>('fleet.php', { action: 'schedule_toggle', id }),
    onSuccess: (res) => { toast.success(res.schedule.status === 'paused' ? pt('uf_plan_paused') : pt('uf_plan_activated')); invalidate() },
    onError: (e: Error) => toast.error(e.message),
  })
  const scheduleRunDue = useMutation({
    mutationFn: () => api.post<{ ok: true; due: number; ran: number; summary: { total: number; success: number; skipped: number; failed: number } }>('fleet.php', { action: 'schedule_run_due' }),
    onSuccess: (res) => { toast.success(res.ran > 0 ? pt('uf_due_ran', { sayi: res.ran, basarili: res.summary.success, toplam: res.summary.total }) : pt('uf_due_none')); invalidate() },
    onError: (e: Error) => toast.error(e.message),
  })
  const scheduleDelete = useMutation({
    mutationFn: (id: number) => api.post<{ ok: true }>('fleet.php', { action: 'schedule_delete', id }),
    onSuccess: () => { toast.success(pt('uf_plan_deleted')); invalidate() },
    onError: (e: Error) => toast.error(e.message),
  })
  const remove = useMutation({
    mutationFn: (id: number) => api.post<{ ok: true }>('fleet.php', { action: 'delete', id }),
    onSuccess: () => { toast.success(pt('uf_site_removed')); invalidate() },
    onError: (e: Error) => toast.error(e.message),
  })
  const copy = async (value: string, label: string) => {
    try { await navigator.clipboard.writeText(value); toast.success(pt('uf_copied', { etiket: label })) } catch { toast.error(pt('uf_copy_failed')) }
  }
  return {
    q, form, setForm, selected, setSelected, batchAction, setBatchAction,
    lastResults, setLastResults, schedForm, setSchedForm,
    rotate, add, ping, pingAll, batch, scheduleCreate, scheduleRun, scheduleToggle, scheduleRunDue, scheduleDelete, remove, copy,
  }
}
