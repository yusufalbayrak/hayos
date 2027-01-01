import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { ThemeProvider } from 'next-themes'
import { TooltipProvider } from '@/components/ui/tooltip'
import { Toaster } from '@/components/ui/sonner'
import { ModuleProvider } from '@/lib/modules'
import { PanelLangRoot } from '@/lib/i18n'

const queryClient = new QueryClient({
  defaultOptions: {
    queries: { retry: 1, refetchOnWindowFocus: false, staleTime: 15000 },
    mutations: { retry: false },
  },
})

export function AppProviders({ children }: { children: React.ReactNode }) {
  return (
    <ThemeProvider attribute="class" defaultTheme="dark" enableSystem={false} storageKey="hayos-admin-theme-v2">
      <QueryClientProvider client={queryClient}>
        <ModuleProvider>
          <PanelLangRoot>
          <TooltipProvider>{children}</TooltipProvider>
          <Toaster closeButton />
          </PanelLangRoot>
        </ModuleProvider>
      </QueryClientProvider>
    </ThemeProvider>
  )
}
