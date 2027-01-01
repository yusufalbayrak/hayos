import { useState } from 'react'
import { ArrowUpRight, CheckCircle2, Circle, FilePenLine, LayoutTemplate, ListChecks, LoaderCircle, Settings, X } from 'lucide-react'
import { Link } from 'react-router-dom'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { PublishButton } from '@/components/shared/publish-button'
import { api } from '@/lib/api/client'
import type { Stats } from '@/lib/api/types'
import { pt } from '@/lib/i18n'
import { dismissOnboarding, readOnboarding, writeOnboarding, type OnboardingState } from './onboarding'
import { toast } from 'sonner'

// Sunucudan gelen gercek duruma gore tamamlanan ilk yayin adimlari.
const onboardingSteps = [
  { id: 'site', to: '/settings', title: 'gorev_site_bilgileri', desc: 'gorev_site_bilgileri_aciklama', icon: Settings },
  { id: 'theme', to: '/themes', title: 'gorev_tema', desc: 'gorev_tema_aciklama', icon: LayoutTemplate },
  { id: 'content', to: '/posts/new', title: 'gorev_ilk_yazi', desc: 'gorev_ilk_yazi_aciklama', icon: FilePenLine },
  { id: 'publish', to: '/seo', title: 'gorev_seo_yayin', desc: 'gorev_seo_yayin_aciklama', icon: CheckCircle2 },
] as const

// Suresi sunucudan saniye olarak gelir; birimler panel diline gore yazilir.
const fmtDuration = (seconds: number): string => {
  const s = Math.max(0, Math.floor(seconds))
  const sec = pt('sure_birim_sn')
  const min = pt('sure_birim_dk')
  const hr = pt('sure_birim_sa')
  const day = pt('sure_birim_gun')
  if (s < 60) return `${s} ${sec}`
  if (s < 3600) {
    const m = Math.floor(s / 60)
    const r = s % 60
    return `${m} ${min}${r > 0 ? ` ${r} ${sec}` : ''}`
  }
  if (s < 86400) {
    const h = Math.floor(s / 3600)
    const m = Math.floor((s % 3600) / 60)
    return `${h} ${hr}${m > 0 ? ` ${m} ${min}` : ''}`
  }
  const d = Math.floor(s / 86400)
  const h = Math.floor((s % 86400) / 3600)
  return `${d} ${day}${h > 0 ? ` ${h} ${hr}` : ''}`
}

export function OnboardingCard({ stats, onPublished }: { stats: Stats; onPublished?: () => void }) {
  const [state, setState] = useState<OnboardingState>(() => readOnboarding())
  const [themePending, setThemePending] = useState(false)
  if (state.dismissed) return null

  const readiness = stats.onboarding
  const isDone = (id: string): boolean => {
    const remote = readiness?.steps.find((step) => step.id === id)?.done
    if (typeof remote === 'boolean') return remote
    return state.done.includes(id) || (id === 'content' && stats.posts > 0)
  }
  const doneCount = readiness?.done ?? onboardingSteps.filter((step) => isDone(step.id)).length
  const total = readiness?.total ?? onboardingSteps.length
  const progressClass = doneCount <= 0 || total <= 0 ? 'w-0' : doneCount >= total ? 'w-full' : doneCount / total >= 0.75 ? 'w-3/4' : doneCount / total >= 0.5 ? 'w-1/2' : 'w-1/4'

  function dismiss(): void {
    const next = dismissOnboarding(state)
    setState(next)
    writeOnboarding(next)
  }

  async function confirmTheme(): Promise<void> {
    setThemePending(true)
    try {
      await api.post('onboarding_confirm.php', { step: 'theme' })
      onPublished?.()
    } catch (error: unknown) {
      toast.error(error instanceof Error ? error.message : String(error))
    } finally {
      setThemePending(false)
    }
  }

  return (
    <Card className="border-primary/20 bg-primary/[0.03]">
      <CardHeader className="flex-row flex-wrap items-start justify-between gap-3">
        <div className="flex min-w-0 items-start gap-3">
          <span className="mt-0.5 flex size-8 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary">
            <ListChecks className="size-4" aria-hidden="true" />
          </span>
          <div className="min-w-0">
            <CardTitle>{pt('baslangic_kontrol_listesi')}</CardTitle>
            <CardDescription>{pt('baslangic_kontrol_listesi_aciklama')}</CardDescription>
            {stats.first_run?.published && stats.first_run.seconds != null ? (
              <p className="mt-2 text-xs font-medium text-foreground">{pt('ilk_yayin_sure', { sure: fmtDuration(stats.first_run.seconds) })}</p>
            ) : stats.first_run?.started_at ? (
              <p className="mt-2 text-xs text-muted-foreground">{pt('ilk_yayin_olculuyor')}</p>
            ) : null}
          </div>
        </div>
        <div className="flex shrink-0 items-center gap-2">
          <span className="text-xs font-medium tabular-nums text-muted-foreground">{pt('baslangic_tamamlandi', { sayi: doneCount, toplam: total })}</span>
          <Button variant="ghost" size="sm" onClick={dismiss} aria-label={pt('baslangic_gizle')}><X aria-hidden="true" /></Button>
        </div>
      </CardHeader>
      <CardContent>
        <div className="mb-3 h-1.5 overflow-hidden rounded-full bg-muted" aria-hidden="true">
          <div className={`h-full rounded-full bg-primary transition-all ${progressClass}`} />
        </div>
        <ol className="grid gap-2 sm:grid-cols-2">
          {onboardingSteps.map((step) => {
            const done = isDone(step.id)
            const Icon = step.icon
            const title = pt(step.title)
            return (
              <li key={step.id} className={`flex items-start gap-3 rounded-lg border p-3 transition-colors ${done ? 'border-primary/25 bg-primary/5' : 'border-border bg-card'}`}>
                <span className={`mt-0.5 inline-flex size-6 shrink-0 items-center justify-center ${done ? 'text-primary' : 'text-muted-foreground'}`} aria-hidden="true">
                  {done ? <CheckCircle2 className="size-5" /> : <Circle className="size-5" />}
                </span>
                <div className="min-w-0 flex-1">
                  <p className="flex items-center gap-1.5 text-sm font-medium">
                    <Icon className="size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
                    <span className={done ? 'text-muted-foreground line-through' : ''}>{title}</span>
                  </p>
                  <p className="mt-1 text-xs leading-5 text-muted-foreground">{pt(step.desc)}</p>
                  {step.id === 'publish' && readiness?.published_at ? (
                    <p className="mt-1 text-[11px] text-muted-foreground">{pt('yayinlandi')}</p>
                  ) : null}
                </div>
                {step.id === 'theme' && !done && readiness?.has_active_theme ? (
                  <Button variant="outline" size="sm" className="shrink-0" onClick={() => void confirmTheme()} disabled={themePending}>
                    {themePending ? <LoaderCircle className="size-4 animate-spin" aria-hidden="true" /> : null}
                    {pt('mevcut_temayi_kullan')}
                  </Button>
                ) : step.id === 'publish' && !done ? (
                  <PublishButton size="sm" showLabel onPublished={onPublished} />
                ) : (
                  <Button variant="outline" size="sm" asChild className="shrink-0">
                    <Link to={step.to} aria-label={pt('gorevi_ac', { gorev: title })}>{pt('ac')}<ArrowUpRight aria-hidden="true" /></Link>
                  </Button>
                )}
              </li>
            )
          })}
        </ol>
      </CardContent>
    </Card>
  )
}
