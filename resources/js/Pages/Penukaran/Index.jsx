import React from "react";
import { Link } from "@inertiajs/react";
import { ArrowRight, FileSpreadsheet, Plus, Printer } from "lucide-react";
import {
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
import { DateRangeFilter } from "@/components/shared/DateRangeFilter";
import { Empty } from "@/components/shared/Empty";
import { Pagination } from "@/components/shared/Pagination";
import { SearchBox } from "@/components/shared/SearchBox";
import { Status } from "@/components/shared/Status";
import { useCanManageInventory } from "@/hooks/use-can-manage-inventory";
import { useListFilters, withFilters } from "@/hooks/use-list-filters";
import { fmtDate, fmtNumber, rows } from "@/lib/format";
import { urls } from "@/lib/urls";

export default function PenukaranIndex({
    penukaran = [],
    filters = {},
    canManage = true,
}) {
    const [filter, setFilter] = useListFilters(urls.penukaran, {
        search: filters.search || "",
        start_date: filters.start_date || "",
        end_date: filters.end_date || "",
    });

    const records = rows(penukaran);
    const canExport = useCanManageInventory();

    return (
        <Workspace
            title="Penukaran Barang"
            description="Pencatatan serah terima barang rusak dari lapangan dan barang pengganti siap pakai."
            breadcrumbs={[
                { label: "Operasional" },
                { label: "Penukaran Barang" },
            ]}
            actions={
                <div className="flex flex-wrap items-center gap-2">
                    {canExport && (
                        <Button asChild variant="outline" size="sm">
                            <a href={withFilters("/admin/penukaran/export", filter)} download>
                                <FileSpreadsheet className="size-4 mr-1.5" />
                                Ekspor Excel
                            </a>
                        </Button>
                    )}
                    {canManage && (
                        <Button asChild size="sm">
                            <Link href={`${urls.penukaran}/create`}>
                                <Plus className="size-4 mr-1" />
                                Catat Penukaran
                            </Link>
                        </Button>
                    )}
                </div>
            }
        >
            <Card className="border-border shadow-xs">
                <div className="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between p-4 border-b border-border">
                    <div>
                        <p className="text-sm font-semibold text-foreground">
                            Riwayat Transaksi Penukaran
                        </p>
                        <p className="text-xs text-muted-foreground">
                            {fmtNumber(penukaran?.total ?? records.length)}{" "}
                            transaksi tercatat
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <DateRangeFilter
                            start={filter.start_date}
                            end={filter.end_date}
                            onChange={setFilter}
                        />
                        <SearchBox
                            value={filter.search}
                            onChange={(search) => setFilter({ search })}
                            placeholder="Cari nomor transaksi, PIC, barang..."
                        />
                    </div>
                </div>

                <CardContent className="p-0">
                    {records.length ? (
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Nomor Transaksi</TableHead>
                                    <TableHead>PIC Lapangan</TableHead>
                                    <TableHead>Barang Rusak Diterima</TableHead>
                                    <TableHead>
                                        Barang Pengganti Keluar
                                    </TableHead>
                                    <TableHead>Status Awal</TableHead>
                                    <TableHead className="text-right">
                                        Dokumen
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {records.map((item) => (
                                    <TableRow key={item.id}>
                                        <TableCell>
                                            <Link
                                                className="whitespace-nowrap font-medium text-foreground hover:underline"
                                                href={`${urls.penukaran}/${item.id}`}
                                            >
                                                {item.nomor_transaksi ||
                                                    `#${item.id}`}
                                            </Link>
                                            {item.is_reversed && (
                                                <div className="mt-0.5">
                                                    <span className="inline-block px-1.5 py-0.2 rounded text-[10px] font-bold bg-rose-500/10 text-rose-600 dark:text-rose-400 border border-rose-500/20">
                                                        DIBATALKAN
                                                    </span>
                                                </div>
                                            )}
                                            <p className="text-xs text-muted-foreground">
                                                {fmtDate(item.diterima_at || item.created_at)}
                                            </p>
                                        </TableCell>
                                        <TableCell>
                                            <p className="font-medium text-foreground">
                                                {item.pic?.nama ||
                                                    item.nama_pekerja_lapangan ||
                                                    "—"}
                                            </p>
                                            {item.pic?.departemen && (
                                                <p className="text-xs text-muted-foreground">
                                                    {item.pic.departemen}
                                                </p>
                                            )}
                                        </TableCell>
                                        <TableCell>
                                            {item.barang?.nama ||
                                                item.barang_rusak?.nama ||
                                                "—"}
                                        </TableCell>
                                        <TableCell>
                                            {item.barang_pengganti?.nama ||
                                                item.barangPengganti
                                                    ?.nama_barang ||
                                                "—"}
                                        </TableCell>
                                        <TableCell>
                                            <Status
                                                value={
                                                    item.status_awal ||
                                                    item.status
                                                }
                                            />
                                        </TableCell>
                                        <TableCell className="text-right">
                                            <div className="flex justify-end gap-1.5">
                                                <Button
                                                    asChild
                                                    variant="outline"
                                                    size="sm"
                                                >
                                                    <a
                                                        href={`${urls.penukaran}/${item.id}/print`}
                                                        target="_blank"
                                                        rel="noreferrer"
                                                        title="Cetak Berita Acara Serah Terima (PDF)"
                                                    >
                                                        <Printer className="size-3.5 mr-1" />
                                                        PDF
                                                    </a>
                                                </Button>
                                                <Button
                                                    asChild
                                                    variant="ghost"
                                                    size="sm"
                                                >
                                                    <Link
                                                        href={`${urls.penukaran}/${item.id}`}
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
                                Object.values(filter).some(Boolean)
                                    ? "Tidak ada transaksi yang cocok dengan pencarian atau tanggal ini."
                                    : "Belum ada transaksi penukaran barang. Klik tombol catat untuk memulai."
                            }
                        />
                    )}
                </CardContent>

                <Pagination data={penukaran} />
            </Card>
        </Workspace>
    );
}
