import { useState } from 'react'
import { Check, ChevronDown, Minus, X } from 'lucide-react'
import { cn } from '@/lib/utils'
import type { SeoResult } from '@/lib/seo-score'
import { pt } from '@/lib/i18n'

// Olculen SEO skoru gostergesi: halka + durum + acilir kural listesi.
// Salt okunurdur; puan scoreSeo() tarafindan hesaplanir, elle girilmez.
const RING_R = 30
const RING_C = 2 * Math.PI * RING_R

function tone(score: number): { text: string; label: string } {
  if (score >= 80) return { text: 'text-emerald-500', label: pt('iyi') }
  if (score >= 50) return { text: 'text-amber-500', label: pt('gelistirilebilir') }
  return { text: 'text-rose-500', label: pt('zayif') }
}

export function SeoScorePanel({ result }: { result: SeoResult }) {
  const [open, setOpen] = useState(false)
  const done = result.checks.filter((check) => check.earned === check.max).length
  const t = tone(result.score)
  return (
    <div className="space-y-3">
      <div className="flex items-center gap-4">
        <div className="relative size-[76px] shrink-0" role="img" aria-label={pt('seo_puani_deger', { puan: result.score, etiket: t.label })}>
          <svg viewBox="0 0 76 76" className="size-full -rotate-90" aria-hidden="true">
            <circle cx="38" cy="38" r={RING_R} fill="none" stroke="currentColor" strokeWidth="8" className="text-muted" />
            <circle
              cx="38"
              cy="38"
              r={RING_R}
              fill="none"
              stroke="currentColor"
              strokeWidth="8"
              strokeLinecap="round"
              strokeDasharray={RING_C}
              strokeDashoffset={RING_C * (1 - result.score / 100)}
              className={cn('transition-[stroke-dashoffset] duration-500', t.text)}
            />
          </svg>
          <div className="absolute inset-0 flex items-center justify-center">
            <span className="text-2xl font-semibold tabular-nums" aria-hidden="true">{result.score}</span>
          </div>
        </div>
        <div className="min-w-0 space-y-1">
          <p className="text-sm font-medium">{pt('seo_puani')}</p>
          <p className={cn('text-xs font-semibold', t.text)}>{t.label}</p>
          <p className="text-xs tabular-nums text-muted-foreground">{pt('seo_rules_done', { done, toplam: result.checks.length })}</p>
        </div>
      </div>
      <button
        type="button"
        onClick={() => setOpen((v) => !v)}
        aria-expanded={open}
        className="inline-flex h-7 items-center gap-1 rounded-md px-2 text-xs text-muted-foreground transition-colors hover:bg-muted/60 hover:text-foreground"
      >
        {pt('seo_rules_btn')}
        <ChevronDown className={cn('size-3.5 transition-transform', open && 'rotate-180')} aria-hidden="true" />
      </button>
      {open ? (
        <ul className="space-y-1 rounded-md border border-border bg-muted/30 p-2.5">
          {result.checks.map((check) => {
            const full = check.earned === check.max
            const partial = !full && check.earned > 0
            return (
              <li key={check.id} className="flex items-start gap-2 py-1 text-xs">
                {full ? (
                  <Check className="mt-0.5 size-3.5 shrink-0 text-emerald-500" aria-hidden="true" />
                ) : partial ? (
                  <Minus className="mt-0.5 size-3.5 shrink-0 text-amber-500" aria-hidden="true" />
                ) : (
                  <X className="mt-0.5 size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
                )}
                <div className="min-w-0 flex-1">
                  <p className="font-medium">{check.label}</p>
                  <p className="text-muted-foreground">{check.hint}</p>
                </div>
                <span className="shrink-0 tabular-nums text-muted-foreground">{check.earned}/{check.max}</span>
              </li>
            )
          })}
        </ul>
      ) : null}
    </div>
  )
}
