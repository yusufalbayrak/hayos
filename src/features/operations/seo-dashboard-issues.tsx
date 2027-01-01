import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { pt } from '@/lib/i18n'
import { sourceLabel, type Issue } from './seo-dashboard-types'

export function SeoDashboardIssues({ issues }: { issues: Issue[] }) {
  return (
      <Card className="shadow-none">
        <CardHeader>
          <CardTitle className="text-base">{pt('panosu_eksikler')}</CardTitle>
          <p className="text-sm text-muted-foreground">{pt('panosu_eksikler_aciklama')}</p>
        </CardHeader>
        <CardContent className="p-0">
          {issues.length > 0 ? (
            <Table>
              <TableHeader>
                <TableRow>
                  <TableHead>{pt('panosu_kaynak')}</TableHead>
                  <TableHead>{pt('panosu_kod')}</TableHead>
                  <TableHead>{pt('panosu_sayi')}</TableHead>
                  <TableHead>{pt('panosu_eksik_sayfalar')}</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                {issues.map((issue) => (
                  <TableRow key={`${issue.source}-${issue.code}`}>
                    <TableCell>{sourceLabel(issue.source)}</TableCell>
                    <TableCell className="font-mono text-xs">{issue.code}</TableCell>
                    <TableCell>{issue.count}</TableCell>
                    <TableCell className="whitespace-normal text-sm text-muted-foreground">
                      {issue.pages.slice(0, 4).join(', ')}{issue.pages.length > 4 ? ' …' : ''}
                    </TableCell>
                  </TableRow>
                ))}
              </TableBody>
            </Table>
          ) : <p className="p-4 text-sm text-muted-foreground">{pt('panosu_veri_yok')}</p>}
        </CardContent>
      </Card>
  )
}
