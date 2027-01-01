import { useQuery } from '@tanstack/react-query'
import { ArrowLeft } from 'lucide-react'
import { useSearchParams } from 'react-router-dom'
import { api } from '@/lib/api/client'
import { Button } from '@/components/ui/button'
import { ErrorState, LoadingState, PageBody, PageHeader } from '@/components/shared/page'
import { pt } from '@/lib/i18n'

function diffLines(oldText: string, newText: string): Array<{ type: 'same' | 'added' | 'removed'; text: string }> {
  const oldLines = oldText.split('\n')
  const newLines = newText.split('\n')
  const result: Array<{ type: 'same' | 'added' | 'removed'; text: string }> = []
  const lcs: number[][] = Array.from({ length: oldLines.length + 1 }, () => Array(newLines.length + 1).fill(0))
  for (let i = oldLines.length - 1; i >= 0; i--) {
    for (let j = newLines.length - 1; j >= 0; j--) {
      if (oldLines[i] === newLines[j]) lcs[i][j] = lcs[i + 1][j + 1] + 1
      else lcs[i][j] = Math.max(lcs[i + 1][j], lcs[i][j + 1])
    }
  }
  let i = 0, j = 0
  while (i < oldLines.length && j < newLines.length) {
    if (oldLines[i] === newLines[j]) { result.push({ type: 'same', text: oldLines[i] }); i++; j++ }
    else if (lcs[i + 1][j] >= lcs[i][j + 1]) { result.push({ type: 'removed', text: oldLines[i] }); i++ }
    else { result.push({ type: 'added', text: newLines[j] }); j++ }
  }
  while (i < oldLines.length) result.push({ type: 'removed', text: oldLines[i++] })
  while (j < newLines.length) result.push({ type: 'added', text: newLines[j++] })
  return result
}

export default function DiffPage() {
  const [params] = useSearchParams()
  const postId = Number(params.get('id') ?? 0)
  const revId = Number(params.get('rev') ?? 0)

  const current = useQuery({ queryKey: ['post', postId], queryFn: () => api.get<{ post: { title: string; body: string } }>(`posts_get.php?id=${postId}`).then((r) => r.post) })
  const oldRev = useQuery({ queryKey: ['revision', 'body', revId], queryFn: () => api.get<{ revision: { id: number; title: string; body: string; created_at: string } }>(`revisions.php?action=body&rev_id=${revId}`).then((r) => r.revision), enabled: revId > 0 })

  if (current.isLoading || oldRev.isLoading) return <PageBody><LoadingState /></PageBody>
  if (current.error || oldRev.error) return <PageBody><ErrorState error={current.error ?? oldRev.error!} /></PageBody>

  const oldText = oldRev.data?.body ?? ''
  const newText = current.data?.body ?? ''
  const diff = diffLines(oldText, newText)

  return (
    <PageBody>
      <PageHeader title={pt("revizyon_karsilastirma")} action={<Button variant="outline" size="sm" onClick={() => window.history.back()}><ArrowLeft className="mr-2 size-4" />{pt('geri')}</Button>} />
      <div className="grid gap-[13px] lg:grid-cols-2">
        <div className="rounded-md border border-border">
          <div className="border-b border-border bg-red-50 dark:bg-red-950/20 px-3 py-2 text-xs font-medium text-red-700 dark:text-red-400">Eski ({oldRev.data?.created_at})</div>
          <pre className="max-h-96 overflow-auto p-3 text-xs leading-relaxed"><code>{oldText || pt('bos')}</code></pre>
        </div>
        <div className="rounded-md border border-border">
          <div className="border-b border-border bg-green-50 dark:bg-green-950/20 px-3 py-2 text-xs font-medium text-green-700 dark:text-green-400">{pt('mevcut')}</div>
          <pre className="max-h-96 overflow-auto p-3 text-xs leading-relaxed"><code>{newText || pt('bos')}</code></pre>
        </div>
      </div>
      <div className="mt-6">
        <h3 className="mb-3 text-sm font-medium">{pt('fark')}</h3>
        <div className="rounded-md border border-border overflow-hidden">
          {diff.map((line, idx) => (
            <div key={idx} className={`px-3 py-0.5 text-xs font-mono ${line.type === 'removed' ? 'bg-red-100 dark:bg-red-950/30 text-red-800 dark:text-red-300' : line.type === 'added' ? 'bg-green-100 dark:bg-green-950/30 text-green-800 dark:text-green-300' : 'text-muted-foreground'}`}>
              <span className="mr-2 inline-block w-3">{line.type === 'removed' ? '−' : line.type === 'added' ? '+' : ' '}</span>
              {line.text || ' '}
            </div>
          ))}
        </div>
      </div>
    </PageBody>
  )
}
