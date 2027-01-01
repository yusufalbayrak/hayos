import { render, screen } from "@testing-library/react"
import userEvent from "@testing-library/user-event"
import { describe, test, expect } from "vitest"
import "@testing-library/jest-dom/vitest"
import { MemoryRouter } from "react-router-dom"
import { QueryClient, QueryClientProvider } from "@tanstack/react-query"
import { RichTextEditor } from "../rich-text-editor"
import { pt } from "@/lib/i18n"

const renderEditor = (value = "") => {
  const client = new QueryClient()
  return render(
    <MemoryRouter>
      <QueryClientProvider client={client}>
        <RichTextEditor value={value} onChange={() => {}} />
      </QueryClientProvider>
    </MemoryRouter>,
  )
}

describe("RichTextEditor", () => {
  test(pt("gorsel_butonu_medya_dialogunu_acar"), async () => {
    const user = userEvent.setup()
    renderEditor()
    await user.click(screen.getByLabelText(pt("gorsel_ekle")))
    expect(screen.getByText(pt("gorsel_sec"))).toBeInTheDocument()
  })
})