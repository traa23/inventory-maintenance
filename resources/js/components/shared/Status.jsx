import React from "react";
import { Badge } from "@/components/ui";
import { statusLabel, statusVariant } from "@/lib/format";

export function Status({ value }) {
    return <Badge variant={statusVariant(value)}>{statusLabel(value)}</Badge>;
}
