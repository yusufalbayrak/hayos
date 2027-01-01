import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { pt } from '@/lib/i18n'
import type { GscRow } from './seo-dashboard-types'

export function GscTable({ title, rows }: { title: string; rows: GscRow[] }) {
  return (
    <div>
      <p className="mb-2 text-sm font-medium">{title}</p>
      {rows.length > 0 ? (
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>{pt('gsc_terim')}</TableHead>
              <TableHead>{pt('gsc_tiklama')}</TableHead>
              <TableHead>{pt('gsc_gosterim')}</TableHead>
              <TableHead>{pt('gsc_pozisyon')}</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {rows.slice(0, 5).map((row) => (
              <TableRow key={row.key}>
                <TableCell className="max-w-[220px] truncate">{row.key}</TableCell>
                <TableCell>{row.clicks}</TableCell>
                <TableCell>{row.impressions}</TableCell>
                <TableCell>{row.position.toFixed(1)}</TableCell>
              </TableRow>
            ))}
          </TableBody>
        </Table>
      ) : <p className="text-sm text-muted-foreground">{pt('panosu_veri_yok')}</p>}
    </div>
  )
}
