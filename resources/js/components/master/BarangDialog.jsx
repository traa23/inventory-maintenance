import React from "react";
import { Link } from "@inertiajs/react";
import { Package } from "lucide-react";
import {
    Button,
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    Field,
    Input,
    Textarea,
} from "@/components/ui";
import { urls } from "@/lib/urls";
import { useMasterForm } from "./use-master-form";

export function BarangDialog({ item, open, onOpenChange }) {
    const { data, setData, processing, errors, submit } = useMasterForm({ kind: "barang", item, open, onOpenChange });

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-2xl max-h-[90vh] overflow-y-auto">
                <DialogHeader>
                    <DialogTitle className="flex items-center gap-2.5 text-lg font-bold text-foreground">
                        <Package className="size-5 text-primary" />
                        {item ? "Perbarui Data Peralatan" : "Tambah Peralatan Baru"}
                    </DialogTitle>
                    <DialogDescription>
                        {item
                            ? `Perbarui spesifikasi katalog untuk kode [${item.kode_barang || "—"}].`
                            : "Daftarkan peralatan baru ke dalam katalog Master Barang Besmindo."}
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={submit} className="space-y-5 pt-2">
                    {/* Section 1: Identitas & Klasifikasi Katalog */}
                    <div className="space-y-3">
                        <div className="flex items-center gap-2 border-b border-border/60 pb-2">
                            <span className="flex size-5 items-center justify-center rounded-full bg-primary/10 text-[11px] font-bold text-primary">
                                1
                            </span>
                            <h3 className="text-xs font-semibold uppercase tracking-wider text-muted-foreground">
                                Informasi Identitas & Katalog
                            </h3>
                        </div>
                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                            <Field
                                label="Kode Barang"
                                error={errors.kode_barang}
                                required
                                hint="Kode unik inventaris peralatan"
                            >
                                <Input
                                    value={data.kode_barang ?? ""}
                                    onChange={(e) => setData("kode_barang", e.target.value)}
                                    placeholder="Misal: BMS-VALVE-001"
                                    required
                                    className="font-mono"
                                />
                            </Field>
                            <Field
                                label="Nama Peralatan"
                                error={errors.nama_barang}
                                required
                                hint="Nama atau deskripsi fisik barang"
                            >
                                <Input
                                    value={data.nama_barang ?? ""}
                                    onChange={(e) => setData("nama_barang", e.target.value)}
                                    placeholder="Misal: Valve Ball 2 inch 600 psi"
                                    required
                                />
                            </Field>
                            <Field
                                label="Part Number"
                                error={errors.part_number}
                                hint="Nomor dari pabrik, bisa dipakai saat scan"
                            >
                                <Input
                                    value={data.part_number ?? ""}
                                    onChange={(e) => setData("part_number", e.target.value)}
                                    placeholder="Misal: FF-5052"
                                    maxLength={100}
                                />
                            </Field>
                            <Field
                                label="Lokasi Rak"
                                error={errors.lokasi_rak}
                                hint="Ikut tercetak di label QR"
                            >
                                <Input
                                    value={data.lokasi_rak ?? ""}
                                    onChange={(e) => setData("lokasi_rak", e.target.value)}
                                    placeholder="Misal: Rak A-03"
                                    maxLength={100}
                                />
                            </Field>
                            <Field
                                label="Kategori Peralatan"
                                error={errors.kategori}
                                hint="Kelompok klasifikasi aset"
                            >
                                <Input
                                    value={data.kategori ?? ""}
                                    onChange={(e) => setData("kategori", e.target.value)}
                                    placeholder="Misal: Valve, Drilling, Fitting, PPE"
                                />
                            </Field>
                            <Field
                                label="Satuan Unit"
                                error={errors.satuan}
                                required
                                hint="Satuan perhitungan fisik (misal: Unit, Ea, Pcs)"
                            >
                                <Input
                                    value={data.satuan ?? ""}
                                    onChange={(e) => setData("satuan", e.target.value)}
                                    placeholder="Misal: Unit, Ea, Pcs, Set"
                                    required
                                />
                            </Field>
                        </div>
                    </div>

                    {/* Section 2: Kontrol Saldo & Ambang Batas Stok */}
                    <div className="rounded-lg border border-border/80 bg-muted/30 p-4 space-y-3.5">
                        <div className="flex items-center gap-2 border-b border-border/60 pb-2">
                            <span className="flex size-5 items-center justify-center rounded-full bg-primary/10 text-[11px] font-bold text-primary">
                                2
                            </span>
                            <div>
                                <h3 className="text-xs font-semibold uppercase tracking-wider text-foreground">
                                    Manajemen Saldo & Ambang Batas Stok
                                </h3>
                                <p className="text-[11px] text-muted-foreground">
                                    Pastikan kuantitas fisik siap pakai sesuai dengan inventaris aktual di rak gudang.
                                </p>
                            </div>
                        </div>

                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                            <Field
                                label="Stok Siap Pakai (Ready)"
                                error={errors.stok_ready}
                                required={!item}
                                hint={
                                    item ? (
                                        <>
                                            Ubah stok melalui menu{" "}
                                            <Link href={urls.opname} className="font-medium text-primary underline">
                                                Penyesuaian Stok
                                            </Link>
                                        </>
                                    ) : (
                                        "Kuantitas fisik siap pakai di rak gudang saat ini"
                                    )
                                }
                            >
                                <Input
                                    type="number"
                                    min={0}
                                    max={1000000}
                                    disabled={!!item}
                                    value={data.stok_ready ?? ""}
                                    onChange={(e) => setData("stok_ready", e.target.value === "" ? "" : Number(e.target.value))}
                                    placeholder="0"
                                    required
                                    className="font-mono text-base font-semibold"
                                />
                            </Field>
                            <Field
                                label="Batas Minimum Stok (Alert)"
                                error={errors.min_stok}
                                hint="Pemicu status Kritis jika stok ready ≤ batas ini"
                            >
                                <Input
                                    type="number"
                                    min={0}
                                    max={1000000}
                                    value={data.min_stok ?? ""}
                                    onChange={(e) => setData("min_stok", e.target.value === "" ? "" : Number(e.target.value))}
                                    placeholder="0"
                                    className="font-mono text-base font-semibold"
                                />
                            </Field>
                        </div>

                        {item && (
                            <div className="mt-2 pt-2.5 border-t border-border/60 flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                                <span className="font-semibold text-foreground">Rincian Saldo Terdaftar:</span>
                                <span className="rounded-md bg-amber-500/10 border border-amber-500/20 px-2 py-0.5 text-amber-700 dark:text-amber-400 font-mono text-[11px]">
                                    Dalam Perbaikan (WO): <strong>{item.stok_repair ?? 0}</strong> {item.satuan || "unit"}
                                </span>
                                <span className="rounded-md bg-rose-500/10 border border-rose-500/20 px-2 py-0.5 text-rose-700 dark:text-rose-400 font-mono text-[11px]">
                                    Scrap / Afkir: <strong>{item.stok_scrap ?? 0}</strong> {item.satuan || "unit"}
                                </span>
                                <span className="rounded-md bg-background border border-border px-2 py-0.5 text-foreground font-mono text-[11px] font-semibold sm:ml-auto">
                                    Total Fisik: {(Number(data.stok_ready || 0)) + Number(item.stok_repair || 0) + Number(item.stok_scrap || 0)} {item.satuan || "unit"}
                                </span>
                            </div>
                        )}
                    </div>

                    {/* Section 3: Spesifikasi Teknis & Status */}
                    <div className="space-y-3">
                        <div className="flex items-center gap-2 border-b border-border/60 pb-2">
                            <span className="flex size-5 items-center justify-center rounded-full bg-primary/10 text-[11px] font-bold text-primary">
                                3
                            </span>
                            <h3 className="text-xs font-semibold uppercase tracking-wider text-muted-foreground">
                                Spesifikasi Teknis & Operasional
                            </h3>
                        </div>

                        <Field
                            label="Spesifikasi Teknis"
                            error={errors.spesifikasi}
                            hint="Rincian dimensi, toleransi tekanan, atau catatan tambahan"
                        >
                            <Textarea
                                rows={3}
                                value={data.spesifikasi ?? ""}
                                onChange={(e) => setData("spesifikasi", e.target.value)}
                                placeholder="Masukkan spesifikasi teknis peralatan..."
                            />
                        </Field>

                        <div className="flex items-center justify-between rounded-lg border border-border bg-muted/20 p-3">
                            <div className="space-y-0.5">
                                <label
                                    htmlFor="aktif-barang"
                                    className="text-sm font-medium text-foreground select-none cursor-pointer block"
                                >
                                    Status Data Aktif
                                </label>
                                <p className="text-xs text-muted-foreground">
                                    Peralatan yang berstatus aktif dapat dipilih pada form transaksi penukaran barang.
                                </p>
                            </div>
                            <input
                                id="aktif-barang"
                                type="checkbox"
                                checked={!!data.aktif}
                                onChange={(e) => setData("aktif", e.target.checked)}
                                className="size-4 rounded border-input text-primary focus:ring-ring cursor-pointer"
                            />
                        </div>
                        {errors.aktif && (
                            <p className="text-xs text-destructive">{errors.aktif}</p>
                        )}
                    </div>

                    <DialogFooter className="pt-2">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => onOpenChange(false)}
                        >
                            Batal
                        </Button>
                        <Button type="submit" disabled={processing}>
                            {processing
                                ? "Menyimpan Perubahan..."
                                : item
                                  ? "Simpan Perubahan"
                                  : "Daftarkan Barang"}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
