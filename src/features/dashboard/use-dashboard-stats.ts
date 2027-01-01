import { useQuery } from '@tanstack/react-query'
import { api } from '@/lib/api/client'
import type { Stats } from '@/lib/api/types'

export function useStats() {
  return useQuery({
    queryKey: ['stats'],
    queryFn: () => api.get<{ stats: Stats }>('stats_get.php').then((response) => response.stats),
  })
}
