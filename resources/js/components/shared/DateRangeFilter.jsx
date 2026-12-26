import React from "react";
import { X } from "lucide-react";
import { Button, Input } from "@/components/ui";

export function DateRangeFilter({ start, end, onChange }) {
    return (
        <div className="flex w-full items-center gap-1.5 sm:w-auto">
            <Input
                type="date"
                aria-label="Dari tanggal"
                title="Dari tanggal"
                value={start}
                max={end || undefined}
                onChange={(e) => onChange({ start_date: e.target.value })}
                className="h-9 min-w-0 flex-1 px-2 text-xs sm:w-34 sm:flex-none"
            />
            <span className="text-xs text-muted-foreground">s/d</span>
            <Input
                type="date"
                aria-label="Sampai tanggal"
                title="Sampai tanggal"
                value={end}
                min={start || undefined}
                onChange={(e) => onChange({ end_date: e.target.value })}
                className="h-9 min-w-0 flex-1 px-2 text-xs sm:w-34 sm:flex-none"
            />
            {(start || end) && (
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    className="size-9 shrink-0"
                    aria-label="Hapus filter tanggal"
                    title="Hapus filter tanggal"
                    onClick={() => onChange({ start_date: "", end_date: "" })}
                >
                    <X className="size-4" />
                </Button>
            )}
        </div>
    );
}
