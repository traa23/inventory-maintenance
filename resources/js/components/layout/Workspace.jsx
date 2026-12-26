import React from "react";
import { AppLayout } from "./AppLayout";

export function Workspace({
    title,
    eyebrow,
    description,
    actions,
    children,
    breadcrumbs = [],
    autoReload = true,
    reloadInterval = 30000,
}) {
    // Generate breadcrumbs if not provided
    const crumbs =
        breadcrumbs.length > 0
            ? breadcrumbs
            : [{ label: eyebrow || "Manajemen" }, { label: title }];

    return (
        <AppLayout
            title={title}
            description={description}
            breadcrumbs={crumbs}
            actions={actions}
            autoReload={autoReload}
            reloadInterval={reloadInterval}
        >
            {children}
        </AppLayout>
    );
}
