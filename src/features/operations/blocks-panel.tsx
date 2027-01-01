import { useCallback, useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Check, ChevronRight, Code2, LoaderCircle, Pencil, RotateCcw } from 'lucide-react'
import { api } from '@/lib/api/client'
import { pt } from '@/lib/i18n'
import { BlockInfo, BlockRole } from '@/lib/api/types'
import { Button } from '@/components/ui/button'
import { CodeEditor } from '@/components/shared/code-editor'
import { toast } from 'sonner'

const blockLabel = (role: BlockRole): string => ({ header: pt('blk_header'), hero: pt('blk_hero'), features: pt('blk_features'), content: pt('blk_content'), cta: pt('blk_cta'), testimonials: pt('blk_testimonials'), contact: pt('blk_contact'), footer: pt('blk_footer') }[role])

const BLOCK_DEFAULTS: Record<BlockRole, string> = {
  header: '<header class="site-header">\n  <div class="container">\n    <a href="/" class="logo">{{ site.name }}</a>\n  </div>\n</header>',
  hero: '<section class="hero">\n  <div class="container">\n    <h1>{{ site.name }}</h1>\n    <p>{{ site.description }}</p>\n  </div>\n</section>',
  features: '<section class="features">\n  <div class="container">\n    <h2>Hizmetler</h2>\n  </div>\n</section>',
  content: '<section class="content">\n  <div class="container"></div>\n</section>',
  cta: '<section class="cta">\n  <div class="container">\n    <h2>Bize ulaşın</h2>\n    <a href="/contact.html" class="btn">İletişime geç</a>\n  </div>\n</section>',
  testimonials: '<section class="testimonials">\n  <div class="container">\n    <h2>Müşterilerimiz diyor ki</h2>\n  </div>\n</section>',
  contact: '<section class="contact">\n  <div class="container">\n    <h2>İletişim</h2>\n    <p>{{ site.email }}</p>\n  </div>\n</section>',
  footer: '<footer class="site-footer">\n  <div class="container">\n    <p>&copy; {{ current_year }} {{ site.name }}</p>\n  </div>\n</footer>',
}

interface Props {
  theme: { slug: string; version: string; name: string } | null
  onEditBlock: (role: BlockRole) => void
  onSaved: () => void
}

export function BlocksPanel({ theme, onEditBlock, onSaved }: Props) {
  const client = useQueryClient()
  const [expanded, setExpanded] = useState<BlockRole | null>(null)
  const [drafts, setDrafts] = useState<Record<string, string>>({})
  const [saving, setSaving] = useState<BlockRole | null>(null)

  const blocksQuery = useQuery({
    queryKey: ['theme-blocks'],
    queryFn: () => api.get<{ engine: string; blocks: BlockInfo[] }>('blocks_list.php'),
    enabled: !!theme,
  })

  const blocks = blocksQuery.data?.blocks ?? []
  const initialFor = useCallback(
    (block: BlockInfo) => (block.exists ? block.content : BLOCK_DEFAULTS[block.role]),
    [],
  )

  const saveBlock = useMutation({
    mutationFn: async ({ role, content }: { role: BlockRole; content: string }) => {
      setSaving(role)
      return api.post<{ ok: boolean; saved?: boolean; publication?: { ok?: boolean } }>('block_save.php', { role, content })
    },
    onSuccess: (result) => {
      setSaving(null)
      if (result.saved) {
        toast.success(`${pt('blk_saved', { blok: blockLabel(saving!) })}${result.publication?.ok ? pt('blk_site_updated') : ''}.`)
        void client.invalidateQueries({ queryKey: ['theme-blocks'] })
        void client.invalidateQueries({ queryKey: ['theme-files'] })
        onSaved()
      } else {
        toast.error(pt('blk_save_failed'))
      }
    },
    onError: (error: Error) => {
      setSaving(null)
      toast.error(error.message)
    },
  })

  if (!theme) {
    return (
      <div className="rounded-md border border-border bg-card/40 p-4 text-sm text-muted-foreground">
        {pt('blk_need_theme')}
      </div>
    )
  }

  if (blocksQuery.isLoading) {
    return (
      <div className="flex items-center gap-2 p-4 text-sm text-muted-foreground">
        <LoaderCircle className="size-4 animate-spin" /> {pt('blk_loading')}
      </div>
    )
  }

  if (blocks.length === 0) {
    return (
      <div className="space-y-2 rounded-md border border-border bg-card/40 p-4 text-sm text-muted-foreground">
        <p>{pt('blk_not_block')}</p>
        <p className="text-xs">{pt('blk_hint_a')}<code className="rounded bg-muted px-1 font-mono text-xs">blocks/header.html</code>{pt('blk_hint_b')}</p>
      </div>
    )
  }

  return (
    <div className="space-y-1">
      <div className="flex items-center gap-2 px-2 py-1 text-xs font-medium text-muted-foreground">
        <Code2 className="size-3.5" /> {pt('blk_blocks_count', { sayi: blocks.length })}
      </div>
      {blocks.map((block) => {
        const initial = initialFor(block)
        const isExpanded = expanded === block.role
        const draft = drafts[block.role]
        const isDirty = draft !== undefined && draft !== initial
        return (
          <div key={block.role} className="rounded-md border border-border bg-card/60">
            <button
              type="button"
              className="flex w-full items-center gap-2 px-2 py-2 text-left text-sm hover:bg-muted/50"
              onClick={() => setExpanded(isExpanded ? null : block.role)}
            >
              <ChevronRight className={`size-3.5 shrink-0 text-muted-foreground transition-transform ${isExpanded ? 'rotate-90' : ''}`} />
              <span className="min-w-0 flex-1 truncate">{blockLabel(block.role)}</span>
              <span className="shrink-0 rounded bg-muted px-1 text-[10px] font-mono text-muted-foreground">{block.role}</span>
            </button>
            {isExpanded && (
              <div className="border-t border-border p-2">
                <div className="mb-2 flex flex-wrap items-center gap-1">
                  <Button size="sm" variant="outline" className="h-7 gap-1 text-xs" onClick={() => onEditBlock(block.role)}>
                    <Pencil className="size-3" /> {pt('blk_open_template')}
                  </Button>
                  <Button
                    size="sm"
                    variant="default"
                    className="h-7 gap-1 text-xs"
                    disabled={saving === block.role || !isDirty}
                    onClick={() => saveBlock.mutate({ role: block.role, content: draft ?? initial })}
                  >
                    {saving === block.role ? <LoaderCircle className="size-3 animate-spin" /> : <Check className="size-3" />}
                    {pt('kaydet')}
                  </Button>
                  {draft !== undefined && (
                    <Button size="sm" variant="ghost" className="h-7 gap-1 text-xs" onClick={() => setDrafts((d) => { const n = { ...d }; delete n[block.role]; return n })}>
                      <RotateCcw className="size-3" /> {pt('blk_reset')}
                    </Button>
                  )}
                </div>
                <div className="overflow-hidden rounded border border-border">
                  <CodeEditor
                    id={`block-${block.role}`}
                    value={draft ?? initial}
                    onChange={(v) => setDrafts((d) => ({ ...d, [block.role]: v }))}
                    language="html"
                  />
                </div>
              </div>
            )}
          </div>
        )
      })}
    </div>
  )
}
