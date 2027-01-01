"use client"

import * as React from "react"
import { cn } from "cn"

interface KbdProps extends React.ComponentProps<"kbd"> {}

export function Kbd({ className, ...props }: KbdProps) {
  return (
    <kbd
      data-slot="kbd"
      className={cn(
        "inline-flex h-6 min-w-[1.5rem] items-center justify-center rounded border border-border bg-background px-1.5 text-[0.7rem] font-mono",
        className
      )}
      {...props}
    />
  )
}