import { cn } from "cn"

function LoadingSkeleton({ className, ...props }: React.ComponentProps<"div">) {
  return (
    <div
      data-slot="loading-skeleton"
      className={cn("animate-pulse rounded-md bg-muted", className)}
      {...props}
    />
  )
}

function CardSkeleton({ className, ...props }: React.ComponentProps<"div">) {
  return (
    <div
      data-slot="card-skeleton"
      className={cn("group flex flex-col gap-4 rounded-lg border border-border bg-card p-5", className)}
      {...props}
    >
      <div className="flex items-start justify-between gap-4">
        <div className="min-w-0 space-y-2">
          <LoadingSkeleton className="h-4 w-3/4 rounded" />
          <LoadingSkeleton className="h-7 w-1/2 rounded" />
          <LoadingSkeleton className="h-3 w-2/3 rounded" />
        </div>
        <LoadingSkeleton className="size-9 shrink-0 rounded-md border border-primary/15 bg-primary/8" />
      </div>
    </div>
  )
}

function TableSkeleton({ className, rows = 5, columns = 5, ...props }: React.ComponentProps<"div"> & { rows?: number; columns?: number }) {
  return (
    <div
      data-slot="table-skeleton"
      className={cn("relative w-full overflow-x-auto", className)}
      {...props}
    >
      <table className="w-full caption-bottom text-sm">
        <thead>
          <tr className="border-b">
            {Array.from({ length: columns }, (_, i) => (
              <th key={i} className="h-10 px-2 text-left align-middle font-medium whitespace-nowrap">
                <LoadingSkeleton className="h-4 w-full rounded" />
              </th>
            ))}
          </tr>
        </thead>
        <tbody>
          {Array.from({ length: rows }, (_, rowIndex) => (
            <tr key={rowIndex} className="border-b transition-colors hover:bg-muted/50">
              {Array.from({ length: columns }, (_, colIndex) => (
                <td key={colIndex} className="p-2 align-middle whitespace-nowrap">
                  <LoadingSkeleton className="h-4 w-full rounded" />
                </td>
              ))}
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  )
}

function EditorSkeleton({ className, ...props }: React.ComponentProps<"div">) {
  return (
    <div
      data-slot="editor-skeleton"
      className={cn("grid gap-[13px] xl:grid-cols-[minmax(0,1fr)_18rem]", className)}
      {...props}
    >
      <div className="space-y-[13px]">
        <CardSkeleton />
        <CardSkeleton />
        <CardSkeleton />
        <CardSkeleton />
        <CardSkeleton className="xl:col-span-2" />
        <CardSkeleton className="xl:col-span-2" />
        <CardSkeleton className="xl:col-span-2" />
      </div>
      <aside className="space-y-[13px]">
        <CardSkeleton />
        <CardSkeleton />
        <CardSkeleton />
      </aside>
    </div>
  )
}

export { LoadingSkeleton, CardSkeleton, TableSkeleton, EditorSkeleton }