import React, { useEffect, useState } from "react";
import { Link, router } from "@inertiajs/react";
import { ArrowRight, FileSpreadsheet, Plus, Printer } from "lucide-react";
import {
    AppSelect,
    Button,
    Card,
    CardContent,
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from "@/components/ui";
import { Workspace } from "@/components/layout/Workspace";
import { Empty } from "@/components/shared/Empty";
import { Pagination } from "@/components/shared/Pagination";
import { SearchBox } from "@/components/shared/SearchBox";
import { Status } from "@/components/shared/Status";
import { OverdueBadge, PriorityBadge } from "@/components/wo/WoBadges";
import { useCanManageInventory } from "@/hooks/use-can-manage-inventory";
import { fmtDate, fmtDay, fmtNumber, rows } from "@/lib/format";
import { urls } from "@/lib/urls";

export default function WoIndex({ workOrders = [], filters = {} }) {
    const [search, setSearch] = useState(filters.search || "");
    const [status, setStatus] = useState(filters.status || "all");

    useEffect(() => {
        const timer = setTimeout(() => {
            if (
                search !== (filters.search || "") ||
                status !== (filters.status || "all")
            ) {
                router.get(
                    urls.wo,
                    {
                        ...(search ? { search } : {}),
                        ...(status !== "all" ? { status } : {}),
                    },
                    { preserveState: true, replace: true },
                );
            }
        }, 350);

        return () => clearTimeout(timer);
    }, [search, status, filters.search, filters.status]);

    const records = rows(workOrders);
    const canExport = useCanManageInventory();

    return (
        <Workspace
            title="Work Order (WO)"
            description="Pantau penugasan perbaikan peralatan, progres teknisi, dan dokumentasi serah terima hasil."
            breadcrumbs={[{ label: "Operasional" }, { label: "Work Order" }]}
            actions={
                <div className="flex flex-wrap items-center gap-2">
                    {canExport && (
                        <Button asChild variant="outline" size="sm">
                            <a href={`/admin/wo/export${status !== 'all' ? `?status=${status}` : ''}`} download>
                                <FileSpreadsheet className="size-4 mr-1.5" />
                                Ekspor Excel
                            </a>
                        </Button>
                    )}
                    <Button asChild size="sm">
                        <Link href={`${urls.penukaran}/create`}>
                            <Plus className="size-4 mr-1" />
                            Buat via Penukaran
                        </Link>
                    </Button>
                </div>
            }
        >
            <Card className="border-border shadow-xs">
                {/* Filter Toolbar */}
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between p-4 border-b border-border">
                    <div>
                        <p className="text-sm font-semibold text-foreground">
                            Daftar Pekerjaan Maintenance
                        </p>
                        <p className="text-xs text-muted-foreground">
                            {fmtNumber(workOrders?.total ?? records.length)}{" "}
                            work order tercatat
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2 sm:w-auto">
                        <div className="w-full sm:w-44">
                            <AppSelect
                                value={status}
                                onValueChange={setStatus}
                                options={[
                                    { value: "all", label: "Semua Status" },
                                    { value: "overdue", label: "Terlambat" },
                                    { value: "open", label: "Terbuka" },
                                    {
                                        value: "in_progress",
                                        label: "Dalam Proses",
                                    },
                                    { value: "completed", label: "Selesai" },
                                    { value: "failed", label: "Gagal / Scrap" },
                                    { value: "cancelled", label: "Dibatalkan" },
                                ]}
                            />
                        </div>
                        <SearchBox
                            value={search}
                            onChange={setSearch}
                            placeholder="Nomor WO, barang, teknisi, tanggal..."
                        />
                    </div>
                </div>

                {/* Table Content */}
                <CardContent className="p-0">
                    {records.length ? (
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Nomor WO / Waktu</TableHead>
                                    <TableHead>Barang</TableHead>
                                    <TableHead>
                                        Teknisi Penanggung Jawab
                                    </TableHead>
                                    <TableHead>Prioritas / Target</TableHead>
                                    <TableHead>Status Pengerjaan</TableHead>
                                    <TableHead className="text-right">
                                        Dokumen & Aksi
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {records.map((item) => (
                                    <TableRow key={item.id}>
                                        <TableCell>
                                            <Link
                                                className="whitespace-nowrap font-medium text-foreground hover:underline"
                                                href={`${urls.wo}/${item.id}`}
                                            >
                                                {item.nomor_wo || `#${item.id}`}
                                            </Link>
                                            <p className="text-xs text-muted-foreground">
                                                {fmtDate(
                                                    item.dibuat_at ||
                                                        item.created_at,
                                                )}
                                            </p>
                                        </TableCell>
                                        <TableCell>
                                            <p className="font-medium text-foreground">
                                                {item.barang?.nama ||
                                                    item.barang?.nama_barang ||
                                                    "—"}
                                            </p>
                                            {item.barang?.kode && (
                                                <p className="text-xs text-muted-foreground font-mono">
                                                    {item.barang.kode}
                                                </p>
                                            )}
                                        </TableCell>
                                        <TableCell>
                                            {item.teknisi?.nama ||
                                                item.nama_teknisi ||
                                                "—"}
                                        </TableCell>
                                        <TableCell>
                                            <PriorityBadge value={item.prioritas} />
                                            {item.target_selesai_at && (
                                                <p className="mt-1 whitespace-nowrap text-xs text-muted-foreground">
                                                    {fmtDay(item.target_selesai_at)}
                                                </p>
                                            )}
                                        </TableCell>
                                        <TableCell>
                                            <div className="flex flex-wrap gap-1.5">
                                                <Status value={item.status} />
                                                <OverdueBadge wo={item} />
                                            </div>
                                        </TableCell>
                                        <TableCell className="text-right">
                                            <div className="flex justify-end gap-1.5">
                                                <Button
                                                    asChild
                                                    variant="outline"
                                                    size="sm"
                                                >
                                                    <a
                                                        href={`${urls.wo}/${item.id}/print`}
                                                        target="_blank"
                                                        rel="noreferrer"
                                                        title="Cetak Formulir WO"
                                                    >
                                                        <Printer className="size-3.5 mr-1" />
                                                        WO
                                                    </a>
                                                </Button>
                                                <Button
                                                    asChild
                                                    variant="ghost"
                                                    size="sm"
                                                >
                                                    <Link
                                                        href={`${urls.wo}/${item.id}`}
                                                    >
                                                        Detail{" "}
                                                        <ArrowRight className="size-3.5 ml-1" />
                                                    </Link>
                                                </Button>
                                            </div>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    ) : (
                        <Empty
                            label={
                                search || status !== "all"
                                    ? "Tidak ada work order yang cocok dengan filter aktif."
                                    : "Belum ada antrean pekerjaan perbaikan."
                            }
                        />
                    )}
                </CardContent>

                <Pagination data={workOrders} />
            </Card>
        </Workspace>
    );
}
