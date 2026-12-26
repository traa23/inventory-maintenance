import React from "react";
import { Link } from "@inertiajs/react";
import {
    ArrowRight,
    Boxes,
    ClipboardCheck,
    PackageCheck,
    Plus,
    TriangleAlert,
    Wrench,
} from "lucide-react";
import {
    Badge,
    Button,
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from "@/components/ui";
import { Workspace } from "@/components/layout/Workspace";
import { Empty } from "@/components/shared/Empty";
import { Status } from "@/components/shared/Status";
import { OverdueBadge } from "@/components/wo/WoBadges";
import { fmtDate, fmtNumber, rows } from "@/lib/format";
import { urls } from "@/lib/urls";

export default function Dashboard({
    stats = {},
    recentTransactions = [],
    recentWorkOrders = [],
    alerts = [],
}) {
    const tiles = [
        {
            label: "Stok Siap Pakai",
            value: stats.ready ?? stats.stok_ready,
            icon: PackageCheck,
            subtitle: "Tersedia untuk penukaran",
        },
        {
            label: "Dalam Perbaikan",
            value: stats.repair ?? stats.stok_repair,
            icon: Wrench,
            subtitle: "Barang di maintenance",
        },
        {
            label: "Barang Scrap",
            value: stats.scrap ?? stats.stok_scrap,
            icon: Boxes,
            subtitle: "Tidak layak digunakan",
        },
        {
            label: "WO Perlu Tindak Lanjut",
            value: stats.wo_open ?? stats.open_wo,
            icon: ClipboardCheck,
            subtitle: "Terbuka / dalam proses",
        },
    ];

    return (
        <Workspace
            title="Dashboard Operasional"
            description="Pantau pergerakan inventaris, status pekerjaan maintenance, dan aktivitas gudang."
            breadcrumbs={[{ label: "Ringkasan" }, { label: "Dashboard" }]}
            actions={
                <Button asChild size="sm">
                    <Link href={urls.penukaran + "/create"}>
                        <Plus className="size-4" />
                        Catat Penukaran
                    </Link>
                </Button>
            }
        >
            {/* Top Stat Cards */}
            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                {tiles.map(({ label, value, icon: Icon, subtitle }) => (
                    <Card key={label} className="border-border shadow-xs">
                        <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                            <CardTitle className="text-sm font-medium text-muted-foreground">
                                {label}
                            </CardTitle>
                            <Icon className="size-4 text-muted-foreground" />
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold tracking-tight text-foreground">
                                {fmtNumber(value)}
                            </div>
                            <p className="text-xs text-muted-foreground mt-1">
                                {subtitle}
                            </p>
                        </CardContent>
                    </Card>
                ))}
            </div>

            {/* Middle Grid */}
            <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
                {/* Penukaran Terkini (2 cols) */}
                <Card className="lg:col-span-2 border-border shadow-xs">
                    <CardHeader className="flex flex-row items-center justify-between pb-4">
                        <div>
                            <CardTitle className="text-base font-semibold">
                                Penukaran Terkini
                            </CardTitle>
                            <CardDescription>
                                Transaksi serah terima fisik barang dari
                                lapangan
                            </CardDescription>
                        </div>
                        <Button asChild variant="ghost" size="sm">
                            <Link
                                href={urls.penukaran}
                                className="text-xs font-medium"
                            >
                                Lihat semua{" "}
                                <ArrowRight className="ml-1 size-3.5" />
                            </Link>
                        </Button>
                    </CardHeader>
                    <CardContent className="p-0">
                        {rows(recentTransactions).length ? (
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Nomor Transaksi</TableHead>
                                        <TableHead>Barang Rusak</TableHead>
                                        <TableHead>PIC Lapangan</TableHead>
                                        <TableHead>Status Awal</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {rows(recentTransactions).map((item) => (
                                        <TableRow key={item.id}>
                                            <TableCell>
                                                <Link
                                                    className="font-medium text-foreground hover:underline"
                                                    href={`${urls.penukaran}/${item.id}`}
                                                >
                                                    {item.nomor_transaksi ||
                                                        `#${item.id}`}
                                                </Link>
                                                <p className="text-xs text-muted-foreground">
                                                    {fmtDate(item.created_at)}
                                                </p>
                                            </TableCell>
                                            <TableCell>
                                                {item.barang?.nama ||
                                                    item.barang_rusak?.nama ||
                                                    "—"}
                                            </TableCell>
                                            <TableCell>
                                                {item.pic?.nama || "—"}
                                            </TableCell>
                                            <TableCell>
                                                <Status
                                                    value={
                                                        item.status_awal ||
                                                        item.status
                                                    }
                                                />
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        ) : (
                            <Empty label="Belum ada transaksi penukaran terbaru." />
                        )}
                    </CardContent>
                </Card>

                {/* Right Side Column: WO Summary & Alerts */}
                <div className="space-y-6">
                    <Card className="border-border shadow-xs">
                        <CardHeader className="pb-3">
                            <CardTitle className="text-base font-semibold">
                                Ringkasan Work Order
                            </CardTitle>
                            <CardDescription>
                                Status progres pekerjaan maintenance
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <div className="grid grid-cols-2 gap-2.5">
                                {[
                                    ["Terbuka", stats.wo_open_count, "info"],
                                    [
                                        "Dalam Proses",
                                        stats.wo_in_progress,
                                        "warning",
                                    ],
                                    ["Selesai", stats.wo_completed, "success"],
                                    ["Gagal", stats.wo_failed, "destructive"],
                                    ["Dibatalkan", stats.wo_cancelled, "outline"],
                                    ["Terlambat", stats.wo_overdue, "destructive", `${urls.wo}?status=overdue`],
                                ].map(([label, value, variant, href]) => {
                                    const Tile = href ? Link : "div";

                                    return (
                                        <Tile
                                            key={label}
                                            {...(href ? { href, title: "Lihat WO yang terlambat" } : {})}
                                            className={`rounded-lg border border-border bg-muted/30 p-3 space-y-1 ${href ? "transition-colors hover:bg-muted" : ""}`}
                                        >
                                            <Badge
                                                variant={variant}
                                                className="text-[10px] px-1.5 py-0"
                                            >
                                                {label}
                                            </Badge>
                                            <p className="text-lg font-bold text-foreground">
                                                {fmtNumber(value)}
                                            </p>
                                        </Tile>
                                    );
                                })}
                            </div>
                            <Button
                                asChild
                                variant="outline"
                                size="sm"
                                className="w-full"
                            >
                                <Link href={urls.wo}>
                                    Buka Daftar Work Order{" "}
                                    <ArrowRight className="ml-1 size-3.5" />
                                </Link>
                            </Button>
                        </CardContent>
                    </Card>

                    <Card className="border-border shadow-xs">
                        <CardHeader className="pb-3 flex flex-row items-center justify-between">
                            <div>
                                <CardTitle className="text-base font-semibold flex items-center gap-2">
                                    <TriangleAlert className="size-4 text-amber-500 shrink-0" />
                                    Peringatan Stok Kritis
                                </CardTitle>
                                <CardDescription>
                                    Barang di bawah / mendekati batas minimum
                                </CardDescription>
                            </div>
                            {rows(alerts).length > 0 && (
                                <Badge className="bg-amber-500/10 text-amber-700 dark:text-amber-300 border-amber-500/30">
                                    {rows(alerts).length} Barang
                                </Badge>
                            )}
                        </CardHeader>
                        <CardContent>
                            {rows(alerts).length ? (
                                <div className="space-y-2.5 max-h-[320px] overflow-y-auto pr-1">
                                    {rows(alerts).map((item) => (
                                        <div
                                            key={item.id}
                                            className="flex items-start justify-between rounded-lg border border-amber-500/20 bg-amber-500/5 p-2.5 text-xs hover:bg-amber-500/10 transition-colors"
                                        >
                                            <div className="space-y-0.5">
                                                <div className="flex items-center gap-1.5">
                                                    <span className="font-mono font-bold text-foreground">
                                                        {item.kode_barang}
                                                    </span>
                                                    <span className="text-muted-foreground">·</span>
                                                    <span className="font-medium text-foreground">
                                                        {item.nama_barang}
                                                    </span>
                                                </div>
                                                <p className="text-[11px] text-muted-foreground">
                                                    Lokasi: {item.lokasi_rak || "Gudang Utama"} · Batas Min: {item.min_stok} {item.satuan}
                                                </p>
                                            </div>
                                            <div className="text-right">
                                                <Badge
                                                    variant={item.stok_ready === 0 ? "destructive" : "warning"}
                                                    className="font-bold text-[10px]"
                                                >
                                                    Sisa: {item.stok_ready} {item.satuan}
                                                </Badge>
                                            </div>
                                        </div>
                                    ))}
                                    <Button asChild variant="outline" size="xs" className="w-full mt-2">
                                        <Link href="/admin/barang">Lihat Semua di Master Barang</Link>
                                    </Button>
                                </div>
                            ) : (
                                <p className="flex items-center gap-2 text-xs text-muted-foreground py-2">
                                    <PackageCheck className="size-4 text-emerald-500 shrink-0" /> Seluruh stok barang saat ini berada di atas batas minimum aman.
                                </p>
                            )}
                        </CardContent>
                    </Card>
                </div>
            </div>

            {/* Bottom Work Order Table */}
            {rows(recentWorkOrders).length > 0 && (
                <Card className="border-border shadow-xs">
                    <CardHeader className="flex flex-row items-center justify-between pb-4">
                        <div>
                            <CardTitle className="text-base font-semibold">
                                Work Order Terbaru
                            </CardTitle>
                            <CardDescription>
                                Pekerjaan aktif yang ditugaskan ke teknisi
                                maintenance
                            </CardDescription>
                        </div>
                        <Button asChild variant="ghost" size="sm">
                            <Link
                                href={urls.wo}
                                className="text-xs font-medium"
                            >
                                Lihat semua{" "}
                                <ArrowRight className="ml-1 size-3.5" />
                            </Link>
                        </Button>
                    </CardHeader>
                    <CardContent className="p-0">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Nomor WO</TableHead>
                                    <TableHead>Barang</TableHead>
                                    <TableHead>Teknisi</TableHead>
                                    <TableHead>Status</TableHead>
                                    <TableHead>Dibuat</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {rows(recentWorkOrders).map((wo) => (
                                    <TableRow key={wo.id}>
                                        <TableCell>
                                            <Link
                                                href={`${urls.wo}/${wo.id}`}
                                                className="font-medium text-foreground hover:underline"
                                            >
                                                {wo.nomor_wo || `#${wo.id}`}
                                            </Link>
                                        </TableCell>
                                        <TableCell>
                                            {wo.barang?.nama || "—"}
                                        </TableCell>
                                        <TableCell>
                                            {wo.teknisi?.nama || wo.nama_teknisi || "—"}
                                        </TableCell>
                                        <TableCell>
                                            <div className="flex flex-wrap gap-1.5">
                                                <Status value={wo.status} />
                                                <OverdueBadge wo={wo} />
                                            </div>
                                        </TableCell>
                                        <TableCell className="text-muted-foreground text-xs">
                                            {fmtDate(wo.created_at)}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </CardContent>
                </Card>
            )}
        </Workspace>
    );
}
