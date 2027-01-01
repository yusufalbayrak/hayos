import { render, screen, fireEvent } from "@testing-library/react"
import { KeyboardShortcutsHelp } from "../keyboard-shortcuts-help"
import { vi, describe, test, expect, beforeEach } from "vitest"
import "@testing-library/jest-dom/vitest"
import { pt } from '@/lib/i18n'

vi.mock("@/components/ui/dialog", () => {
  const actual = vi.importActual("@/components/ui/dialog")
  return {
    ...actual,
    Dialog: ({ open, children }: { open: boolean; children: React.ReactNode }) => (
      open ? <div data-testid="dialog-root">{children}</div> : null
    ),
    DialogContent: ({ children, className }: { children: React.ReactNode; className?: string }) => (
      <div className={className} data-testid="dialog-content">
        {children}
      </div>
    ),
    DialogHeader: ({ children }: { children: React.ReactNode }) => (
      <div data-testid="dialog-header">{children}</div>
    ),
    DialogTitle: ({ children }: { children: React.ReactNode }) => (
      <h2 data-testid="dialog-title">{children}</h2>
    ),
    DialogDescription: ({ children }: { children: React.ReactNode }) => (
      <p data-testid="dialog-description">{children}</p>
    ),
  }
})

describe("KeyboardShortcutsHelp", () => {
  const defaultProps = {
    open: true,
    onOpenChange: vi.fn(),
  }

  beforeEach(() => {
    vi.clearAllMocks()
  })

  test("renders dialog with title and description when open", () => {
    render(<KeyboardShortcutsHelp {...defaultProps} />)

    expect(screen.getByTestId("dialog-root")).toBeInTheDocument()
    expect(screen.getByTestId("dialog-title")).toHaveTextContent(pt("klavye_kisayollari_2"))
    expect(screen.getByTestId("dialog-description")).toHaveTextContent("⌘ = Command (Mac) / Ctrl (Windows/Linux)")
  })

  test("renders categorized shortcuts", () => {
    render(<KeyboardShortcutsHelp {...defaultProps} />)

    // Check Genel category
    expect(screen.getByText("Genel")).toBeInTheDocument()
    // Check Editör category
    expect(screen.getByText(pt("editor"))).toBeInTheDocument()

    // Check specific shortcuts - use getAllByText for duplicates
    const cmdKeys = screen.getAllByText("⌘")
    expect(cmdKeys.length).toBeGreaterThan(0)
    expect(screen.getByText("K")).toBeInTheDocument()
    expect(screen.getByText(pt("komut_paleti_modul_arama"))).toBeInTheDocument()
  })

  test("renders all shortcut items", () => {
    render(<KeyboardShortcutsHelp {...defaultProps} />)

    const shortcutDescriptions = [
      pt("komut_paleti_modul_arama"),
      pt("global_arama_icerik_ayar_kullanici"),
      pt("aktif_formu_kaydet"),
      pt("yayinla_planla"),
      pt("yeni_yazi_sayfa"),
      "Dialog kapat / Yan panel kapat",
      pt("global_arama_odaklan"),
    ]

    shortcutDescriptions.forEach((desc) => {
      expect(screen.getByText(desc)).toBeInTheDocument()
    })

    // pt("klavye_kisayollari_yardim") appears twice (for ⌘+/ and ⌘+?), check it appears at least once
    const helpItems = screen.getAllByText(pt("klavye_kisayollari_yardim"))
    expect(helpItems.length).toBeGreaterThanOrEqual(1)
  })

  test("closes dialog when onOpenChange(false) is called", () => {
    const { rerender } = render(<KeyboardShortcutsHelp {...defaultProps} />)

    expect(screen.getByTestId("dialog-root")).toBeInTheDocument()

    rerender(<KeyboardShortcutsHelp {...defaultProps} open={false} />)

    expect(screen.queryByTestId("dialog-root")).not.toBeInTheDocument()
  })

  test("handles ⌘+/ keyboard shortcut to open help", () => {
    const onOpenChange = vi.fn()
    render(<KeyboardShortcutsHelp open={false} onOpenChange={onOpenChange} />)

    // Simulate ⌘+/ keydown
    fireEvent.keyDown(window, { key: "/", metaKey: true })

    expect(onOpenChange).toHaveBeenCalledWith(true)
  })

  test("handles ⌘+? keyboard shortcut to open help", () => {
    const onOpenChange = vi.fn()
    render(<KeyboardShortcutsHelp open={false} onOpenChange={onOpenChange} />)

    // Simulate ⌘+? keydown (Shift + /)
    fireEvent.keyDown(window, { key: "?", metaKey: true })

    expect(onOpenChange).toHaveBeenCalledWith(true)
  })

  test("handles Ctrl+/ keyboard shortcut on Windows", () => {
    const onOpenChange = vi.fn()
    render(<KeyboardShortcutsHelp open={false} onOpenChange={onOpenChange} />)

    fireEvent.keyDown(window, { key: "/", ctrlKey: true })

    expect(onOpenChange).toHaveBeenCalledWith(true)
  })

  test("does not trigger on unrelated keys", () => {
    const onOpenChange = vi.fn()
    render(<KeyboardShortcutsHelp open={false} onOpenChange={onOpenChange} />)

    fireEvent.keyDown(window, { key: "k", metaKey: true })
    fireEvent.keyDown(window, { key: "/" })

    expect(onOpenChange).not.toHaveBeenCalled()
  })

  test("renders kbd elements for each key", () => {
    render(<KeyboardShortcutsHelp {...defaultProps} />)

    const dialogContent = screen.getByTestId("dialog-content")
    const kbdElements = dialogContent.querySelectorAll("kbd")
    expect(kbdElements.length).toBeGreaterThan(0)
  })

  test("shows + between multiple keys", () => {
    render(<KeyboardShortcutsHelp {...defaultProps} />)

    // Multiple + signs appear between keys, check at least one exists
    const plusSigns = screen.getAllByText("+")
    expect(plusSigns.length).toBeGreaterThan(0)
    expect(screen.getByText("Shift")).toBeInTheDocument()
    expect(screen.getByText("N")).toBeInTheDocument()
  })
})