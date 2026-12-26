import React from "react";
import { Link, router, usePage } from "@inertiajs/react";
import { ClipboardList, Plus, Search } from "lucide-react";
import { Badge, Button, Input } from "./ui";
import { AppLayout } from "./layout/app-layout";

export const urls = {
    dashboard: "/admin",
    barang: "/admin/barang",
    pic: "/admin/pic",
    teknisi: "/admin/teknisi",
    penukaran: "/admin/penukaran",
    wo: "/admin/wo",
    audit: "/admin/audit",
    opname: "/admin/penyesuaian-stok",
    laporan: "/admin/laporan",
    profile: "/admin/profile",
    backup: "/admin/backup",
};

export const rows = (value) =>
    Array.isArray(value) ? value : (value?.data ?? []);

/** Admin dan Supervisor: ubah data master, koreksi stok, pembatalan, dan ekspor. */
export const useCanManageInventory = () =>
    Boolean(usePage().props.auth?.can_manage_inventory);

export const fmtDate = (value) =>
    value
        ? new Intl.DateTimeFormat("id-ID", {
              dateStyle: "medium",
              timeStyle: "short",
          }).format(new Date(value))
        : "—";

export const fmtNumber = (value) =>
    new Intl.NumberFormat("id-ID").format(Number(value ?? 0));

export const statusVariant = (value) =>
    ({
        ready: "success",
        completed: "success",
        berhasil: "success",
        aktif: "success",
        open: "info",
        "in progress": "warning",
        in_progress: "warning",
        repair: "warning",
        scrap: "destructive",
        failed: "destructive",
        gagal: "destructive",
        cancelled: "outline",
        nonaktif: "outline",
    })[String(value ?? "").toLowerCase()] || "secondary";

export const statusLabel = (value) =>
    ({
        in_progress: "Dalam proses",
        completed: "Selesai",
        failed: "Gagal / Scrap",
        cancelled: "Dibatalkan",
        open: "Terbuka",
        repair: "Perbaikan",
        ready: "Siap pakai",
        scrap: "Scrap",
    })[String(value ?? "").toLowerCase()] ||
    value ||
    "—";

export function Status({ value }) {
    return <Badge variant={statusVariant(value)}>{statusLabel(value)}</Badge>;
}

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

export function Pagination({ data }) {
    if (!data?.links || data.links.length <= 3) return null;

    return (
        <div className="flex flex-wrap items-center justify-end gap-1.5 border-t border-border px-6 py-4">
            {data.links.map((link, index) => (
                <Button
                    key={index}
                    variant={link.active ? "default" : "outline"}
                    size="sm"
                    disabled={!link.url}
                    onClick={() =>
                        router.visit(link.url, {
                            preserveState: true,
                            preserveScroll: true,
                        })
                    }
                >
                    <span dangerouslySetInnerHTML={{ __html: link.label }} />
                </Button>
            ))}
        </div>
    );
}

export function Workspace({
    title,
    eyebrow,
    description,
    actions,
    children,
    breadcrumbs = [],
    autoReload = true,
    reloadInterval = 4000,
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

export function SearchBox({ value, onChange, placeholder = "Cari data..." }) {
    return (
        <div className="relative w-full sm:w-72">
            <Search
                className="absolute left-3 top-2.5 text-muted-foreground"
                size={16}
            />
            <Input
                value={value}
                onChange={(e) => onChange(e.target.value)}
                placeholder={placeholder}
                className="pl-9 h-9"
            />
        </div>
    );
}

export function NewButton({ href, children }) {
    return (
        <Button asChild>
            <Link href={href}>
                <Plus className="size-4" />
                {children}
            </Link>
        </Button>
    );
}
