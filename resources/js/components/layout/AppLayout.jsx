import React from "react";
import { Head, usePoll } from "@inertiajs/react";
import { SidebarProvider, SidebarInset } from "@/components/ui/sidebar";
import { AppSidebar } from "./AppSidebar";
import { Header } from "./Header";

function AutoReloader({ interval = 30000 }) {
    usePoll(
        interval,
        {
            preserveScroll: true,
            preserveState: true,
        },
        {
            autoStart: true,
            keepAlive: false,
        }
    );

    return null;
}

export function AppLayout({
    title,
    description,
    breadcrumbs = [],
    actions,
    autoReload = true,
    reloadInterval = 30000,
    children,
}) {
    return (
        <SidebarProvider defaultOpen={true}>
            <Head title={`${title} · Besmindo Inventory`} />

            {/* Background Auto-Reloader */}
            {autoReload && <AutoReloader interval={reloadInterval} />}

            {/* Official Shadcn Sidebar */}
            <AppSidebar />

            {/* Main Content Area using SidebarInset */}
            <SidebarInset className="flex flex-col min-h-screen min-w-0 bg-background">
                <Header breadcrumbs={breadcrumbs} autoReload={autoReload} />

                <div className="flex-1 px-4 py-6 sm:px-6 md:px-8 w-full space-y-6">
                    {/* Page Title & Actions */}
                    <div className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                        <div className="min-w-0 space-y-1">
                            <h1 className="wrap-anywhere text-2xl font-bold tracking-tight text-foreground sm:text-3xl">
                                {title}
                            </h1>
                            {description && (
                                <p className="text-sm text-muted-foreground leading-relaxed">
                                    {description}
                                </p>
                            )}
                        </div>
                        {actions && (
                            <div className="no-print flex flex-wrap items-center gap-2 pt-2 sm:shrink-0 sm:pt-0">
                                {actions}
                            </div>
                        )}
                    </div>

                    {/* Page Body */}
                    <div className="space-y-6">{children}</div>
                </div>

                {/* Footer */}
                <footer className="no-print border-t border-border mt-auto py-4 px-4 sm:px-6 md:px-8 text-center text-xs text-muted-foreground">
                    © PT Besmindo Materi Sewatama · Sistem Informasi Manajemen
                    Penukaran & Perbaikan Barang
                </footer>
            </SidebarInset>
        </SidebarProvider>
    );
}
