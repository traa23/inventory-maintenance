import React from "react";
import { Head, usePage, usePoll } from "@inertiajs/react";
import { CheckCircle2, AlertCircle } from "lucide-react";
import { SidebarProvider, SidebarInset } from "@/components/ui/sidebar";
import { AppSidebar } from "./sidebar";
import { Header } from "./header";

function AutoReloader({ interval = 4000 }) {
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
    reloadInterval = 4000,
    children,
}) {
    const { flash = {} } = usePage().props;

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
                        <div className="space-y-1">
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
                            <div className="no-print flex items-center gap-2 pt-2 sm:pt-0">
                                {actions}
                            </div>
                        )}
                    </div>

                    {/* Flash Notifications */}
                    {flash.success && (
                        <div
                            role="status"
                            className="flex items-center gap-3 rounded-lg border border-emerald-500/20 bg-emerald-500/10 p-3.5 text-sm font-medium text-emerald-800 dark:text-emerald-300"
                        >
                            <CheckCircle2 className="size-4 text-emerald-600 dark:text-emerald-400 shrink-0" />
                            <span>{flash.success}</span>
                        </div>
                    )}

                    {flash.error && (
                        <div
                            role="alert"
                            className="flex items-center gap-3 rounded-lg border border-destructive/20 bg-destructive/10 p-3.5 text-sm font-medium text-destructive"
                        >
                            <AlertCircle className="size-4 shrink-0" />
                            <span>{flash.error}</span>
                        </div>
                    )}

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
