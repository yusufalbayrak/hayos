import { describe, it, expect, vi } from "vitest";
import { render, screen, fireEvent } from "@testing-library/react";
import "@testing-library/jest-dom/vitest";
import { EmptyStateWithAction } from "../empty-state-with-action";

describe("EmptyStateWithAction", () => {
  it("renders title and description", () => {
    render(
      <EmptyStateWithAction
        title="No items yet"
        description="Get started by creating your first item"
        actionLabel="Create item"
        onAction={vi.fn()}
      />
    );

    expect(screen.getByText("No items yet")).toBeInTheDocument();
    expect(screen.getByText("Get started by creating your first item")).toBeInTheDocument();
  });

  it("renders action button with Plus icon", () => {
    render(
      <EmptyStateWithAction
        title="No items yet"
        actionLabel="Create item"
        onAction={vi.fn()}
      />
    );

    const button = screen.getByRole("button", { name: /create item/i });
    expect(button).toBeInTheDocument();
    expect(button.querySelector("svg")).toBeInTheDocument();
  });

  it("calls onAction when button is clicked", () => {
    const onAction = vi.fn();
    render(
      <EmptyStateWithAction
        title="No items yet"
        actionLabel="Create item"
        onAction={onAction}
      />
    );

    const button = screen.getByRole("button", { name: /create item/i });
    fireEvent.click(button);
    expect(onAction).toHaveBeenCalledTimes(1);
  });

  it("renders without description when not provided", () => {
    render(
      <EmptyStateWithAction
        title="No items yet"
        actionLabel="Create item"
        onAction={vi.fn()}
      />
    );

    expect(screen.queryByText("Get started")).not.toBeInTheDocument();
  });

  it("applies centered variant classes", () => {
    const { container } = render(
      <EmptyStateWithAction
        title="No items yet"
        actionLabel="Create item"
        onAction={vi.fn()}
        variant="centered"
      />
    );

    const wrapper = container.firstChild as HTMLElement;
    expect(wrapper).toHaveClass("items-center");
    expect(wrapper).toHaveClass("text-center");
  });

  it("applies custom className", () => {
    const { container } = render(
      <EmptyStateWithAction
        title="No items yet"
        actionLabel="Create item"
        onAction={vi.fn()}
        className="custom-class"
      />
    );

    const wrapper = container.firstChild as HTMLElement;
    expect(wrapper).toHaveClass("custom-class");
  });
});