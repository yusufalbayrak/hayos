import type { ReactNode } from 'react'
import { AlertCircle, Inbox, LoaderCircle } from 'lucide-react'
import { Button } from '@/components/ui/button'
import { cn } from '@/lib/utils'
import { pt } from '@/lib/i18n'

export function PageHeader({ title, description, action, className }: { title: ReactNode; description?: string; action?: ReactNode; className?: string }) {
  return <header className={cn('flex flex-col gap-5 border-b border-border pb-6 sm:flex-row sm:items-end sm:justify-between', className)}><div><h1 className="text-2xl font-semibold tracking-[-0.025em] text-foreground">{title}</h1>{description ? <p className="mt-1.5 max-w-3xl text-[0.9375rem] leading-6 text-muted-foreground">{description}</p> : null}</div>{action}</header>
}

export function PageBody({ children, className }: { children: ReactNode; className?: string }) {
  return <div className={cn('mb-4 w-full flex-1 space-y-[13px] px-5 py-6 sm:px-7 lg:px-8 lg:py-8 2xl:px-10', className)}>{children}</div>
}

export function LoadingState({ label = pt('veriler_yukleniyor') }: { label?: string }) {
  return <div className="flex min-h-48 flex-col items-center justify-center gap-3 rounded-lg border border-dashed border-border bg-card p-8 text-sm text-muted-foreground"><LoaderCircle className="size-5 animate-spin" aria-hidden="true" />{label}</div>
}

export function EmptyState({ title, detail, action }: { title: string; detail: string; action?: ReactNode }) {
  return <div className="flex min-h-48 flex-col items-center justify-center gap-3 rounded-lg border border-dashed border-border bg-card p-8 text-center"><Inbox className="size-6 text-muted-foreground" aria-hidden="true" /><div><h2 className="font-medium">{title}</h2><p className="mt-1 text-sm text-muted-foreground">{detail}</p></div>{action}</div>
}

export function ErrorState({ error, retry }: { error: Error; retry?: () => void }) {
  return <div role="alert" className="flex min-h-48 flex-col items-center justify-center gap-3 rounded-lg border border-destructive/30 bg-destructive/5 p-8 text-center"><AlertCircle className="size-6 text-destructive" aria-hidden="true" /><div><h2 className="font-medium">{pt('veriler_alinamadi')}</h2><p className="mt-1 text-sm text-muted-foreground">{error.message}</p></div>{retry ? <Button variant="outline" onClick={retry}>{pt('tekrar_dene')}</Button> : null}</div>
}
