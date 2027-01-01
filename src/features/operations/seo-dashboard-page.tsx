import { RefreshCw } from 'lucide-react'
import { Button } from '@/components/ui/button'
import { ErrorState, LoadingState, PageBody, PageHeader } from '@/components/shared/page'
import { pt } from '@/lib/i18n'
import { SeoDashboardCards } from './seo-dashboard-cards'
import { SeoDashboardGscCard } from './seo-dashboard-gsc-card'
import { SeoDashboardIssues } from './seo-dashboard-issues'
import { SeoDashboardPages } from './seo-dashboard-pages'
import { useSeoDashboard } from './use-seo-dashboard'

export default function SeoDashboardPage() {
  const { dash, uploadKey, refresh, disconnect } = useSeoDashboard()

  if (dash.isLoading) return <LoadingState />
  if (dash.isError) return <ErrorState error={dash.error as Error} retry={() => void dash.refetch()} />
  if (!dash.data) return <LoadingState />

  const d = dash.data
  return (
    <PageBody>
      <PageHeader
        title={pt('seo_panosu')}
        action={
          <Button variant="outline" onClick={() => void dash.refetch()}>
            <RefreshCw aria-hidden="true" />{pt('yenile')}
          </Button>
        }
      />
      <SeoDashboardCards c={d.cards} />
      <SeoDashboardIssues issues={d.issues} />
      <SeoDashboardPages pages={d.pages} />
      <SeoDashboardGscCard gsc={d.cards.gsc} uploadKey={uploadKey} refresh={refresh} disconnect={disconnect} />
    </PageBody>
  )
}
