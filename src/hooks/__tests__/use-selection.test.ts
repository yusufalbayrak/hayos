import { renderHook, act } from "@testing-library/react";
import { vi } from "vitest";
import { useSelection } from "../use-selection";

describe("useSelection", () => {
  const items = [
    { id: "1", name: "Item 1" },
    { id: "2", name: "Item 2" },
    { id: "3", name: "Item 3" },
  ];
  const getKey = (item: typeof items[0]) => item.id;

  it("initializes with empty selection", () => {
    const { result } = renderHook(() =>
      useSelection({ items, getKey })
    );

    expect(result.current.selectedKeys.size).toBe(0);
    expect(result.current.selectedCount).toBe(0);
    expect(result.current.isAllSelected).toBe(false);
    expect(result.current.selectedItems).toEqual([]);
  });

  it("toggles individual items", () => {
    const { result } = renderHook(() =>
      useSelection({ items, getKey })
    );

    act(() => {
      result.current.toggle("1");
    });

    expect(result.current.isSelected("1")).toBe(true);
    expect(result.current.selectedCount).toBe(1);
    expect(result.current.selectedItems).toHaveLength(1);
    expect(result.current.selectedItems[0].id).toBe("1");

    act(() => {
      result.current.toggle("1");
    });

    expect(result.current.isSelected("1")).toBe(false);
    expect(result.current.selectedCount).toBe(0);
  });

  it("toggles all items", () => {
    const { result } = renderHook(() =>
      useSelection({ items, getKey })
    );

    act(() => {
      result.current.toggleAll();
    });

    expect(result.current.selectedCount).toBe(3);
    expect(result.current.isAllSelected).toBe(true);
    expect(result.current.selectedItems).toHaveLength(3);

    act(() => {
      result.current.toggleAll();
    });

    expect(result.current.selectedCount).toBe(0);
    expect(result.current.isAllSelected).toBe(false);
  });

  it("clears selection", () => {
    const { result } = renderHook(() =>
      useSelection({ items, getKey })
    );

    act(() => {
      result.current.toggle("1");
      result.current.toggle("2");
    });

    expect(result.current.selectedCount).toBe(2);

    act(() => {
      result.current.clear();
    });

    expect(result.current.selectedCount).toBe(0);
    expect(result.current.isAllSelected).toBe(false);
  });

  it("handles onChange callback", () => {
    const onChange = vi.fn();
    const { result } = renderHook(() =>
      useSelection({ items, getKey, onChange })
    );

    act(() => {
      result.current.toggle("1");
    });

    expect(onChange).toHaveBeenCalledWith(expect.any(Set));
    expect(onChange.mock.calls[0][0].has("1")).toBe(true);

    act(() => {
      result.current.toggle("2");
    });

    expect(onChange).toHaveBeenCalledTimes(2);
  });

  it("returns correct selectedItems", () => {
    const { result } = renderHook(() =>
      useSelection({ items, getKey })
    );

    act(() => {
      result.current.toggle("1");
      result.current.toggle("3");
    });

    expect(result.current.selectedItems).toHaveLength(2);
    expect(result.current.selectedItems.map((i) => i.id)).toEqual(["1", "3"]);
  });

  it("handles empty items array", () => {
    const { result } = renderHook(() =>
      useSelection({ items: [], getKey })
    );

    expect(result.current.selectedCount).toBe(0);
    expect(result.current.isAllSelected).toBe(false);
    expect(result.current.selectedItems).toEqual([]);

    act(() => {
      result.current.toggleAll();
    });

    expect(result.current.selectedCount).toBe(0);
    expect(result.current.isAllSelected).toBe(false);
  });

  it("handles duplicate keys gracefully", () => {
    const duplicateItems = [
      { id: "1", name: "Item 1" },
      { id: "1", name: "Item 1 Duplicate" },
      { id: "2", name: "Item 2" },
    ];
    const { result } = renderHook(() =>
      useSelection({ items: duplicateItems, getKey })
    );

    act(() => {
      result.current.toggle("1");
    });

    expect(result.current.selectedCount).toBe(1);
    expect(result.current.selectedItems).toHaveLength(2);
  });
});