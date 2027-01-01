import { render, screen, fireEvent } from "@testing-library/react";
import "@testing-library/jest-dom/vitest";
import { BulkActionBar, BulkActionTrigger } from "../bulk-action-bar";
import { vi } from "vitest";

describe("BulkActionBar", () => {
  const defaultHandlers = {
    onDelete: vi.fn(),
    onCopy: vi.fn(),
    onMove: vi.fn(),
  };

  beforeEach(() => {
    vi.clearAllMocks();
  });

  it("renders null when selectedCount is 0", () => {
    render(<BulkActionBar selectedCount={0} {...defaultHandlers} />);

    expect(screen.queryByRole("status")).not.toBeInTheDocument();
    expect(screen.queryByText(/selected/)).not.toBeInTheDocument();
  });

  it("renders when selectedCount > 0", () => {
    render(<BulkActionBar selectedCount={3} {...defaultHandlers} />);

    expect(screen.getByRole("status")).toBeInTheDocument();
    expect(screen.getByText("3")).toBeInTheDocument();
    expect(screen.getByText("selected")).toBeInTheDocument();
  });

  it("shows correct count", () => {
    render(<BulkActionBar selectedCount={5} {...defaultHandlers} />);

    expect(screen.getByText("5")).toBeInTheDocument();
    expect(screen.getByText("selected")).toBeInTheDocument();
  });

  it("calls onDelete when Delete button clicked", () => {
    render(<BulkActionBar selectedCount={2} {...defaultHandlers} />);

    const deleteButton = screen.getByRole("button", { name: /delete 2 items/i });
    fireEvent.click(deleteButton);

    expect(defaultHandlers.onDelete).toHaveBeenCalledTimes(1);
  });

  it("calls onCopy when Copy button clicked", () => {
    render(<BulkActionBar selectedCount={2} {...defaultHandlers} />);

    const copyButton = screen.getByRole("button", { name: /copy 2 items/i });
    fireEvent.click(copyButton);

    expect(defaultHandlers.onCopy).toHaveBeenCalledTimes(1);
  });

  it("calls onMove when Move button clicked", () => {
    render(<BulkActionBar selectedCount={2} {...defaultHandlers} />);

    const moveButton = screen.getByRole("button", { name: /move 2 items/i });
    fireEvent.click(moveButton);

    expect(defaultHandlers.onMove).toHaveBeenCalledTimes(1);
  });

  it("does not render Copy button when onCopy not provided", () => {
    render(<BulkActionBar selectedCount={2} onDelete={defaultHandlers.onDelete} />);

    expect(screen.queryByRole("button", { name: /copy/i })).not.toBeInTheDocument();
  });

  it("does not render Move button when onMove not provided", () => {
    render(<BulkActionBar selectedCount={2} onDelete={defaultHandlers.onDelete} />);

    expect(screen.queryByRole("button", { name: /move/i })).not.toBeInTheDocument();
  });

  it("does not render Delete button when onDelete not provided", () => {
    render(<BulkActionBar selectedCount={2} onCopy={defaultHandlers.onCopy} />);

    expect(screen.queryByRole("button", { name: /delete/i })).not.toBeInTheDocument();
  });

  it("renders Clear button", () => {
    render(<BulkActionBar selectedCount={2} {...defaultHandlers} />);

    expect(screen.getByRole("button", { name: /clear selection/i })).toBeInTheDocument();
  });

  it("renders custom actions when provided", () => {
    render(
      <BulkActionBar
        selectedCount={2}
        {...defaultHandlers}
        onCustomActions={<button>Custom</button>}
      />
    );

    expect(screen.getByRole("button", { name: "Custom" })).toBeInTheDocument();
  });

  it("applies custom className", () => {
    const { container } = render(
      <BulkActionBar selectedCount={2} {...defaultHandlers} className="custom-class" />
    );

    expect(container.firstChild).toHaveClass("custom-class");
  });

  it("has correct aria-label", () => {
    render(<BulkActionBar selectedCount={3} {...defaultHandlers} />);

    expect(screen.getByRole("status")).toHaveAttribute(
      "aria-label",
      "Bulk actions for 3 selected items"
    );
  });
});

describe("BulkActionTrigger", () => {
  it("renders children", () => {
    render(
      <BulkActionTrigger selectedCount={0}>
        <span>Trigger</span>
      </BulkActionTrigger>
    );

    expect(screen.getByText("Trigger")).toBeInTheDocument();
  });

  it("does not show badge when selectedCount is 0", () => {
    render(
      <BulkActionTrigger selectedCount={0}>
        <span>Trigger</span>
      </BulkActionTrigger>
    );

    expect(screen.queryByText("0")).not.toBeInTheDocument();
  });

  it("shows badge with count when selectedCount > 0", () => {
    render(
      <BulkActionTrigger selectedCount={5}>
        <span>Trigger</span>
      </BulkActionTrigger>
    );

    expect(screen.getByText("5")).toBeInTheDocument();
  });

  it("shows 99+ when count exceeds 99", () => {
    render(
      <BulkActionTrigger selectedCount={100}>
        <span>Trigger</span>
      </BulkActionTrigger>
    );

    expect(screen.getByText("99+")).toBeInTheDocument();
  });

  it("applies custom className", () => {
    const { container } = render(
      <BulkActionTrigger selectedCount={5} className="custom-trigger">
        <span>Trigger</span>
      </BulkActionTrigger>
    );

    expect(container.firstChild).toHaveClass("custom-trigger");
  });

  it("has aria-label with count", () => {
    render(
      <BulkActionTrigger selectedCount={3}>
        <span>Trigger</span>
      </BulkActionTrigger>
    );

    expect(screen.getByText("3").closest("span")).toHaveAttribute(
      "aria-label",
      "3 items selected"
    );
  });
});