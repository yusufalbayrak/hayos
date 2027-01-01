import { Badge } from '@/components/ui/badge'
import { pt } from '@/lib/i18n'

const labels: Record<string, string> = { draft: pt('taslak'), scheduled: pt('planlandi'), published: pt('yayinda'), archived: pt('arsiv'), yeni: pt('yeni'), görüşüldü: pt('gorusuldu'), kazanıldı: pt('kazanildi'), kapandı: pt('kapandi'), active: pt('aktif'), inactive: pt('pasif'), Aktif: pt('aktif'), Bekliyor: pt('bekliyor'), Pasif: pt('pasif'), Hata: pt('hata') }
const variants: Record<string, 'default' | 'secondary' | 'destructive' | 'outline'> = { published: 'secondary', active: 'secondary', Aktif: 'secondary', draft: 'outline', scheduled: 'outline', archived: 'outline', kapandı: 'outline', Bekliyor: 'outline', Pasif: 'outline', Hata: 'outline' }

export function StatusBadge({ value }: { value: string }) {
  return <Badge variant={variants[value] ?? 'outline'}>{labels[value] ?? value}</Badge>
}
