import { AlertTriangle, CheckCircle2 } from 'lucide-react'
import type { Guardrail } from '@/lib/seo-guardrails'
import { pt } from '@/lib/i18n'

// Editör panelinde canlı gösterilen yayın öncesi uyarılar.
export function SeoGuardrailsPanel({ issues }: { issues: Guardrail[] }) {
  if (issues.length === 0) {
    return (
      <div
        role="status"
        className="flex items-center gap-2 rounded-md border border-emerald-500/30 bg-emerald-500/5 px-2.5 py-2 text-xs text-emerald-700 dark:text-emerald-400"
      >
        <CheckCircle2 className="size-3.5 shrink-0" aria-hidden="true" />
        {pt('guard_temiz')}
      </div>
    )
  }
  return (
    <div role="status" className="space-y-1.5 rounded-md border border-amber-500/40 bg-amber-500/5 px-2.5 py-2">
      <p className="flex items-center gap-1.5 text-xs font-medium text-amber-700 dark:text-amber-400">
        <AlertTriangle className="size-3.5 shrink-0" aria-hidden="true" />
        {pt('guard_basligi')} ({issues.length})
      </p>
      <ul className="space-y-1">
        {issues.map((issue) => (
          <li key={issue.id} className="text-xs text-muted-foreground">
            • {issue.message}
          </li>
        ))}
      </ul>
    </div>
  )
}
