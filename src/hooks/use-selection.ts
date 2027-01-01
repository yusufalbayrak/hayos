import { useState, useCallback, useMemo } from "react";

interface UseSelectionOptions<T> {
  items: T[];
  getKey: (item: T) => string;
  onChange?: (selectedKeys: Set<string>) => void;
}

interface UseSelectionReturn<T> {
  selectedKeys: Set<string>;
  toggle: (key: string) => void;
  toggleAll: () => void;
  clear: () => void;
  isSelected: (key: string) => boolean;
  isAllSelected: boolean;
  selectedCount: number;
  selectedItems: T[];
}

export function useSelection<T>({
  items,
  getKey,
  onChange,
}: UseSelectionOptions<T>): UseSelectionReturn<T> {
  const [selectedKeys, setSelectedKeys] = useState<Set<string>>(new Set());

  const itemKeys = useMemo(
    () => new Set(items.map(getKey)),
    [items, getKey]
  );

  const selectedCount = selectedKeys.size;
  const isAllSelected =
    selectedCount > 0 && selectedCount === itemKeys.size && [...selectedKeys].every((k) => itemKeys.has(k));
  const selectedItems = useMemo(
    () => items.filter((item) => selectedKeys.has(getKey(item))),
    [items, getKey, selectedKeys]
  );

  const toggle = useCallback(
    (key: string) => {
      setSelectedKeys((prev) => {
        const next = new Set(prev);
        if (next.has(key)) {
          next.delete(key);
        } else {
          next.add(key);
        }
        onChange?.(next);
        return next;
      });
    },
    [onChange]
  );

  const toggleAll = useCallback(() => {
    setSelectedKeys((prev) => {
      const next = new Set(prev);
      if (isAllSelected) {
        next.clear();
      } else {
        itemKeys.forEach((key) => next.add(key));
      }
      onChange?.(next);
      return next;
    });
  }, [isAllSelected, itemKeys, onChange]);

  const clear = useCallback(() => {
    setSelectedKeys((prev) => {
      const next = new Set(prev);
      next.clear();
      onChange?.(next);
      return next;
    });
  }, [onChange]);

  const isSelected = useCallback(
    (key: string) => selectedKeys.has(key),
    [selectedKeys]
  );

  return {
    selectedKeys,
    toggle,
    toggleAll,
    clear,
    isSelected,
    isAllSelected,
    selectedCount,
    selectedItems,
  };
}