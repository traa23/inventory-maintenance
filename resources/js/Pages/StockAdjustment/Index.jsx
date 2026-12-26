import React, { useEffect, useState } from "react";
import { router, useForm } from "@inertiajs/react";
import { FileSpreadsheet, Plus } from "lucide-react";
import {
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
    Textarea,
} from "@/components/ui";
import { Workspace } from "@/components/layout/Workspace";
import { Empty } from "@/components/shared/Empty";
import { Pagination } from "@/components/shared/Pagination";
import { SearchBox } from "@/components/shared/SearchBox";
import { fmtDate, fmtNumber, rows } from "@/lib/format";

export default function StockAdjustmentIndex({
    adjustments = [],
    barangs = [],
    filters = {},
    canManage = true,
}) {
    const [search, setSearch] = useState(filters.search || "");
    const [createOpen, setCreateOpen] = useState(false);
    const [selectedBarang, setSelectedBarang] = useState(null);

    const form = useForm({
        master_barang_id: "",
        stok_sebelum: "",
        stok_sesudah: "",
        jenis_penyesuaian: "opname",
        alasan: "",
    });

    useEffect(() => {
        const timer = setTimeout(() => {
            if (search !== (filters.search || "")) {
                router.get("/admin/penyesuaian-stok", search ? { search } : {}, {
                    preserveState: true,
                    replace: true,
                });
            }
        }, 350);

        return () => clearTimeout(timer);
    }, [search, filters.search]);

    const handleBarangChange = (barangId) => {
        form.setData("master_barang_id", barangId);
        const b = barangs.find((item) => String(item.id) === String(barangId));
        setSelectedBarang(b || null);
        if (b) {
            form.setData((prev) => ({
                ...prev,
                master_barang_id: barangId,
                stok_sebelum: b.stok_ready,
                stok_sesudah: b.stok_ready,
            }));
        }
    };

    const handleSubmit = (e) => {
        e.preventDefault();
        form.post("/admin/penyesuaian-stok", {
            onSuccess: () => {
                setCreateOpen(false);
                form.reset();
                setSelectedBarang(null);
            },
        });
    };

    const adjustmentList = rows(adjustments);
    const currentStock = selectedBarang ? Number(selectedBarang.stok_ready || 0) : 0;
    const newStock = form.data.stok_sesudah !== "" ? Number(form.data.stok_sesudah) : currentStock;
    const selisih = newStock - currentStock;

    return (
        <Workspace
            title="Penyesuaian Stok (Stock Opname)"
            description="Pencatatan koreksi fisik stok gudang, selisih opname berkala, dan penyesuaian inventaris resmi."
            breadcrumbs={[{ label: "Operasional" }, { label: "Penyesuaian Stok" }]}
            actions={
                <div className="flex flex-wrap items-center gap-2">
                    {canManage && (
                        <Button asChild variant="outline" size="sm">
                            <a href="/admin/penyesuaian-stok/export" download>
                                <FileSpreadsheet className="size-3.5 mr-1.5" />
                                Ekspor Excel
                            </a>
                        </Button>
                    )}
                    {canManage && (
                        <Button onClick={() => setCreateOpen(true)} size="sm" className="gap-1.5 font-medium">
                            <Plus className="size-4" />
                            Input Opname / Penyesuaian
                        </Button>
                    )}
                </div>
            }
        >
            <Card className="border-border shadow-xs">
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between p-4 border-b border-border">
                    <SearchBox
                        value={search}
                        onChange={setSearch}
                        placeholder="Cari kode, nama barang, atau alasan..."
                        className="sm:w-80"
                    />
                    <div className="text-xs text-muted-foreground">
                        Total: <strong className="text-foreground">{adjustments.total ?? adjustmentList.length}</strong> catatan
                    </div>
                </div>

                <CardContent className="p-0">
                    <div className="overflow-x-auto">
                        <Table>
                            <TableHeader>
                                <TableRow className="bg-muted/30">
                                    <TableHead className="w-12 text-center">No</TableHead>
                                    <TableHead>Waktu & Tanggal</TableHead>
                                    <TableHead>Kode & Nama Barang</TableHead>
                                    <TableHead>Jenis Penyesuaian</TableHead>
                                    <TableHead className="text-right">Stok Sebelum</TableHead>
                                    <TableHead className="text-right">Stok Sesudah</TableHead>
                                    <TableHead className="text-center">Selisih</TableHead>
                                    <TableHead>Petugas</TableHead>
                                    <TableHead>Alasan / Keterangan</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {adjustmentList.length === 0 ? (
                                    <TableRow>
                                        <TableCell colSpan={9} className="h-48 text-center">
                                            <Empty
                                                title="Belum ada catatan penyesuaian stok"
                                                description={search ? "Tidak ditemukan hasil sesuai kata kunci." : "Riwayat penyesuaian atau stock opname akan muncul di sini."}
                                            />
                                        </TableCell>
                                    </TableRow>
                                ) : (
                                    adjustmentList.map((item, idx) => (
                                        <TableRow key={item.id} className="hover:bg-muted/40">
                                            <TableCell className="text-center font-mono text-xs text-muted-foreground">
                                                {((adjustments.current_page || 1) - 1) * (adjustments.per_page || 15) + idx + 1}
                                            </TableCell>
                                            <TableCell className="text-xs text-muted-foreground whitespace-nowrap">
                                                {fmtDate(item.created_at)}
                                            </TableCell>
                                            <TableCell>
                                                <div className="font-semibold text-foreground text-sm">
                                                    {item.barang?.nama_barang || "—"}
                                                </div>
                                                <div className="font-mono text-xs text-muted-foreground">
                                                    {item.barang?.kode_barang || "—"}
                                                </div>
                                            </TableCell>
                                            <TableCell className="text-xs text-foreground capitalize">
                                                {item.jenis_penyesuaian?.replace("_", " ") || "Opname"}
                                            </TableCell>
                                            <TableCell className="text-right font-mono text-sm text-muted-foreground">
                                                {fmtNumber(item.stok_sebelum)} {item.barang?.satuan || "unit"}
                                            </TableCell>
                                            <TableCell className="text-right font-mono text-sm font-semibold text-foreground">
                                                {fmtNumber(item.stok_sesudah)} {item.barang?.satuan || "unit"}
                                            </TableCell>
                                            <TableCell className="text-center font-mono text-sm">
                                                {item.selisih > 0 ? (
                                                    <span className="text-foreground font-semibold">+{item.selisih}</span>
                                                ) : item.selisih < 0 ? (
                                                    <span className="text-foreground font-semibold">{item.selisih}</span>
                                                ) : (
                                                    <span className="text-muted-foreground">0</span>
                                                )}
                                            </TableCell>
                                            <TableCell className="text-xs text-foreground">
                                                {item.user?.name || "Sistem"}
                                            </TableCell>
                                            <TableCell className="text-xs text-muted-foreground max-w-xs truncate" title={item.alasan}>
                                                {item.alasan}
                                            </TableCell>
                                        </TableRow>
                                    ))
                                )}
                            </TableBody>
                        </Table>
                    </div>

                    <div className="p-4 border-t border-border">
                        <Pagination data={adjustments} />
                    </div>
                </CardContent>
            </Card>

            {/* DIALOG PENYESUAIAN STOK */}
            <Dialog open={createOpen} onOpenChange={setCreateOpen}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>Input Penyesuaian Stok / Opname</DialogTitle>
                        <DialogDescription>
                            Sesuaikan jumlah stok ready barang berdasarkan hasil penghitungan fisik gudang atau penyesuaian resmi.
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={handleSubmit} className="space-y-4 py-2">
                        <Field label="Pilih Barang" error={form.errors.master_barang_id} required>
                            <Select
                                value={form.data.master_barang_id}
                                onValueChange={handleBarangChange}
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="Pilih barang..." />
                                </SelectTrigger>
                                <SelectContent className="max-h-56">
                                    {barangs.map((b) => (
                                        <SelectItem key={b.id} value={String(b.id)}>
                                            {b.kode_barang} — {b.nama_barang} (Stok Ready: {b.stok_ready})
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </Field>

                        {selectedBarang && (
                            <div className="rounded-md border border-border bg-muted/30 p-3 text-xs space-y-1">
                                <div className="flex justify-between text-muted-foreground">
                                    <span>Stok Ready Saat Ini di Sistem:</span>
                                    <strong className="text-foreground font-mono">{currentStock} {selectedBarang.satuan}</strong>
                                </div>
                                <div className="flex justify-between text-muted-foreground">
                                    <span>Selisih Hitungan Fisik:</span>
                                    <strong className="font-mono text-foreground">
                                        {selisih > 0 ? `+${selisih}` : selisih} {selectedBarang.satuan}
                                    </strong>
                                </div>
                            </div>
                        )}

                        <div className="grid grid-cols-2 gap-3">
                            <Field label="Stok Fisik Sebenarnya" error={form.errors.stok_sesudah} required>
                                <Input
                                    type="number"
                                    min="0"
                                    max="1000000"
                                    placeholder="Contoh: 10"
                                    value={form.data.stok_sesudah}
                                    onChange={(e) => form.setData("stok_sesudah", e.target.value)}
                                    required
                                />
                            </Field>

                            <Field label="Jenis Penyesuaian" error={form.errors.jenis_penyesuaian} required>
                                <Select
                                    value={form.data.jenis_penyesuaian}
                                    onValueChange={(val) => form.setData("jenis_penyesuaian", val)}
                                >
                                    <SelectTrigger>
                                        <SelectValue placeholder="Jenis" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="opname">Stock Opname Fisik</SelectItem>
                                        <SelectItem value="koreksi_hitung">Koreksi Salah Hitung</SelectItem>
                                        <SelectItem value="kerusakan_gudang">Kerusakan Internal Rak</SelectItem>
                                        <SelectItem value="lainnya">Lainnya</SelectItem>
                                    </SelectContent>
                                </Select>
                            </Field>
                        </div>

                        <Field label="Alasan / Berita Acara Penyesuaian" error={form.errors.alasan} required>
                            <Textarea
                                placeholder="Jelaskan alasan perubahan stok (misal: Hasil stock opname akhir bulan November rak A-3)..."
                                value={form.data.alasan}
                                onChange={(e) => form.setData("alasan", e.target.value)}
                                rows={3}
                                required
                            />
                        </Field>

                        <DialogFooter className="pt-2">
                            <Button type="button" variant="outline" onClick={() => setCreateOpen(false)}>
                                Batal
                            </Button>
                            <Button type="submit" disabled={form.processing}>
                                {form.processing ? "Menyimpan..." : "Simpan Penyesuaian Stok"}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </Workspace>
    );
}
