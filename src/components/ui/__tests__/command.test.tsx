import { render, screen } from "@testing-library/react"
import { describe, test, expect, vi } from "vitest"
import type { ReactNode } from "react"
import "@testing-library/jest-dom/vitest"
import { CommandDialog, CommandEmpty, CommandGroup, CommandInput, CommandItem, CommandList } from "../command"
import { pt } from '@/lib/i18n'

vi.mock("@/components/ui/dialog", () => ({
  Dialog: ({ open, children }: { open: boolean; children: ReactNode }) => (
    open ? <div data-testid="dialog-root">{children}</div> : null
  ),
  DialogContent: ({ children }: { children: ReactNode }) => (
    <div data-testid="dialog-content">{children}</div>
  ),
  DialogHeader: ({ children }: { children: ReactNode }) => <div>{children}</div>,
  DialogTitle: ({ children }: { children: ReactNode }) => <h2>{children}</h2>,
  DialogDescription: ({ children }: { children: ReactNode }) => <p>{children}</p>,
}))

describe("CommandDialog", () => {
  test(pt("palet_icerigi_cmdk_deposuyla_birlikte_ac"), () => {
    render(
      <CommandDialog open title="Ara" description={pt("modul_veya_sayfa_ara_2")}>
        <CommandInput placeholder={pt("modul_veya_sayfa_ara")} />
        <CommandList>
          <CommandEmpty>{pt('sonuc_bulunamadi')}</CommandEmpty>
          <CommandGroup heading={pt("icerik")}>
            <CommandItem onSelect={() => {}}>{pt('panel')}</CommandItem>
          </CommandGroup>
        </CommandList>
      </CommandDialog>,
    )
    expect(screen.getByPlaceholderText(pt("modul_veya_sayfa_ara"))).toBeInTheDocument()
    expect(screen.getByText(pt("panel"))).toBeInTheDocument()
  })
})
