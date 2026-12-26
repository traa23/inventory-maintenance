import React from "react";
import { Link, usePage } from "@inertiajs/react";
import { Bell, CheckCircle2, ClipboardList, KeyRound, PackageOpen } from "lucide-react";
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu";
import { fmtNumber } from "@/lib/format";
import { urls } from "@/lib/urls";

/** Hal yang perlu ditindak. Jumlahnya ikut diperbarui bersama data halaman. */
export function NotificationBell() {
    const { low_stock = 0, overdue_wo = 0, password_requests = 0 } = usePage().props.attention ?? {};
    const items = [
        {
            count: password_requests,
            title: `${fmtNumber(password_requests)} pengguna lupa kata sandi`,
            description: "Beri kata sandi sementara",
            href: `${urls.users}?status=lupa-sandi`,
            icon: KeyRound,
        },
        {
            count: low_stock,
            title: `${fmtNumber(low_stock)} barang stoknya menipis`,
            description: "Sudah mencapai batas minimum",
            href: `${urls.barang}?status=menipis`,
            icon: PackageOpen,
        },
        {
            count: overdue_wo,
            title: `${fmtNumber(overdue_wo)} Work Order terlambat`,
            description: "Lewat target, atau lebih dari 30 hari",
            href: `${urls.wo}?status=overdue`,
            icon: ClipboardList,
        },
    ].filter((item) => item.count > 0);
    const total = low_stock + overdue_wo + password_requests;

    return (
        <DropdownMenu>
            <DropdownMenuTrigger
                aria-label={total ? `Notifikasi, ${total} perlu ditindak` : "Notifikasi"}
                title="Notifikasi"
                className="relative inline-flex size-9 items-center justify-center rounded-lg text-muted-foreground transition-colors hover:bg-muted hover:text-foreground focus-visible:outline-2 focus-visible:outline-ring"
            >
                <Bell className="size-[18px]" />
                {total > 0 && (
                    <span className="absolute -right-0.5 -top-0.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-red-600 px-1 text-[10px] font-semibold leading-none text-white">
                        {total > 99 ? "99+" : total}
                    </span>
                )}
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="w-72">
                <DropdownMenuLabel>Perlu ditindak</DropdownMenuLabel>
                <DropdownMenuSeparator />
                {items.map(({ title, description, href, icon: Icon }) => (
                    <DropdownMenuItem key={href} asChild>
                        <Link href={href} className="flex w-full cursor-pointer items-start gap-3 py-2">
                            <Icon className="mt-0.5 size-4 shrink-0 text-muted-foreground" />
                            <span className="min-w-0">
                                <span className="block text-sm font-medium text-foreground">{title}</span>
                                <span className="block text-xs text-muted-foreground">{description}</span>
                            </span>
                        </Link>
                    </DropdownMenuItem>
                ))}
                {!items.length && (
                    <p className="flex items-center gap-2 px-2 py-4 text-sm text-muted-foreground">
                        <CheckCircle2 className="size-4 text-emerald-600 dark:text-emerald-400" />
                        Semua aman, tidak ada yang perlu ditindak.
                    </p>
                )}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
