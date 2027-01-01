import { Button } from "@/components/ui/button";
import { Plus } from "lucide-react";
import { cn } from "cn";

export interface EmptyStateWithActionProps {
  title: string;
  description?: string;
  actionLabel: string;
  onAction: () => void;
  variant?: "default" | "centered";
  className?: string;
}

export function EmptyStateWithAction({
  title,
  description,
  actionLabel,
  onAction,
  variant = "default",
  className,
}: EmptyStateWithActionProps) {
  return (
    <div
      className={cn(
        "flex flex-col gap-4",
        variant === "centered" && "items-center text-center",
        className
      )}
    >
      <div className={cn("flex flex-col gap-1", variant === "centered" && "items-center")}>
        <h3 className="text-lg font-semibold text-foreground">{title}</h3>
        {description && (
          <p className="text-sm text-muted-foreground">{description}</p>
        )}
      </div>
      <Button onClick={onAction} data-icon="inline-start">
        <Plus className="size-4" aria-hidden="true" />
        {actionLabel}
      </Button>
    </div>
  );
}