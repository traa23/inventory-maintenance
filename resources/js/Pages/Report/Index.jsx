import React, { useState } from "react";
import { router } from "@inertiajs/react";
import {
    FileSpreadsheet,
    Filter,
} from "lucide-react";
import {
    Button,
    Card,
    CardContent,
    Input,
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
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
import { Status } from "@/components/shared/Status";
import { useCanManageInventory } from "@/hooks/use-can-manage-inventory";
import { fmtDate, fmtNumber, rows } from "@/lib/format";

export default function ReportIndex({
    type = "penukaran",
    startDate = "",
    endDate = "",
    summary = {},
    records = [],
}) {
    const canExport = useCanManageInventory();
    const [selectedType, setSelectedType] = useState(type);
    const [start, setStart] = useState(startDate);
    const [end, setEnd] = useState(endDate);

    const handleFilter = (e) => {
        e.preventDefault();
        router.get(
            "/admin/laporan",
            {
                type: selectedType,
                start_date: start,
                end_date: end,
            },
            { preserveState: true, replace: true }
        );
    };

    const recordList = rows(records);
    const exportUrl = `/admin/laporan/export?type=${selectedType}&start_date=${start}&end_date=${end}`;

    return (
        <Workspace
            title="Rekapitulasi Laporan"
            description="Ekspor dan analisis data operasional inventaris berdasarkan filter rentang tanggal dan kategori."
            breadcrumbs={[{ label: "Ringkasan" }, { label: "Rekap Laporan" }]}
            actions={
                canExport && (
                    <Button asChild variant="outline" size="sm">
                        <a href={exportUrl} download>
                            <FileSpreadsheet className="size-3.5 mr-1.5" />
                            Unduh Rekap Excel (.csv)
                        </a>
                    </Button>
                )
            }
        >
            {/* FILTER PANEL */}
            <Card className="border-border shadow-xs mb-6">
                <CardContent className="p-4">
                    <form onSubmit={handleFilter} className="flex flex-col gap-4 md:flex-row md:items-end">
                        <div className="flex-1">
                            <label className="text-xs font-semibold text-foreground mb-1.5 block">
                                Jenis Laporan
                            </label>
                            <Select value={selectedType} onValueChange={setSelectedType}>
                                <SelectTrigger>
                                    <SelectValue placeholder="Pilih Jenis Laporan" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="penukaran">Transaksi Penukaran Barang</SelectItem>
                                    <SelectItem value="wo">Work Order / Maintenance</SelectItem>
                                    <SelectItem value="opname">Penyesuaian Stok (Opname)</SelectItem>
                                </SelectContent>
                            </Select>
                        </div>

                        <div className="w-full md:w-48">
                            <label className="text-xs font-semibold text-foreground mb-1.5 block">
                                Tanggal Mulai
                            </label>
                            <Input
                                type="date"
                                value={start}
                                onChange={(e) => setStart(e.target.value)}
                                required
                            />
                        </div>

                        <div className="w-full md:w-48">
                            <label className="text-xs font-semibold text-foreground mb-1.5 block">
                                Tanggal Selesai
                            </label>
                            <Input
                                type="date"
                                value={end}
                                onChange={(e) => setEnd(e.target.value)}
                                required
                            />
                        </div>

                        <Button type="submit" size="default" className="gap-1.5">
                            <Filter className="size-4" />
                            Terapkan Filter
                        </Button>
                    </form>
                </CardContent>
            </Card>

            {/* SUMMARY METRICS */}
            <div className="grid grid-cols-2 gap-3 sm:grid-cols-4 mb-6">
                {selectedType === "penukaran" && (
                    <>
                        <Card className="border-border p-4 shadow-xs">
                            <span className="text-xs text-muted-foreground">Total Transaksi</span>
                            <p className="text-2xl font-bold font-mono text-foreground mt-1">
                                {fmtNumber(summary.total_transaksi || 0)}
                            </p>
                        </Card>
                        <Card className="border-border p-4 shadow-xs">
                            <span className="text-xs text-muted-foreground">Total Unit Ditukar</span>
                            <p className="text-2xl font-bold font-mono text-foreground mt-1">
                                {fmtNumber(summary.total_unit || 0)}
                            </p>
                        </Card>
                        <Card className="border-border p-4 shadow-xs">
                            <span className="text-xs text-muted-foreground">Barang Perbaikan (WO)</span>
                            <p className="text-2xl font-bold font-mono text-foreground mt-1">
                                {fmtNumber(summary.total_repair || 0)}
                            </p>
                        </Card>
                        <Card className="border-border p-4 shadow-xs">
                            <span className="text-xs text-muted-foreground">Transaksi Dibatalkan</span>
                            <p className="text-2xl font-bold font-mono text-foreground mt-1">
                                {fmtNumber(summary.total_batal || 0)}
                            </p>
                        </Card>
                    </>
                )}

                {selectedType === "wo" && (
                    <>
                        <Card className="border-border p-4 shadow-xs">
                            <span className="text-xs text-muted-foreground">Total Work Order</span>
                            <p className="text-2xl font-bold font-mono text-foreground mt-1">
                                {fmtNumber(summary.total_wo || 0)}
                            </p>
                        </Card>
                        <Card className="border-border p-4 shadow-xs">
                            <span className="text-xs text-muted-foreground">Dalam Proses (In Progress)</span>
                            <p className="text-2xl font-bold font-mono text-foreground mt-1">
                                {fmtNumber(summary.in_progress || 0)}
                            </p>
                        </Card>
                        <Card className="border-border p-4 shadow-xs">
                            <span className="text-xs text-muted-foreground">Selesai Siap Pakai</span>
                            <p className="text-2xl font-bold font-mono text-foreground mt-1">
                                {fmtNumber(summary.completed || 0)}
                            </p>
                        </Card>
                        <Card className="border-border p-4 shadow-xs">
                            <span className="text-xs text-muted-foreground">Gagal / Scrap</span>
                            <p className="text-2xl font-bold font-mono text-foreground mt-1">
                                {fmtNumber(summary.failed || 0)}
                            </p>
                        </Card>
                        <Card className="border-border p-4 shadow-xs">
                            <span className="text-xs text-muted-foreground">Dibatalkan</span>
                            <p className="text-2xl font-bold font-mono text-foreground mt-1">
                                {fmtNumber(summary.cancelled || 0)}
                            </p>
                        </Card>
                    </>
                )}

                {selectedType === "opname" && (
                    <>
                        <Card className="border-border p-4 shadow-xs">
                            <span className="text-xs text-muted-foreground">Total Penyesuaian</span>
                            <p className="text-2xl font-bold font-mono text-foreground mt-1">
                                {fmtNumber(summary.total_opname || 0)}
                            </p>
                        </Card>
                        <Card className="border-border p-4 shadow-xs">
                            <span className="text-xs text-muted-foreground">Net Selisih Unit</span>
                            <p className="text-2xl font-bold font-mono text-foreground mt-1">
                                {summary.net_selisih > 0 ? `+${summary.net_selisih}` : summary.net_selisih || 0}
                            </p>
                        </Card>
                        <Card className="border-border p-4 shadow-xs">
                            <span className="text-xs text-muted-foreground">Penyesuaian Bertambah</span>
                            <p className="text-2xl font-bold font-mono text-foreground mt-1">
                                {fmtNumber(summary.positif || 0)}
                            </p>
                        </Card>
                        <Card className="border-border p-4 shadow-xs">
                            <span className="text-xs text-muted-foreground">Penyesuaian Berkurang</span>
                            <p className="text-2xl font-bold font-mono text-foreground mt-1">
                                {fmtNumber(summary.negatif || 0)}
                            </p>
                        </Card>
                    </>
                )}
            </div>

            {/* PREVIEW TABLE */}
            <Card className="border-border shadow-xs">
                <div className="flex items-center justify-between p-4 border-b border-border">
                    <div className="text-xs font-semibold text-foreground">
                        Tabel Pratinjau Rekapitulasi Periode ({start} s/d {end})
                    </div>
                    <div className="text-xs text-muted-foreground">
                        Total {records.total ?? recordList.length} baris data
                    </div>
                </div>

                <CardContent className="p-0">
                    <div className="overflow-x-auto">
                        {selectedType === "penukaran" && (
                            <Table>
                                <TableHeader>
                                    <TableRow className="bg-muted/30">
                                        <TableHead className="w-12 text-center">No</TableHead>
                                        <TableHead>Nomor Transaksi</TableHead>
                                        <TableHead>Tanggal</TableHead>
                                        <TableHead>Barang Rusak</TableHead>
                                        <TableHead>Barang Pengganti</TableHead>
                                        <TableHead className="text-center">Jumlah</TableHead>
                                        <TableHead>PIC Lapangan</TableHead>
                                        <TableHead className="text-center">Status</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {recordList.length === 0 ? (
                                        <TableRow>
                                            <TableCell colSpan={8} className="h-40 text-center">
                                                <Empty title="Tidak ada transaksi pada periode ini" />
                                            </TableCell>
                                        </TableRow>
                                    ) : (
                                        recordList.map((r, i) => (
                                            <TableRow key={r.id}>
                                                <TableCell className="text-center font-mono text-xs text-muted-foreground">
                                                    {i + 1}
                                                </TableCell>
                                                <TableCell className="font-mono text-xs font-semibold text-foreground">
                                                    {r.nomor_transaksi}
                                                </TableCell>
                                                <TableCell className="text-xs text-muted-foreground">
                                                    {fmtDate(r.diterima_at)}
                                                </TableCell>
                                                <TableCell className="text-sm">
                                                    {r.master_barang?.nama_barang || r.masterBarang?.nama_barang || "—"}
                                                </TableCell>
                                                <TableCell className="text-sm">
                                                    {r.barang_pengganti?.nama_barang || r.barangPengganti?.nama_barang || "—"}
                                                </TableCell>
                                                <TableCell className="text-center font-mono text-sm font-semibold">
                                                    {r.jumlah}
                                                </TableCell>
                                                <TableCell className="text-xs">
                                                    {r.nama_pekerja_lapangan}
                                                </TableCell>
                                                <TableCell className="text-center text-xs">
                                                    {r.is_reversed ? (
                                                        <span className="text-muted-foreground font-semibold">Dibatalkan</span>
                                                    ) : (
                                                        <span className="text-foreground capitalize">{r.status_awal}</span>
                                                    )}
                                                </TableCell>
                                            </TableRow>
                                        ))
                                    )}
                                </TableBody>
                            </Table>
                        )}

                        {selectedType === "wo" && (
                            <Table>
                                <TableHeader>
                                    <TableRow className="bg-muted/30">
                                        <TableHead className="w-12 text-center">No</TableHead>
                                        <TableHead>Nomor WO</TableHead>
                                        <TableHead>Tanggal Buat</TableHead>
                                        <TableHead>Nama Barang</TableHead>
                                        <TableHead>Teknisi</TableHead>
                                        <TableHead className="text-center">Status</TableHead>
                                        <TableHead>Rincian Perbaikan</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {recordList.length === 0 ? (
                                        <TableRow>
                                            <TableCell colSpan={7} className="h-40 text-center">
                                                <Empty title="Tidak ada Work Order pada periode ini" />
                                            </TableCell>
                                        </TableRow>
                                    ) : (
                                        recordList.map((r, i) => (
                                            <TableRow key={r.id}>
                                                <TableCell className="text-center font-mono text-xs text-muted-foreground">
                                                    {i + 1}
                                                </TableCell>
                                                <TableCell className="font-mono text-xs font-semibold text-foreground">
                                                    {r.nomor_wo}
                                                </TableCell>
                                                <TableCell className="text-xs text-muted-foreground">
                                                    {fmtDate(r.dibuat_at)}
                                                </TableCell>
                                                <TableCell className="text-sm">
                                                    {r.master_barang?.nama_barang || r.masterBarang?.nama_barang || "—"}
                                                </TableCell>
                                                <TableCell className="text-xs">
                                                    {r.nama_teknisi || r.teknisi?.nama || "—"}
                                                </TableCell>
                                                <TableCell className="text-center">
                                                    <Status value={r.status} />
                                                </TableCell>
                                                <TableCell className="text-xs text-muted-foreground max-w-xs truncate">
                                                    {r.rincian_perbaikan || r.detail_kerusakan || "—"}
                                                </TableCell>
                                            </TableRow>
                                        ))
                                    )}
                                </TableBody>
                            </Table>
                        )}

                        {selectedType === "opname" && (
                            <Table>
                                <TableHeader>
                                    <TableRow className="bg-muted/30">
                                        <TableHead className="w-12 text-center">No</TableHead>
                                        <TableHead>Waktu</TableHead>
                                        <TableHead>Nama Barang</TableHead>
                                        <TableHead className="text-right">Sebelum</TableHead>
                                        <TableHead className="text-right">Sesudah</TableHead>
                                        <TableHead className="text-center">Selisih</TableHead>
                                        <TableHead>Petugas</TableHead>
                                        <TableHead>Keterangan</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {recordList.length === 0 ? (
                                        <TableRow>
                                            <TableCell colSpan={8} className="h-40 text-center">
                                                <Empty title="Tidak ada penyesuaian stok pada periode ini" />
                                            </TableCell>
                                        </TableRow>
                                    ) : (
                                        recordList.map((r, i) => (
                                            <TableRow key={r.id}>
                                                <TableCell className="text-center font-mono text-xs text-muted-foreground">
                                                    {i + 1}
                                                </TableCell>
                                                <TableCell className="text-xs text-muted-foreground">
                                                    {fmtDate(r.created_at)}
                                                </TableCell>
                                                <TableCell className="text-sm font-medium">
                                                    {r.barang?.nama_barang || "—"}
                                                </TableCell>
                                                <TableCell className="text-right font-mono text-xs">
                                                    {r.stok_sebelum}
                                                </TableCell>
                                                <TableCell className="text-right font-mono text-xs font-semibold">
                                                    {r.stok_sesudah}
                                                </TableCell>
                                                <TableCell className="text-center font-mono text-xs">
                                                    {r.selisih > 0 ? `+${r.selisih}` : r.selisih}
                                                </TableCell>
                                                <TableCell className="text-xs">
                                                    {r.user?.name || "Sistem"}
                                                </TableCell>
                                                <TableCell className="text-xs text-muted-foreground max-w-xs truncate">
                                                    {r.alasan}
                                                </TableCell>
                                            </TableRow>
                                        ))
                                    )}
                                </TableBody>
                            </Table>
                        )}
                    </div>

                    <div className="p-4 border-t border-border">
                        <Pagination data={records} />
                    </div>
                </CardContent>
            </Card>
        </Workspace>
    );
}
