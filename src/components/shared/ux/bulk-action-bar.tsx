"use client";

import * as React from "react";
import { cn } from "cn";
import { Button } from "@/components/ui/button";
import {
  Trash2,
  Copy,
  Move,
  Check,
  X,
} from "lucide-react";

interface BulkActionBarProps {
  selectedCount: number;
  onDelete?: () => void;
  onCopy?: () => void;
  onMove?: () => void;
  onCustomActions?: React.ReactNode;
  className?: string;
}

export function BulkActionBar({
  selectedCount,
  onDelete,
  onCopy,
  onMove,
  onCustomActions,
  className,
}: BulkActionBarProps) {
  if (selectedCount === 0) {
    return null;
  }

  return (
    <div
      className={cn(
        "fixed bottom-0 left-0 right-0 z-50 border-t border-border bg-background/95 backdrop-blur supports-[backdrop-filter]:bg-background/60 shadow-lg",
        "px-4 py-3 sm:px-6 lg:px-8",
        className
      )}
      data-slot="bulk-action-bar"
      role="status"
      aria-live="polite"
      aria-label={`Bulk actions for ${selectedCount} selected items`}
    >
      <div className="mx-auto flex max-w-7xl items-center justify-between gap-4">
        <div className="flex items-center gap-3 text-sm font-medium text-foreground">
          <span className="flex items-center gap-1.5">
            <Check className="size-4 text-primary" aria-hidden="true" />
            <span>{selectedCount}</span>
            <span className="text-muted-foreground">selected</span>
          </span>
        </div>

        <div className="flex items-center gap-2">
          {onCopy && (
            <Button
              variant="ghost"
              size="sm"
              onClick={onCopy}
              className="gap-1.5"
              aria-label={`Copy ${selectedCount} items`}
            >
              <Copy className="size-3.5" aria-hidden="true" />
              <span>Copy</span>
            </Button>
          )}

          {onMove && (
            <Button
              variant="ghost"
              size="sm"
              onClick={onMove}
              className="gap-1.5"
              aria-label={`Move ${selectedCount} items`}
            >
              <Move className="size-3.5" aria-hidden="true" />
              <span>Move</span>
            </Button>
          )}

          {onCustomActions}

          {onDelete && (
            <Button
              variant="destructive"
              size="sm"
              onClick={onDelete}
              className="gap-1.5"
              aria-label={`Delete ${selectedCount} items`}
            >
              <Trash2 className="size-3.5" aria-hidden="true" />
              <span>Delete</span>
            </Button>
          )}

          <Button
            variant="ghost"
            size="sm"
            onClick={() => window.dispatchEvent(new CustomEvent("bulk-action-clear"))}
            className="gap-1.5"
            aria-label="Clear selection"
          >
            <X className="size-3.5" aria-hidden="true" />
            <span>Clear</span>
          </Button>
        </div>
      </div>
    </div>
  );
}

export function BulkActionTrigger({
  children,
  selectedCount,
  className,
}: {
  children: React.ReactNode;
  selectedCount: number;
  className?: string;
}) {
  return (
    <div className={cn("relative", className)}>
      {children}
      {selectedCount > 0 && (
        <span
          className={cn(
            "absolute -top-2 -right-2 flex h-5 min-w-5 items-center justify-center rounded-full bg-primary text-primary-foreground text-xs font-medium px-1.5",
            "animate-in fade-in zoom-in-95"
          )}
          aria-label={`${selectedCount} items selected`}
        >
          {selectedCount > 99 ? "99+" : selectedCount}
        </span>
      )}
    </div>
  );
}