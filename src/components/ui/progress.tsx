import * as React from "react"
import { cn } from "cn"

function Progress({
  className,
  value = 0,
  ...props
}: Omit<React.ComponentProps<"progress">, "value"> & { value?: number }) {
  return (
    <progress
      data-slot="progress"
      max={100}
      value={Math.max(0, Math.min(100, value))}
      className={cn(
        "hayos-progress h-2 w-full overflow-hidden rounded-full",
        className
      )}
      {...props}
    />
  )
}

export { Progress }
