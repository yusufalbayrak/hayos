import { useEffect, useRef } from 'react'
import { Link, useLocation, useRouteError } from 'react-router-dom'
import { AlertTriangle, RefreshCw } from 'lucide-react'
import { Button } from '@/components/ui/button'
import { pt } from '@/lib/i18n'

const RELOAD_KEY = 'hayos:chunk-reload'

function isChunkError(error: unknown): boolean {
  const message = error instanceof Error ? error.message : String(error)
  return (
    message.includes('Importing a module script failed') ||
    message.includes('Failed to fetch dynamically imported module') ||
    message.includes('failed to load module') ||
    message.includes('Cannot find module')
  )
}

export function RouteError() {
  const error = useRouteError()
  const location = useLocation()
  const reloaded = useRef(false)

  useEffect(() => {
    if (!isChunkError(error) || reloaded.current) return
    const last = Number(sessionStorage.getItem(RELOAD_KEY) || '0')
    if (Date.now() - last > 30000) {
      reloaded.current = true
      sessionStorage.setItem(RELOAD_KEY, String(Date.now()))
      window.location.reload()
    }
  }, [error])

  return (
    <div className="flex min-h-[50vh] flex-col items-center justify-center gap-4 px-6 text-center">
      <div className="flex size-12 items-center justify-center rounded-full bg-destructive/10" aria-hidden="true">
        <AlertTriangle className="size-6 text-destructive" />
      </div>
      <div>
        <h1 className="text-lg font-semibold">{pt('sayfa_yuklenemedi')}</h1>
        <p className="mt-1 text-sm text-muted-foreground">{pt('bir_modul_yuklenirken_bir_sorun_olustu_a')}</p>
        {error instanceof Error && error.message ? <pre className="mt-3 overflow-x-auto rounded-md border border-border bg-muted/50 p-2 text-left font-mono text-xs text-muted-foreground">{error.message}</pre> : null}
      </div>
      <div className="flex gap-2">
        <Button onClick={() => window.location.reload()}><RefreshCw aria-hidden="true" />{pt('yeniden_dene')}</Button>
        <Button variant="outline" asChild><Link to="/">{pt('ana_sayfaya_don')}</Link></Button>
      </div>
      <p className="text-xs text-muted-foreground">Rota: {location.pathname}</p>
    </div>
  )
}