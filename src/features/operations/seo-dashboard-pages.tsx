import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { pt } from '@/lib/i18n'
import type { PageRow } from './seo-dashboard-types'

export function SeoDashboardPages({ pages }: { pages: PageRow[] }) {
  return (
      <Card className="shadow-none">
        <CardHeader>
          <CardTitle className="text-base">{pt('panosu_en_eksik_sayfalar')}</CardTitle>
        </CardHeader>
        <CardContent className="p-0">
          {pages.length > 0 ? (
            <Table>
              <TableHeader>
                <TableRow>
                  <TableHead>{pt('seo_kapisi_sayfa')}</TableHead>
                  <TableHead>{pt('panosu_hata')}</TableHead>
                  <TableHead>{pt('panosu_uyari')}</TableHead>
                  <TableHead>{pt('panosu_kart_performans')}</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                {pages.map((page) => (
                  <TableRow key={page.file}>
                    <TableCell className="font-medium">{page.file}</TableCell>
                    <TableCell>{page.errors}</TableCell>
                    <TableCell>{page.warnings}</TableCell>
                    <TableCell>{page.perf}</TableCell>
                  </TableRow>
                ))}
              </TableBody>
            </Table>
          ) : <p className="p-4 text-sm text-muted-foreground">{pt('panosu_veri_yok')}</p>}
        </CardContent>
      </Card>
  )
}
