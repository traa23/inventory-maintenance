import React from "react";
import { Badge } from "@/components/ui";
import { priorityLabel } from "@/lib/format";

const DAY = 24 * 60 * 60 * 1000;

const daysSince = (value) =>
    Math.max(1, Math.floor((Date.now() - new Date(value).getTime()) / DAY));

/** Terlambat dari target, atau terlalu lama terbuka jika tidak punya target. */
export function OverdueBadge({ wo }) {
    if (!wo.is_overdue) return null;

    return (
        <Badge variant="destructive" className="whitespace-nowrap">
            {wo.target_selesai_at
                ? `Terlambat ${daysSince(wo.target_selesai_at)} hari`
                : `Sudah ${daysSince(wo.dibuat_at || wo.created_at)} hari`}
        </Badge>
    );
}

const PRIORITY_VARIANTS = { high: "destructive", medium: "warning", low: "secondary" };

export function PriorityBadge({ value }) {
    return (
        <Badge variant={PRIORITY_VARIANTS[value] || "warning"}>
            {priorityLabel(value)}
        </Badge>
    );
}
