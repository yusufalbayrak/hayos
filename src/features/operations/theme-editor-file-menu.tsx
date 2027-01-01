import { useMemo } from 'react'
import { Braces, Check, ChevronDown, Code2, FileCode2, Palette } from 'lucide-react'
import { Badge } from '@/components/ui/badge'
import { Input } from '@/components/ui/input'
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuLabel, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu'
import { pt } from '@/lib/i18n'
import {
  ROLE_LABELS,
  editorFileGroup,
  fileKindLabel,
  isCssFile,
  isJsFile,
  isPhpFile,
  isUnusedHomeTemplate,
  showInPages,
  type ThemeFile,
  type ThemeInfo,
} from './theme-editor-utils'

type FileMenuProps = {
  active: ThemeFile | null
  theme: ThemeInfo | null
  files: ThemeFile[]
  shownPath: string
  isTemplate: boolean
  homeTemplate: string
  fileFilter: string
  onFileFilterChange: (value: string) => void
  drafts: Record<string, string> | null
  saved: Record<string, string>
  dirty: boolean
  onChooseFile: (path: string) => void
}

export function FileMenu({
  active,
  theme,
  files,
  shownPath,
  isTemplate,
  homeTemplate,
  fileFilter,
  onFileFilterChange,
  drafts,
  saved,
  dirty,
  onChooseFile,
}: FileMenuProps) {
  const groups = useMemo(() => {
    const templates = files.filter((file) => editorFileGroup(file.path, file.role) === 'template')
    const pages = files.filter((file) => showInPages(file.path, file.role))
    const blocks = files.filter((file) => editorFileGroup(file.path, file.role) === 'block')
    const assets = files.filter((file) => editorFileGroup(file.path, file.role) === 'asset')
    const query = fileFilter.trim().toLocaleLowerCase('tr')
    const matchFile = (file: ThemeFile) => !query || `${file.label} ${file.path}`.toLocaleLowerCase('tr').includes(query)
    return {
      templates: templates.filter(matchFile),
      pages: pages.filter(matchFile),
      blocks: blocks.filter(matchFile),
      assets: assets.filter(matchFile),
    }
  }, [files, fileFilter])

  const menuItem = (file: ThemeFile) => {
    const css = isCssFile(file.path)
    const js = isJsFile(file.path)
    const isActive = file.path === shownPath
    const isDirty = (drafts?.[file.path] ?? '') !== (saved[file.path] ?? '')
    return (
      <DropdownMenuItem key={file.path} onClick={() => onChooseFile(file.path)} className="justify-between gap-3">
        <span className="flex min-w-0 items-center gap-2">
          {css ? <Palette className="size-4 shrink-0 text-sky-400" aria-hidden="true" /> : js ? <Braces className="size-4 shrink-0 text-emerald-400" aria-hidden="true" /> : <FileCode2 className="size-4 shrink-0 text-amber-400" aria-hidden="true" />}
          <span className="min-w-0">
            <span className="block truncate text-sm">{file.label}</span>
            <span className="block truncate font-mono text-xs text-muted-foreground">{css ? 'Stil' : js ? 'Betik' : isPhpFile(file.path) ? 'PHP' : fileKindLabel(file.path, file.role, homeTemplate)} · {file.path}</span>
          </span>
        </span>
        {isActive ? <Check className="size-4 shrink-0 text-primary" aria-hidden="true" /> : isDirty ? <span className="size-2 shrink-0 rounded-full bg-amber-400" title={pt('kaydedilmemis_degisiklikler')} /> : null}
      </DropdownMenuItem>
    )
  }

  const statusBadge = dirty
    ? <Badge variant="outline" className="gap-1.5 border-amber-400/40 bg-amber-400/10 text-amber-600 dark:text-amber-400"><span className="size-1.5 rounded-full bg-amber-400" aria-hidden="true" />{pt('kaydedilmemis')}</Badge>
    : <Badge variant="secondary" className="gap-1.5"><Check className="size-3" aria-hidden="true" />{pt('kayitli')}</Badge>

  return (
    <>
      <DropdownMenu>
        <DropdownMenuTrigger asChild>
          <button type="button" className="flex min-w-0 items-center gap-2 rounded-md border border-border bg-card px-3 py-2 text-left transition-colors hover:bg-muted/60 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring/50">
            {isCssFile(shownPath) ? <Palette className="size-4 shrink-0 text-sky-400" aria-hidden="true" /> : isJsFile(shownPath) ? <Braces className="size-4 shrink-0 text-emerald-400" aria-hidden="true" /> : <FileCode2 className="size-4 shrink-0 text-amber-400" aria-hidden="true" />}
            <span className="min-w-0">
              <span className="block max-w-56 truncate text-sm font-medium">{active?.label}</span>
              <span className="block text-xs text-muted-foreground">{isTemplate && !isUnusedHomeTemplate(shownPath, active?.role ?? null, homeTemplate) ? (ROLE_LABELS[active?.role ?? ''] ?? pt('sablon')) : isUnusedHomeTemplate(shownPath, active?.role ?? null, homeTemplate) ? 'Kullanılmıyor (yedek)' : isJsFile(shownPath) ? pt('betik_dosyasi') : isCssFile(shownPath) ? pt('stil_dosyasi') : fileKindLabel(shownPath, active?.role ?? null)}</span>
            </span>
            <ChevronDown className="size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
          </button>
        </DropdownMenuTrigger>
        <DropdownMenuContent align="start" className="w-80">
          <div className="p-2">
            <Input value={fileFilter} onChange={(event) => onFileFilterChange(event.target.value)} placeholder={pt('dosya_ara')} aria-label={pt('dosya_ara_2')} className="h-8 text-sm" />
          </div>
          <DropdownMenuSeparator />
          <div className="scroll-slim max-h-[50svh] overflow-y-auto">
            {groups.templates.length > 0 ? (
              <>
                <DropdownMenuLabel>{pt('tef_files', { sayi: groups.templates.length })}</DropdownMenuLabel>
                <DropdownMenuSeparator />
                {groups.templates.map(menuItem)}
              </>
            ) : null}
            {groups.pages.length > 0 ? (
              <>
                <DropdownMenuSeparator />
                <DropdownMenuLabel>Sayfalar ({groups.pages.length})</DropdownMenuLabel>
                <DropdownMenuSeparator />
                {groups.pages.map(menuItem)}
              </>
            ) : null}
            {groups.blocks.length > 0 ? (
              <>
                <DropdownMenuSeparator />
                <DropdownMenuLabel>Bloklar ({groups.blocks.length})</DropdownMenuLabel>
                <DropdownMenuSeparator />
                {groups.blocks.map(menuItem)}
              </>
            ) : null}
            {groups.assets.length > 0 ? (
              <>
                <DropdownMenuSeparator />
                <DropdownMenuLabel>Stil & Betik ({groups.assets.length})</DropdownMenuLabel>
                <DropdownMenuSeparator />
                {groups.assets.map(menuItem)}
              </>
            ) : null}
            {groups.templates.length === 0 && groups.pages.length === 0 && groups.blocks.length === 0 && groups.assets.length === 0 ? (
              <p className="px-3 py-4 text-xs text-muted-foreground">{pt('aramaya_uygun_dosya_yok')}</p>
            ) : null}
          </div>
        </DropdownMenuContent>
      </DropdownMenu>
      {statusBadge}
      {theme && theme.engine !== 'mustache' ? (
        <Badge variant="outline" className="gap-1 border-violet-400/40 bg-violet-400/10 text-violet-600 dark:text-violet-400">
          <Code2 className="size-3" />{theme.engine}
        </Badge>
      ) : null}
    </>
  )
}
