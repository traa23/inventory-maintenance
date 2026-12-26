import React from "react";
import { ClipboardList } from "lucide-react";

export function Empty({ label = "Belum ada data untuk ditampilkan.", action }) {
    return (
        <div className="flex flex-col items-center justify-center gap-3 px-6 py-14 text-center">
            <div className="rounded-full bg-muted p-4 text-muted-foreground">
                <ClipboardList className="size-6" />
            </div>
            <p className="text-sm text-muted-foreground max-w-sm">{label}</p>
            {action && <div className="mt-2">{action}</div>}
        </div>
    );
}
