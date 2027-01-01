import "@testing-library/jest-dom"
import { vi } from "vitest"

// Mock ResizeObserver (class: cmdk gibi `new` ile kullananlar için)
global.ResizeObserver = class {
  observe = vi.fn()
  unobserve = vi.fn()
  disconnect = vi.fn()
} as unknown as typeof ResizeObserver

// Mock matchMedia
Object.defineProperty(window, "matchMedia", {
  writable: true,
  value: vi.fn().mockImplementation((query) => ({
    matches: false,
    media: query,
    onchange: null,
    addListener: vi.fn(),
    removeListener: vi.fn(),
    addEventListener: vi.fn(),
    removeEventListener: vi.fn(),
    dispatchEvent: vi.fn(),
  })),
})

// Mock scrollTo
window.scrollTo = vi.fn()

// jsdom'da yok: cmdk seçili öğeyi kaydırır
Element.prototype.scrollIntoView = vi.fn() as unknown as typeof Element.prototype.scrollIntoView