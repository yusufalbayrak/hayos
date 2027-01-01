"use client"

import { useEffect } from "react"
import {
  Dialog,
  DialogContent,
  DialogHeader,
  DialogTitle,
  DialogDescription,
} from "@/components/ui/dialog"
import { Kbd } from "@/components/ui/kbd"
import { pt } from '@/lib/i18n'

interface ShortcutItem {
  keys: string[]
  description: string
  category: string
}

const SHORTCUTS: ShortcutItem[] = [
  { keys: ["⌘", "K"], description: pt("komut_paleti_modul_arama"), category: "Genel" },
  { keys: ["⌘", "P"], description: pt("global_arama_icerik_ayar_kullanici"), category: "Genel" },
  { keys: ["⌘", "S"], description: pt("aktif_formu_kaydet"), category: pt("editor") },
  { keys: ["⌘", "Enter"], description: pt("yayinla_planla"), category: pt("editor") },
  { keys: ["⌘", "Shift", "N"], description: pt("yeni_yazi_sayfa"), category: pt("editor") },
  { keys: ["Esc"], description: "Dialog kapat / Yan panel kapat", category: "Genel" },
  { keys: ["/"], description: pt("global_arama_odaklan"), category: "Genel" },
  { keys: ["⌘", "/"], description: pt("klavye_kisayollari_yardim"), category: "Genel" },
  { keys: ["⌘", "?"], description: pt("klavye_kisayollari_yardim"), category: "Genel" },
]

export function KeyboardShortcutsHelp({
  open,
  onOpenChange,
}: {
  open: boolean
  onOpenChange: (open: boolean) => void
}) {
  useEffect(() => {
    const handler = (e: KeyboardEvent) => {
      if ((e.metaKey || e.ctrlKey) && (e.key === "/" || e.key === "?")) {
        e.preventDefault()
        onOpenChange(true)
      }
    }
    window.addEventListener("keydown", handler)
    return () => window.removeEventListener("keydown", handler)
  }, [onOpenChange])

  const grouped = SHORTCUTS.reduce((acc, s) => {
    acc[s.category] = acc[s.category] || []
    acc[s.category].push(s)
    return acc
  }, {} as Record<string, ShortcutItem[]>)

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="max-w-md">
        <DialogHeader>
          <DialogTitle>{pt('klavye_kisayollari_2')}</DialogTitle>
          <DialogDescription>⌘ = Command (Mac) / Ctrl (Windows/Linux)</DialogDescription>
        </DialogHeader>
        <div className="space-y-4">
          {Object.entries(grouped).map(([category, items]) => (
            <div key={category} className="space-y-2">
              <p className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">
                {category}
              </p>
              <dl className="grid gap-2 grid-cols-[auto_1fr]">
                {items.map((item) => (
                  <div key={item.keys.join('+')} className="contents">
                    <dt className="flex items-center gap-1.5 text-sm text-foreground">
                      {item.keys.map((k, i) => (
                        <span key={i} className="flex items-center gap-1">
                          <Kbd>{k}</Kbd>
                          {i < item.keys.length - 1 && (
                            <span className="text-muted-foreground">+</span>
                          )}
                        </span>
                      ))}
                    </dt>
                    <dd className="text-sm text-muted-foreground">{item.description}</dd>
                  </div>
                ))}
              </dl>
            </div>
          ))}
        </div>
      </DialogContent>
    </Dialog>
  )
}