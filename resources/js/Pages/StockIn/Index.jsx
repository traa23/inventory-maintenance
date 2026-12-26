import React, { useState } from "react";
import { Link, useForm } from "@inertiajs/react";
import { FileSpreadsheet, Plus } from "lucide-react";
import {
    Badge,
    Button,
    Card,
    CardContent,
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    Field,
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
    Textarea,
} from "@/components/ui";
import { Workspace } from "@/components/layout/Workspace";
import { DateRangeFilter } from "@/components/shared/DateRangeFilter";
import { Empty } from "@/components/shared/Empty";
import { Pagination } from "@/components/shared/Pagination";
import { SearchBox } from "@/components/shared/SearchBox";
import { useCanManageInventory } from "@/hooks/use-can-manage-inventory";
import { useListFilters, withFilters } from "@/hooks/use-list-filters";
import { fmtDay, fmtNumber, rows } from "@/lib/format";
import { urls } from "@/lib/urls";

export default function StockInIndex({ stockIns, filters = {} }) {
    const canManage = useCanManageInventory();
    const [cancelling, setCancelling] = useState(null);
    const [filter, setFilter] = useListFilters(urls.stockIn, {
        search: filters.search || "",
        start_date: filters.start_date || "",
        end_date: filters.end_date || "",
    });
    const records = rows(stockIns);

    return (
        <Workspace
            title="Barang Masuk"
            description="Catatan barang yang datang dari pembelian atau kiriman. Stok ready bertambah otomatis."
            breadcrumbs={[{ label: "Operasional" }, { label: "Barang Masuk" }]}
            autoReload={!cancelling}
            actions={
                canManage && (
                    <>
                        <Button asChild variant="outline" size="sm">
                            <a href={withFilters(`${urls.stockIn}/export`, filter)} download>
                                <FileSpreadsheet className="size-4" />
                                Ekspor Excel
                            </a>
                        </Button>
                        <Button asChild size="sm">
                            <Link href={`${urls.stockIn}/create`}>
                                <Plus className="size-4" />
                                Catat Barang Masuk
                            </Link>
                        </Button>
                    </>
                )
            }
        >
            <Card className="border-border shadow-xs">
                <div className="flex flex-col gap-3 border-b border-border p-4 lg:flex-row lg:items-center lg:justify-between">
                    <div>
                        <p className="text-sm font-semibold text-foreground">Riwayat Barang Masuk</p>
                        <p className="text-xs text-muted-foreground">
                            {fmtNumber(stockIns.total)} baris barang tercatat
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <DateRangeFilter start={filter.start_date} end={filter.end_date} onChange={setFilter} />
                        <SearchBox
                            value={filter.search}
                            onChange={(search) => setFilter({ search })}
                            placeholder="Cari nomor, barang, pemasok..."
                        />
                    </div>
                </div>

                <CardContent className="p-0">
                    {records.length ? (
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Nomor / Tanggal</TableHead>
                                    <TableHead>Barang</TableHead>
                                    <TableHead className="text-right">Jumlah</TableHead>
                                    <TableHead>Pemasok / Dokumen</TableHead>
                                    <TableHead>Keterangan</TableHead>
                                    <TableHead>Petugas</TableHead>
                                    {canManage && <TableHead className="text-right">Aksi</TableHead>}
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {records.map((item) => (
                                    <TableRow key={item.id}>
                                        <TableCell className="whitespace-nowrap">
                                            <p className="font-medium text-foreground">{item.nomor_masuk}</p>
                                            <p className="text-xs text-muted-foreground">{fmtDay(item.tanggal_masuk)}</p>
                                        </TableCell>
                                        <TableCell className="min-w-44">
                                            <Link
                                                href={`${urls.barang}/${item.barang.id}/kartu-stok`}
                                                className="font-medium text-foreground hover:underline"
                                            >
                                                {item.barang.nama_barang}
                                            </Link>
                                            <p className="text-xs text-muted-foreground">{item.barang.kode_barang}</p>
                                        </TableCell>
                                        <TableCell className="whitespace-nowrap text-right font-semibold text-foreground">
                                            {fmtNumber(item.jumlah)} {item.barang.satuan}
                                        </TableCell>
                                        <TableCell>
                                            <p className="text-foreground">{item.pemasok || "—"}</p>
                                            {item.nomor_dokumen && (
                                                <p className="text-xs text-muted-foreground">{item.nomor_dokumen}</p>
                                            )}
                                        </TableCell>
                                        <TableCell className="wrap-anywhere min-w-40 max-w-xs text-xs text-muted-foreground">
                                            {item.dibatalkan_at ? (
                                                <>
                                                    <Badge variant="destructive">Dibatalkan</Badge>
                                                    <p className="mt-1">{item.alasan_batal}</p>
                                                </>
                                            ) : (
                                                item.keterangan || "—"
                                            )}
                                        </TableCell>
                                        <TableCell className="text-xs text-foreground">{item.user?.name}</TableCell>
                                        {canManage && (
                                            <TableCell className="text-right">
                                                {!item.dibatalkan_at && (
                                                    <Button variant="ghost" size="sm" onClick={() => setCancelling(item)}>
                                                        Batalkan
                                                    </Button>
                                                )}
                                            </TableCell>
                                        )}
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    ) : (
                        <Empty
                            label={
                                Object.values(filter).some(Boolean)
                                    ? "Tidak ada barang masuk yang cocok dengan pencarian atau tanggal ini."
                                    : "Belum ada barang masuk yang dicatat."
                            }
                        />
                    )}
                </CardContent>

                <Pagination data={stockIns} />
            </Card>

            {cancelling && <CancelDialog item={cancelling} onClose={() => setCancelling(null)} />}
        </Workspace>
    );
}

function CancelDialog({ item, onClose }) {
    const { data, setData, post, processing, errors } = useForm({ alasan: "" });

    const submit = (e) => {
        e.preventDefault();
        post(`${urls.stockIn}/${item.id}/cancel`, { preserveScroll: true, onSuccess: onClose });
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="w-[calc(100%-2rem)] rounded-lg sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Batalkan barang masuk?</DialogTitle>
                    <DialogDescription className="leading-relaxed">
                        Stok ready <strong>{item.barang.nama_barang}</strong> akan dikurangi{" "}
                        {fmtNumber(item.jumlah)} {item.barang.satuan}. Catatannya tetap tersimpan dengan tanda
                        dibatalkan.
                    </DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="space-y-4">
                    <Field label="Alasan pembatalan" error={errors.alasan} required>
                        <Textarea
                            value={data.alasan}
                            onChange={(e) => setData("alasan", e.target.value)}
                            placeholder="Misal: salah pilih barang"
                            minLength={5}
                            maxLength={1000}
                            required
                        />
                    </Field>
                    <DialogFooter className="gap-2 sm:space-x-0">
                        <Button type="button" variant="outline" onClick={onClose}>
                            Kembali
                        </Button>
                        <Button type="submit" variant="destructive" disabled={processing}>
                            {processing ? "Membatalkan..." : "Ya, Batalkan"}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
