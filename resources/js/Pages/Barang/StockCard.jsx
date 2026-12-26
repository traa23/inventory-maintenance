import React from "react";
import { Link } from "@inertiajs/react";
import { ArrowLeft, FileSpreadsheet } from "lucide-react";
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
import { useCanManageInventory } from "@/hooks/use-can-manage-inventory";
import { useListFilters, withFilters } from "@/hooks/use-list-filters";
import { fmtDate, fmtNumber, rows } from "@/lib/format";
import { urls } from "@/lib/urls";

export default function StockCard({ barang, summary, movements, filters = {} }) {
    const url = `${urls.barang}/${barang.id}/kartu-stok`;
    const canExport = useCanManageInventory();
    const [filter, setFilter] = useListFilters(url, {
        start_date: filters.start_date || "",
        end_date: filters.end_date || "",
    });
    const records = rows(movements);
    const tiles = [
        ["Stok Awal", summary.awal, filter.start_date ? "Sebelum periode ini" : "Sebelum ada catatan"],
        ["Masuk", summary.masuk, "Menambah stok ready"],
        ["Keluar", summary.keluar, "Mengurangi stok ready"],
        ["Stok Akhir", summary.akhir, filter.end_date ? "Pada akhir periode" : "Stok ready sekarang"],
    ];

    return (
        <Workspace
            title="Kartu Stok"
            description={[
                barang.kode_barang,
                barang.nama_barang,
                barang.part_number && `PN: ${barang.part_number}`,
                barang.lokasi_rak && `Rak: ${barang.lokasi_rak}`,
            ].filter(Boolean).join(" · ")}
            breadcrumbs={[
                { label: "Master Barang", href: urls.barang },
                { label: barang.kode_barang },
            ]}
            actions={
                <>
                    <Button asChild variant="outline" size="sm">
                        <Link href={urls.barang}>
                            <ArrowLeft className="size-4" />
                            Kembali
                        </Link>
                    </Button>
                    {canExport && (
                        <Button asChild variant="outline" size="sm">
                            <a href={withFilters(`${url}/export`, filter)} download>
                                <FileSpreadsheet className="size-4" />
                                Ekspor Excel
                            </a>
                        </Button>
                    )}
                </>
            }
        >
            <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                {tiles.map(([label, value, hint]) => (
                    <Card key={label} className="border-border p-4 shadow-xs">
                        <p className="text-xs text-muted-foreground">{label}</p>
                        <p className="mt-1 text-2xl font-bold text-foreground">
                            {fmtNumber(value)}{" "}
                            <span className="text-xs font-normal text-muted-foreground">{barang.satuan}</span>
                        </p>
                        <p className="mt-1 text-xs text-muted-foreground">{hint}</p>
                    </Card>
                ))}
            </div>

            <Card className="border-border shadow-xs">
                <div className="flex flex-col gap-3 border-b border-border p-4 lg:flex-row lg:items-center lg:justify-between">
                    <div>
                        <p className="text-sm font-semibold text-foreground">Riwayat Keluar Masuk</p>
                        <p className="text-xs text-muted-foreground">
                            {fmtNumber(movements.total)} pergerakan stok ready, terbaru di atas
                        </p>
                    </div>
                    <DateRangeFilter start={filter.start_date} end={filter.end_date} onChange={setFilter} />
                </div>

                <CardContent className="p-0">
                    {records.length ? (
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Waktu</TableHead>
                                    <TableHead>Sumber</TableHead>
                                    <TableHead className="text-right">Masuk</TableHead>
                                    <TableHead className="text-right">Keluar</TableHead>
                                    <TableHead className="text-right">Sisa</TableHead>
                                    <TableHead>Keterangan</TableHead>
                                    <TableHead>Petugas</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {records.map((item) => (
                                    <TableRow key={item.id}>
                                        <TableCell className="whitespace-nowrap text-xs text-muted-foreground">
                                            {fmtDate(item.waktu)}
                                        </TableCell>
                                        <TableCell>
                                            <p className="whitespace-nowrap font-medium text-foreground">{item.jenis}</p>
                                            {item.nomor && (
                                                <Link href={item.url} className="whitespace-nowrap text-xs text-muted-foreground hover:underline">
                                                    {item.nomor}
                                                </Link>
                                            )}
                                        </TableCell>
                                        <TableCell className="text-right font-medium text-emerald-700 dark:text-emerald-400">
                                            {item.perubahan > 0 ? `+${fmtNumber(item.perubahan)}` : ""}
                                        </TableCell>
                                        <TableCell className="text-right font-medium text-red-700 dark:text-red-400">
                                            {item.perubahan < 0 ? fmtNumber(item.perubahan) : ""}
                                        </TableCell>
                                        <TableCell className="text-right font-semibold text-foreground">
                                            {fmtNumber(item.sisa)}
                                        </TableCell>
                                        <TableCell className="wrap-anywhere min-w-40 max-w-xs text-xs text-muted-foreground">
                                            {item.keterangan || "—"}
                                        </TableCell>
                                        <TableCell className="text-xs text-foreground">
                                            {item.petugas || "Sistem"}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    ) : (
                        <Empty
                            label={
                                filter.start_date || filter.end_date
                                    ? "Tidak ada pergerakan stok pada tanggal ini."
                                    : "Stok barang ini belum pernah berubah sejak didaftarkan."
                            }
                        />
                    )}
                </CardContent>

                <Pagination data={movements} />
            </Card>
        </Workspace>
    );
}
