import React from "react";
import { Link, usePage } from "@inertiajs/react";
import {
    Boxes,
    ClipboardCheck,
    Database,
    FileBarChart,
    LayoutDashboard,
    Package,
    PackagePlus,
    ShieldCheck,
    SlidersHorizontal,
    UserCog,
    Users,
    Wrench,
} from "lucide-react";
import {
    Sidebar,
    SidebarContent,
    SidebarGroup,
    SidebarGroupContent,
    SidebarGroupLabel,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarRail,
} from "@/components/ui/sidebar";

export const navGroups = [
    {
        title: "Ringkasan",
        items: [
            {
                title: "Dashboard",
                href: "/admin",
                icon: LayoutDashboard,
            },
            {
                title: "Rekap Laporan",
                href: "/admin/laporan",
                icon: FileBarChart,
            },
        ],
    },
    {
        title: "Operasional",
        items: [
            {
                title: "Penukaran Barang",
                href: "/admin/penukaran",
                icon: Boxes,
            },
            {
                title: "Work Order (WO)",
                href: "/admin/wo",
                icon: ClipboardCheck,
            },
            {
                title: "Barang Masuk",
                href: "/admin/barang-masuk",
                icon: PackagePlus,
            },
            {
                title: "Penyesuaian Stok",
                href: "/admin/penyesuaian-stok",
                icon: SlidersHorizontal,
            },
        ],
    },
    {
        title: "Data Master",
        items: [
            {
                title: "Master Barang",
                href: "/admin/barang",
                icon: Package,
            },
            {
                title: "PIC Lapangan",
                href: "/admin/pic",
                icon: Users,
            },
            {
                title: "Teknisi Maintenance",
                href: "/admin/teknisi",
                icon: Wrench,
            },
        ],
    },
    {
        title: "Keamanan & Pengaturan",
        superAdminOnly: true,
        items: [
            {
                title: "Audit Trail",
                href: "/admin/audit",
                icon: ShieldCheck,
            },
            {
                title: "Kelola Pengguna",
                href: "/admin/users",
                icon: UserCog,
            },
            {
                title: "Cadangan Database",
                href: "/admin/backup",
                icon: Database,
            },
        ],
    },
];

export function AppSidebar(props) {
    const { auth = {} } = usePage().props;
    const isSuperAdmin = Boolean(auth.is_super_admin);
    const currentUrl = usePage().url?.split("?")[0] || "";

    const visibleGroups = navGroups.filter(
        (group) => !group.superAdminOnly || isSuperAdmin
    );

    return (
        <Sidebar collapsible="icon" {...props}>
            {/* Header Brand */}
            <SidebarHeader className="border-b border-sidebar-border p-3">
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton
                            size="lg"
                            asChild
                            className="hover:bg-transparent active:bg-transparent px-2"
                        >
                            <Link
                                href="/admin"
                                className="flex items-center gap-3"
                                title="PT Besmindo Materi Sewatama"
                            >
                                <div className="flex aspect-square size-8 items-center justify-center rounded-lg bg-white p-1 border border-border shadow-xs shrink-0">
                                    <img
                                        src="/images/logo-icon.png"
                                        alt="Besmindo"
                                        className="size-6 object-contain"
                                    />
                                </div>
                                <div className="grid flex-1 text-left text-sm leading-tight group-data-[collapsible=icon]:hidden">
                                    <img
                                        src="/images/logo.png"
                                        alt="PT Besmindo Materi Sewatama"
                                        className="h-7 w-auto max-w-[150px] object-contain dark:rounded dark:bg-white dark:px-1.5 dark:py-0.5"
                                    />
                                    <span className="text-[10px] text-muted-foreground mt-0.5 truncate">
                                        Inventory & Maintenance
                                    </span>
                                </div>
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            {/* Content Navigation */}
            <SidebarContent className="px-2 py-2">
                {visibleGroups.map((group) => (
                    <SidebarGroup key={group.title} className="py-1">
                        <SidebarGroupLabel className="text-[11px] font-semibold text-muted-foreground uppercase tracking-wider px-2">
                            {group.title}
                        </SidebarGroupLabel>
                        <SidebarGroupContent>
                            <SidebarMenu>
                                {group.items.map((item) => {
                                    const Icon = item.icon;
                                    const isActive =
                                        item.href === "/admin"
                                            ? currentUrl === item.href
                                            : `${currentUrl}/`.startsWith(`${item.href}/`);

                                    return (
                                        <SidebarMenuItem key={item.href}>
                                            <SidebarMenuButton
                                                asChild
                                                isActive={isActive}
                                                tooltip={item.title}
                                                className="font-medium h-9"
                                            >
                                                <Link href={item.href}>
                                                    <Icon className="size-4 shrink-0" />
                                                    <span>{item.title}</span>
                                                </Link>
                                            </SidebarMenuButton>
                                        </SidebarMenuItem>
                                    );
                                })}
                            </SidebarMenu>
                        </SidebarGroupContent>
                    </SidebarGroup>
                ))}
            </SidebarContent>

            {/* Drag & click Rail */}
            <SidebarRail />
        </Sidebar>
    );
}
