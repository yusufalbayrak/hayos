import { Plus } from 'lucide-react'
import { Link } from 'react-router-dom'
import { Button } from '@/components/ui/button'
import { PublishButton } from '@/components/shared/publish-button'
import { ErrorState, LoadingState, PageBody, PageHeader } from '@/components/shared/page'
import { pt } from '@/lib/i18n'
import { OnboardingCard } from './dashboard-onboarding-card'
import { RecentSection } from './dashboard-recent-section'
import { SeoHealthCard } from './dashboard-seo-health-card'
import { SiteStatusCard } from './dashboard-site-status-card'
import { SummaryStrip, SummaryStripSkeleton } from './dashboard-summary'
import { TrafficCard } from './dashboard-traffic-card'
import { useStats } from './use-dashboard-stats'

export default function DashboardPage() {
  const statsQuery = useStats()
  const refreshStats = (): void => { void statsQuery.refetch() }
  return (
    <PageBody>
      <PageHeader
        title={pt("panel")}
        action={(
          <div className="flex flex-wrap gap-2">
            <Button variant="outline" asChild><Link to="/media">{pt('medya')}</Link></Button>
            <Button asChild><Link to="/posts/new"><Plus aria-hidden="true" />{pt('yeni_yazi')}</Link></Button>
          </div>
        )}
      />
      <div className="flex flex-wrap gap-2 md:hidden" aria-label={pt('hizli_erisim')}>
        <Button className="flex-1" asChild><Link to="/posts/new"><Plus aria-hidden="true" />{pt('yeni_yazi')}</Link></Button>
        <Button variant="outline" className="flex-1" asChild><Link to="/media">{pt('medya')}</Link></Button>
        <PublishButton showLabel onPublished={refreshStats} />
      </div>
      {statsQuery.isLoading || !statsQuery.data ? (
        statsQuery.error ? <ErrorState error={statsQuery.error} retry={() => void statsQuery.refetch()} /> : <SummaryStripSkeleton />
      ) : (
        <>
          <SummaryStrip stats={statsQuery.data} />
          <OnboardingCard stats={statsQuery.data} onPublished={refreshStats} />
        </>
      )}
      <section className="grid gap-[13px] xl:grid-cols-12">
        <RecentSection />
        <div className="xl:col-span-4 flex flex-col gap-[13px]">
          {statsQuery.data ? (
            <>
              {statsQuery.data.analytics ? <TrafficCard stats={statsQuery.data} /> : null}
              <SeoHealthCard />
              <SiteStatusCard stats={statsQuery.data} />
            </>
          ) : statsQuery.error ? (
            <ErrorState error={statsQuery.error} retry={() => void statsQuery.refetch()} />
          ) : (
            <LoadingState />
          )}
        </div>
      </section>
    </PageBody>
  )
}
