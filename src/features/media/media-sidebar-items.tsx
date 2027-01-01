import { FolderOpen, Tag } from 'lucide-react'

export function SidebarFolder({ active, label, onClick }: { active: boolean; label: string; onClick: () => void }) {
  return <button type="button" onClick={onClick} className={`flex w-full items-center gap-2 truncate rounded-md px-2 py-1.5 text-left text-sm transition-colors ${active ? 'bg-muted text-foreground' : 'text-muted-foreground hover:bg-muted/60 hover:text-foreground'}`}><FolderOpen className="size-4 shrink-0" aria-hidden="true" /><span>{label}</span></button>
}

export function SidebarTag({ active, label, onClick }: { active: boolean; label: string; onClick: () => void }) {
  return <button type="button" onClick={onClick} className={`flex w-full items-center gap-2 truncate rounded-md px-2 py-1.5 text-left text-sm transition-colors ${active ? 'bg-muted text-foreground' : 'text-muted-foreground hover:bg-muted/60 hover:text-foreground'}`}><Tag className="size-4 shrink-0" aria-hidden="true" /><span className="truncate">{label}</span></button>
}
