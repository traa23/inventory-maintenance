import React from "react";
import { Link, router, usePage } from "@inertiajs/react";
import { ChevronDown, LogOut, Shield, User } from "lucide-react";
import { NotificationBell } from "./NotificationBell";
import { AnimatedThemeToggler } from "@/components/ui/animated-theme-toggler";
import { Avatar, AvatarFallback } from "@/components/ui/avatar";
import { Button } from "@/components/ui/button";
import { Separator } from "@/components/ui/separator";
import { SidebarTrigger } from "@/components/ui/sidebar";
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu";
import {
    Breadcrumb,
    BreadcrumbItem,
    BreadcrumbLink,
    BreadcrumbList,
    BreadcrumbPage,
    BreadcrumbSeparator,
} from "@/components/ui/breadcrumb";

export function Header({ breadcrumbs = [], autoReload = true }) {
    const { auth = {} } = usePage().props;
    const user = auth.user || {};
    const initials = (user.name || "Admin")
        .split(" ")
        .map((n) => n[0])
        .slice(0, 2)
        .join("")
        .toUpperCase();

    const handleLogout = () => {
        router.post("/logout");
    };

    return (
        <header className="no-print sticky top-0 z-20 flex h-16 shrink-0 items-center justify-between border-b border-border bg-background/95 px-4 backdrop-blur-sm sm:px-6">
            {/* Left: Sidebar Trigger & Breadcrumbs */}
            <div className="flex items-center gap-2 sm:gap-3">
                <SidebarTrigger className="-ml-1" />
                <Separator orientation="vertical" className="mr-2 h-4" />

                <Breadcrumb className="hidden sm:flex">
                    <BreadcrumbList>
                        <BreadcrumbItem>
                            <BreadcrumbLink asChild>
                                <Link href="/admin">Gudang</Link>
                            </BreadcrumbLink>
                        </BreadcrumbItem>
                        {breadcrumbs.map((crumb, idx) => (
                            <React.Fragment key={idx}>
                                <BreadcrumbSeparator />
                                <BreadcrumbItem>
                                    {crumb.href ? (
                                        <BreadcrumbLink asChild>
                                            <Link href={crumb.href}>
                                                {crumb.label}
                                            </Link>
                                        </BreadcrumbLink>
                                    ) : (
                                        <BreadcrumbPage>
                                            {crumb.label}
                                        </BreadcrumbPage>
                                    )}
                                </BreadcrumbItem>
                            </React.Fragment>
                        ))}
                    </BreadcrumbList>
                </Breadcrumb>
            </div>

            {/* Right: Status badge & User Dropdown */}
            <div className="flex items-center gap-1.5 sm:gap-3">
                {autoReload ? (
                    <div
                        className="hidden sm:flex items-center gap-2 rounded-full border border-emerald-500/20 bg-emerald-500/10 px-3 py-1 text-xs text-emerald-600 dark:text-emerald-400"
                        title="Data diperbarui otomatis setiap 30 detik tanpa perlu refresh manual"
                    >
                        <span className="relative flex size-2">
                            <span className="absolute inline-flex h-full w-full animate-ping rounded-full bg-emerald-400 opacity-75"></span>
                            <span className="relative inline-flex size-2 rounded-full bg-emerald-500"></span>
                        </span>
                        <span className="text-[11px] font-medium select-none">
                            Live Sync
                        </span>
                    </div>
                ) : (
                    <div
                        className="hidden sm:flex items-center gap-1.5 rounded-full border border-border bg-muted/40 px-2.5 py-1 text-[11px] text-muted-foreground"
                        title="Auto-sync dijeda sementara selama pengisian formulir"
                    >
                        <span className="size-2 rounded-full bg-amber-500"></span>
                        <span>Mode Input</span>
                    </div>
                )}

                <NotificationBell />
                <AnimatedThemeToggler
                    title="Ganti mode gelap / terang"
                    className="inline-flex size-9 items-center justify-center rounded-lg text-muted-foreground transition-colors hover:bg-muted hover:text-foreground focus-visible:outline-2 focus-visible:outline-ring [&_svg]:size-[18px]"
                />

                <DropdownMenu>
                    <DropdownMenuTrigger asChild>
                        <Button
                            variant="ghost"
                            className="relative flex items-center gap-2.5 h-10 px-2 rounded-lg hover:bg-muted"
                        >
                            <Avatar className="size-8 border border-border">
                                <AvatarFallback className="bg-primary/10 text-primary text-xs font-semibold">
                                    {initials}
                                </AvatarFallback>
                            </Avatar>
                            <div className="hidden text-left sm:block">
                                <p className="text-xs font-semibold leading-tight text-foreground">
                                    {user.name || "Admin Gudang"}
                                </p>
                                <p className="text-[11px] text-muted-foreground capitalize">
                                    {user.role || "Operator"}
                                </p>
                            </div>
                            <ChevronDown className="size-3.5 text-muted-foreground opacity-60" />
                        </Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent
                        className="w-56"
                        align="end"
                        forceMount
                    >
                        <DropdownMenuLabel className="font-normal">
                            <div className="flex flex-col space-y-1">
                                <p className="text-sm font-semibold leading-none text-foreground">
                                    {user.name}
                                </p>
                                <p className="text-xs leading-none text-muted-foreground">
                                    {user.email}
                                </p>
                            </div>
                        </DropdownMenuLabel>
                        <DropdownMenuSeparator />
                        <DropdownMenuItem className="cursor-default">
                            <Shield className="mr-2 size-4 text-muted-foreground" />
                            <span>
                                Role:{" "}
                                <strong className="capitalize">
                                    {user.role || "Admin"}
                                </strong>
                            </span>
                        </DropdownMenuItem>
                        <DropdownMenuItem asChild>
                            <Link href="/admin/profile" className="cursor-pointer w-full flex items-center">
                                <User className="mr-2 size-4 text-muted-foreground" />
                                <span>Profil Saya</span>
                            </Link>
                        </DropdownMenuItem>
                        <DropdownMenuSeparator />
                        <DropdownMenuItem
                            onClick={handleLogout}
                            className="cursor-pointer text-destructive focus:bg-destructive/10 focus:text-destructive"
                        >
                            <LogOut className="mr-2 size-4" />
                            <span>Keluar dari sistem</span>
                        </DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>
            </div>
        </header>
    );
}
