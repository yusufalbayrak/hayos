import { useMemo, useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { Bug, FileWarning, RefreshCw, ScrollText } from 'lucide-react'
import { api } from '@/lib/api/client'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { ErrorState, LoadingState, PageBody, PageHeader } from '@/components/shared/page'
import { pt } from '@/lib/i18n'

type AuditRow = { id: number; admin_id: number; action: string; detail: string; created_at: string }
type NotFoundRow = { path: string; hits: number }

type LogsData = {
  app: string[]
  audit: AuditRow[]
  not_found: NotFoundRow[]
  error_log: string[]
}

export default function LogsPage() {
  const [search, setSearch] = useState('')

  const logs = useQuery({
    queryKey: ['logs'],
    queryFn: () => api.get<LogsData>('logs.php'),
  })

  const q = search.trim().toLocaleLowerCase('tr')
  const data = logs.data
  const appLines = useMemo(
    () => (q ? (data?.app ?? []).filter((line) => line.toLocaleLowerCase('tr').includes(q)) : data?.app ?? []),
    [data, q],
  )
  const auditRows = useMemo(
    () =>
      q
        ? (data?.audit ?? []).filter((a) => `${a.action} ${a.detail} ${a.created_at}`.toLocaleLowerCase('tr').includes(q))
        : data?.audit ?? [],
    [data, q],
  )
  const notFoundRows = useMemo(
    () => (q ? (data?.not_found ?? []).filter((r) => r.path.toLocaleLowerCase('tr').includes(q)) : data?.not_found ?? []),
    [data, q],
  )
  const errorLogLines = useMemo(
    () => (q ? (data?.error_log ?? []).filter((line) => line.toLocaleLowerCase('tr').includes(q)) : data?.error_log ?? []),
    [data, q],
  )

  return (
    <PageBody className="flex min-h-0 flex-1 flex-col">
      <PageHeader className="shrink-0" title={pt("sistem_loglari")} action={<Button variant="outline" size="sm" onClick={() => logs.refetch()} disabled={logs.isFetching}><RefreshCw className={`mr-2 size-4 ${logs.isFetching ? 'animate-spin' : ''}`} />{pt('yenile')}</Button>} />
      <div className="flex min-h-0 flex-1 flex-col space-y-[13px]">
        <Input placeholder={pt("loglarda_ara")} value={search} onChange={(e) => setSearch(e.target.value)} />
        {logs.isLoading ? <LoadingState label={pt("loglar_yukleniyor")} /> : logs.error ? <ErrorState error={logs.error} retry={() => logs.refetch()} /> : (
          <div className="flex min-h-0 flex-1 flex-col space-y-[13px] overflow-y-auto">
            <Card className="shadow-none">
              <CardHeader><CardTitle className="flex items-center gap-2"><Bug className="size-4 text-muted-foreground" aria-hidden="true" />{pt('uygulama_hata_loglari')}</CardTitle></CardHeader>
              <CardContent>
                {appLines.length === 0 ? <p className="text-sm text-muted-foreground">{pt('hata_kaydi_yok')}</p> : (
                  <div className="max-h-72 overflow-auto rounded-md border border-border bg-muted/30 p-3 font-mono text-xs leading-5">
                    {appLines.slice().reverse().map((line, i) => <div key={i} className={line.includes('[error]') || line.includes('[critical]') ? 'text-red-700 dark:text-red-400' : 'text-muted-foreground'}>{line || ' '}</div>)}
                  </div>
                )}
              </CardContent>
            </Card>
            <Card className="shadow-none">
              <CardHeader><CardTitle className="flex items-center gap-2"><ScrollText className="size-4 text-muted-foreground" aria-hidden="true" />{pt('panel_etkinligi')}</CardTitle></CardHeader>
              <CardContent>
                {auditRows.length === 0 ? <p className="text-sm text-muted-foreground">{pt('kayit_yok')}</p> : (
                  <div className="max-h-80 overflow-auto rounded-md border border-border">
                    <table className="w-full text-left text-sm">
                      <thead className="bg-muted/40 text-xs uppercase tracking-wide text-muted-foreground">
                        <tr><th className="px-3 py-2 font-medium">{pt('zaman')}</th><th className="px-3 py-2 font-medium">{pt('islem')}</th><th className="px-3 py-2 font-medium">{pt('ayrinti')}</th></tr>
                      </thead>
                      <tbody className="divide-y divide-border">
                        {auditRows.map((a) => (
                          <tr key={a.id} className="align-top">
                            <td className="whitespace-nowrap px-3 py-2 font-mono text-xs text-muted-foreground">{a.created_at}</td>
                            <td className="whitespace-nowrap px-3 py-2 font-medium">{a.action}</td>
                            <td className="max-w-xl truncate px-3 py-2 text-xs text-muted-foreground" title={a.detail}>{a.detail || '·'}</td>
                          </tr>
                        ))}
                      </tbody>
                    </table>
                  </div>
                )}
              </CardContent>
            </Card>
            <Card className="shadow-none">
              <CardHeader><CardTitle className="flex items-center gap-2"><FileWarning className="size-4 text-muted-foreground" aria-hidden="true" />{pt('site_404ler')}</CardTitle></CardHeader>
              <CardContent>
                {notFoundRows.length === 0 ? <p className="text-sm text-muted-foreground">{pt('kayit_yok')}</p> : (
                  <div className="space-y-0.5">
                    {notFoundRows.map((row) => <div key={row.path} className="flex items-center justify-between gap-3 border-b border-border py-1.5 text-sm last:border-0"><span className="min-w-0 truncate font-mono text-xs">{row.path}</span><span className="shrink-0 text-muted-foreground">{row.hits}</span></div>)}
                  </div>
                )}
              </CardContent>
            </Card>
            {errorLogLines.length > 0 ? (
              <Card className="shadow-none">
                <CardHeader><CardTitle className="flex items-center gap-2"><Bug className="size-4 text-muted-foreground" aria-hidden="true" />{pt('php_error_log')}</CardTitle></CardHeader>
                <CardContent>
                  <div className="max-h-60 overflow-auto rounded-md border border-border bg-muted/30 p-3 font-mono text-xs leading-5">
                    {errorLogLines.slice().reverse().map((line, i) => <div key={i} className="text-muted-foreground">{line || ' '}</div>)}
                  </div>
                </CardContent>
              </Card>
            ) : null}
          </div>
        )}
      </div>
    </PageBody>
  )
}