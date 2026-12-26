import React, { useState } from "react";
import { Link, useForm } from "@inertiajs/react";
import { ArrowLeft, Camera, CircleAlert, Info, QrCode, Scan, X } from "lucide-react";
import {
    AppSelect,
    Button,
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    Field,
    Input,
    SearchableSelect,
    Textarea,
} from "@/components/ui";
import { QrCamera } from "@/components/shared/QrCamera";
import { Workspace } from "@/components/layout/Workspace";
import { priorityOptions, rows, today } from "@/lib/format";
import { urls } from "@/lib/urls";

export default function PenukaranCreate({
    barang = [],
    pic = [],
    teknisi = [],
}) {
    const { data, setData, post, processing, errors, progress } = useForm({
        pic_lapangan_id: "",
        master_barang_id: "",
        replacement_barang_id: "",
        jumlah: 1,
        foto_before: null,
        status_awal: "repair",
        teknisi_id: "",
        uraian_kerusakan: "",
        prioritas: "medium",
        target_selesai: "",
    });

    const barangList = rows(barang).filter((item) => item.aktif !== false);
    const picList = rows(pic).filter((item) => item.aktif !== false);
    const teknisiList = rows(teknisi).filter((item) => item.aktif !== false);

    const barangOptions = barangList.map((item) => ({
        value: item.id,
        label: `${item.kode_barang ? `${item.kode_barang} · ` : ""}${item.nama_barang || item.nama}`,
        nama: item.nama_barang || item.nama,
        kode: item.kode_barang || "",
        sublabel: [
            `Kode: ${item.kode_barang || "—"}`,
            item.part_number && `PN: ${item.part_number}`,
            item.lokasi_rak && `Rak: ${item.lokasi_rak}`,
            `Kategori: ${item.kategori || "Umum"}`,
        ].filter(Boolean).join(" · "),
        badge: item.stok_ready != null ? `Stok Ready: ${item.stok_ready}` : null,
    }));

    const picOptions = picList.map((item) => ({
        value: item.id,
        label: `${item.nama}${item.departemen ? ` (${item.departemen})` : ""}`,
        nama: item.nama,
        sublabel: `NIK: ${item.nomor_identitas || "—"} · Dept: ${item.departemen || "—"} · Lokasi: ${item.lokasi || "—"}`,
    }));

    const teknisiOptions = teknisiList.map((item) => ({
        value: item.id,
        label: `${item.nama}${item.keahlian ? ` · ${item.keahlian}` : ""}`,
        nama: item.nama,
        sublabel: `Keahlian: ${item.keahlian || "Umum"} · Kontak: ${item.kontak || "—"}`,
        badge: item.keahlian || null,
    }));

    const selectedReplacement = barangList.find(
        (item) => String(item.id) === String(data.replacement_barang_id),
    );

    const isExceedingStock = Boolean(
        selectedReplacement &&
        Number(data.jumlah) > (selectedReplacement.stok_ready ?? 0)
    );
    const isOutOfStock = Boolean(
        selectedReplacement &&
        (selectedReplacement.stok_ready ?? 0) <= 0
    );

    const [scannerTarget, setScannerTarget] = useState(null);
    const [scannedCode, setScannedCode] = useState("");
    const [scanError, setScanError] = useState("");
    const [cameraActive, setCameraActive] = useState(false);

    const handleOpenScanner = (target) => {
        setScannerTarget(target);
        setScannedCode("");
        setScanError("");
        setCameraActive(false);
    };

    const handleApplyBarcode = (code) => {
        const clean = code.trim().toLowerCase();
        if (!clean) return;
        const matches = ["kode_barang", "part_number", "nama_barang"]
            .map((key) => barangList.filter((b) => b[key]?.toLowerCase() === clean))
            .find((found) => found.length) ?? [];
        const [matched] = matches;

        if (matches.length > 1) {
            setScanError(`"${code}" dipakai ${matches.length} barang: ${matches.map((b) => b.kode_barang).join(", ")}. Masukkan kode barangnya.`);
        } else if (matched) {
            if (scannerTarget === "broken") {
                setData("master_barang_id", matched.id);
            } else if (scannerTarget === "replacement") {
                setData("replacement_barang_id", matched.id);
            }
            stopCamera();
            setScannerTarget(null);
        } else {
            setScanError(`Kode "${code}" tidak ditemukan pada katalog Master Barang.`);
        }
    };

    const stopCamera = () => setCameraActive(false);

    const submit = (e) => {
        e.preventDefault();
        if (isOutOfStock || isExceedingStock) {
            return;
        }
        post(urls.penukaran, { forceFormData: true });
    };

    return (
        <Workspace
            title="Catat Penukaran Barang"
            description="Dokumentasikan serah terima barang rusak dari PIC lapangan dan barang pengganti siap pakai."
            breadcrumbs={[
                { label: "Operasional", href: urls.penukaran },
                { label: "Penukaran Barang", href: urls.penukaran },
                { label: "Transaksi Baru" },
            ]}
            autoReload={false}
            actions={
                <Button variant="outline" size="sm" asChild>
                    <Link href={urls.penukaran}>
                        <ArrowLeft className="size-4" />
                        Kembali
                    </Link>
                </Button>
            }
        >
            <form
                onSubmit={submit}
                className="grid grid-cols-1 gap-6 xl:grid-cols-[minmax(0,1fr)_340px]"
            >
                <div className="space-y-6">
                    {/* Section 1: Parties and items */}
                    <Card className="border-border shadow-xs">
                        <CardHeader className="pb-3">
                            <CardTitle className="text-base font-semibold">
                                01 · Informasi Pihak & Barang
                            </CardTitle>
                            <CardDescription>
                                Pilih PIC lapangan yang menyerahkan serta barang
                                yang dipertukarkan
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="grid grid-cols-1 gap-5 sm:grid-cols-2">
                            <Field
                                label="PIC Lapangan Penyerah"
                                required
                                error={errors.pic_lapangan_id}
                            >
                                <SearchableSelect
                                    value={data.pic_lapangan_id}
                                    onValueChange={(v) =>
                                        setData("pic_lapangan_id", v)
                                    }
                                    options={picOptions}
                                    placeholder="Pilih PIC lapangan..."
                                    searchPlaceholder="Cari nama atau departemen PIC..."
                                    emptyMessage="PIC tidak ditemukan."
                                />
                            </Field>
                            <Field
                                label="Jumlah Unit Pengganti"
                                required
                                error={errors.jumlah}
                                hint={
                                    selectedReplacement
                                        ? `Stok siap pakai tersedia saat ini: ${selectedReplacement.stok_ready ?? 0} ${selectedReplacement.satuan || "unit"}`
                                        : "Pilih barang pengganti terlebih dahulu untuk memeriksa ketersediaan stok fisik"
                                }
                            >
                                <Input
                                    type="number"
                                    min="1"
                                    max={selectedReplacement?.stok_ready ?? 1}
                                    required
                                    value={data.jumlah}
                                    onChange={(e) =>
                                        setData("jumlah", e.target.value)
                                    }
                                />
                                {isExceedingStock && (
                                    <div className="flex items-start gap-2.5 rounded-lg border border-destructive/30 bg-destructive/10 p-3 text-xs text-destructive mt-2 animate-in fade-in-50 duration-200">
                                        <CircleAlert className="size-4 shrink-0 mt-0.5 text-destructive" />
                                        <div className="space-y-1">
                                            <p className="font-semibold text-destructive">
                                                Peringatan Ketersediaan Fisik Stok Gudang
                                            </p>
                                            <p className="text-[11px] leading-relaxed text-destructive/90">
                                                Permintaan sebanyak <strong>{data.jumlah} unit</strong> melebihi batas ketersediaan stok siap pakai saat ini (<strong>{selectedReplacement.stok_ready ?? 0} {selectedReplacement.satuan || "unit"}</strong>). Mohon sesuaikan kuantitas penukaran agar dokumen serah terima dan mutasi fisik dapat divalidasi.
                                            </p>
                                        </div>
                                    </div>
                                )}
                                {isOutOfStock && (
                                    <div className="flex items-start gap-2.5 rounded-lg border border-amber-500/30 bg-amber-500/10 p-3 text-xs text-amber-800 dark:text-amber-300 mt-2 animate-in fade-in-50 duration-200">
                                        <CircleAlert className="size-4 shrink-0 mt-0.5 text-amber-600 dark:text-amber-400" />
                                        <div className="space-y-1">
                                            <p className="font-semibold">
                                                Stok Peralatan Siap Pakai Tidak Tersedia
                                            </p>
                                            <p className="text-[11px] leading-relaxed">
                                                Peralatan pengganti terpilih saat ini memiliki saldo 0 unit Ready di gudang. Transaksi serah terima unit pengganti tidak dapat diproses hingga alokasi stok tersedia.
                                            </p>
                                        </div>
                                    </div>
                                )}
                            </Field>
                            <div>
                                <div className="flex items-center justify-between mb-1.5">
                                    <label className="text-xs font-semibold text-foreground">
                                        Barang Rusak Yang Diterima <span className="text-destructive">*</span>
                                    </label>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="xs"
                                        onClick={() => handleOpenScanner("broken")}
                                        className="h-6 gap-1 px-2 text-[11px]"
                                    >
                                        <QrCode className="size-3" />
                                        Scan QR
                                    </Button>
                                </div>
                                <SearchableSelect
                                    value={data.master_barang_id}
                                    onValueChange={(v) =>
                                        setData("master_barang_id", v)
                                    }
                                    options={barangOptions}
                                    placeholder="Pilih & cari barang rusak..."
                                    searchPlaceholder="Ketik kode atau nama barang..."
                                    emptyMessage="Barang tidak ditemukan."
                                />
                                {errors.master_barang_id && (
                                    <p className="text-xs text-destructive mt-1">{errors.master_barang_id}</p>
                                )}
                            </div>

                            <div>
                                <div className="flex items-center justify-between mb-1.5">
                                    <label className="text-xs font-semibold text-foreground">
                                        Barang Pengganti Yang Diberikan <span className="text-destructive">*</span>
                                    </label>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="xs"
                                        onClick={() => handleOpenScanner("replacement")}
                                        className="h-6 gap-1 px-2 text-[11px]"
                                    >
                                        <QrCode className="size-3" />
                                        Scan QR
                                    </Button>
                                </div>
                                <SearchableSelect
                                    value={data.replacement_barang_id}
                                    onValueChange={(v) =>
                                        setData("replacement_barang_id", v)
                                    }
                                    options={barangOptions}
                                    placeholder="Pilih & cari barang pengganti..."
                                    searchPlaceholder="Ketik kode atau nama barang..."
                                    emptyMessage="Barang tidak ditemukan."
                                />
                                {errors.replacement_barang_id && (
                                    <p className="text-xs text-destructive mt-1">{errors.replacement_barang_id}</p>
                                )}
                                {selectedReplacement && (
                                    <p className="text-[11px] text-muted-foreground mt-1">
                                        Stok Ready tersedia saat ini: {selectedReplacement.stok_ready ?? 0} unit
                                    </p>
                                )}
                            </div>
                        </CardContent>
                    </Card>

                    {/* Section 2: Damage description & Photo */}
                    <Card className="border-border shadow-xs">
                        <CardHeader className="pb-3">
                            <CardTitle className="text-base font-semibold">
                                02 · Kondisi Kerusakan & Bukti Fisik
                            </CardTitle>
                            <CardDescription>
                                Dokumentasi kondisi fisik awal saat diterima di gudang (Opsional)
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <Field
                                label="Uraian Kerusakan Fisik"
                                error={errors.uraian_kerusakan}
                            >
                                <Textarea
                                    value={data.uraian_kerusakan}
                                    onChange={(e) =>
                                        setData(
                                            "uraian_kerusakan",
                                            e.target.value,
                                        )
                                    }
                                    placeholder="Jelaskan bagian yang cacat, patah, aus, atau tidak berfungsi..."
                                />
                            </Field>
                            <Field
                                label="Unggah Foto Before (Opsional)"
                                error={errors.foto_before}
                                hint="Opsional · Gambar otomatis dikompresi agar hemat memori (Maks 5MB, JPG/PNG/WEBP)"
                            >
                                {data.foto_before ? (
                                    <div className="flex items-center justify-between rounded-lg border border-border bg-muted/30 p-3">
                                        <div className="flex items-center gap-3 overflow-hidden">
                                            <div className="rounded-md bg-primary/10 p-2 text-primary">
                                                <Camera className="size-5" />
                                            </div>
                                            <div className="truncate">
                                                <p className="truncate text-sm font-medium text-foreground">
                                                    {data.foto_before.name}
                                                </p>
                                                <p className="text-xs text-muted-foreground">
                                                    {(data.foto_before.size / 1024).toFixed(1)} KB
                                                </p>
                                            </div>
                                        </div>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="sm"
                                            onClick={() => setData("foto_before", null)}
                                            className="text-destructive hover:bg-destructive/10"
                                        >
                                            <X className="size-4" />
                                            Hapus
                                        </Button>
                                    </div>
                                ) : (
                                    <label className="flex min-h-24 cursor-pointer flex-col items-center justify-center rounded-lg border-2 border-dashed border-border bg-muted/20 text-center hover:border-primary/50 transition-colors p-4">
                                        <Camera className="size-6 text-muted-foreground" />
                                        <span className="mt-2 text-xs font-medium text-foreground">
                                            Klik di sini untuk memilih foto fisik barang
                                        </span>
                                        <span className="mt-0.5 text-[11px] text-muted-foreground">
                                            Tidak wajib diisi (opsional)
                                        </span>
                                        <input
                                            type="file"
                                            accept="image/*"
                                            className="sr-only"
                                            onChange={(e) =>
                                                setData(
                                                    "foto_before",
                                                    e.target.files[0] || null,
                                                )
                                            }
                                        />
                                    </label>
                                )}
                            </Field>
                            {progress && (
                                <p className="text-xs text-muted-foreground">
                                    Mengunggah foto: {progress.percentage}%
                                </p>
                            )}
                        </CardContent>
                    </Card>

                    {/* Section 3: Decision */}
                    <Card className="border-border shadow-xs">
                        <CardHeader className="pb-3">
                            <CardTitle className="text-base font-semibold">
                                03 · Keputusan Awal Tindak Lanjut
                            </CardTitle>
                            <CardDescription>
                                Tentukan apakah barang masuk antrean perbaikan
                                (WO) atau diafkirkan (Scrap)
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <Field
                                label="Keputusan Alur Barang Rusak"
                                required
                                error={errors.status_awal}
                            >
                                <AppSelect
                                    value={data.status_awal}
                                    onValueChange={(v) =>
                                        setData("status_awal", v)
                                    }
                                    options={[
                                        {
                                            value: "repair",
                                            label: "Repair · Masuk antrean & terbitkan Work Order otomatis",
                                        },
                                        {
                                            value: "scrap",
                                            label: "Scrap · Barang rusak permanen / tidak layak diperbaiki",
                                        },
                                    ]}
                                />
                            </Field>
                            {data.status_awal === "repair" && (
                                <Field
                                    label="Teknisi Penanggung Jawab"
                                    required
                                    error={errors.teknisi_id}
                                    hint="Pilih teknisi yang akan menangani Work Order pemeliharaan fisik"
                                >
                                    <SearchableSelect
                                        value={data.teknisi_id}
                                        onValueChange={(v) =>
                                            setData("teknisi_id", v)
                                        }
                                        options={teknisiOptions}
                                        placeholder="Pilih & cari teknisi maintenance..."
                                        searchPlaceholder="Cari nama atau keahlian teknisi..."
                                        emptyMessage="Data teknisi tidak ditemukan."
                                    />
                                </Field>
                            )}
                            {data.status_awal === "repair" && (
                                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                    <Field label="Prioritas Perbaikan" error={errors.prioritas}>
                                        <AppSelect
                                            value={data.prioritas}
                                            onValueChange={(v) => setData("prioritas", v)}
                                            options={priorityOptions}
                                        />
                                    </Field>
                                    <Field label="Target Selesai (Opsional)" error={errors.target_selesai}>
                                        <Input
                                            type="date"
                                            aria-label="Target selesai"
                                            min={today()}
                                            value={data.target_selesai}
                                            onChange={(e) => setData("target_selesai", e.target.value)}
                                        />
                                    </Field>
                                </div>
                            )}
                            {data.status_awal === "scrap" && (
                                <div className="flex items-center gap-2 rounded-lg border border-destructive/20 bg-destructive/10 p-3 text-xs text-destructive">
                                    <CircleAlert className="size-4 shrink-0" />
                                    <span>
                                        Barang langsung berstatus Scrap permanen
                                        dan tidak akan masuk ke stok perbaikan
                                        (WO).
                                    </span>
                                </div>
                            )}
                        </CardContent>
                    </Card>

                    <div className="space-y-2">
                        <Button
                            type="submit"
                            size="lg"
                            disabled={processing || isExceedingStock || isOutOfStock}
                            className="w-full sm:w-auto"
                        >
                            {processing
                                ? "Memproses Transaksi..."
                                : "Simpan & Terbitkan Penukaran"}
                        </Button>
                        {isExceedingStock && (
                            <p className="text-xs text-destructive font-medium">
                                * Transaksi belum dapat diterbitkan karena kuantitas ({data.jumlah} unit) melebihi ketersediaan fisik stok ({selectedReplacement?.stok_ready ?? 0} unit).
                            </p>
                        )}
                        {isOutOfStock && (
                            <p className="text-xs text-amber-600 dark:text-amber-400 font-medium">
                                * Transaksi belum dapat diterbitkan karena stok siap pakai peralatan pengganti saat ini kosong (0 unit).
                            </p>
                        )}
                    </div>
                </div>

                {/* Right Guidance Sidebar */}
                <aside className="xl:sticky xl:top-20 xl:self-start">
                    <Card className="border-border shadow-xs bg-muted/30">
                        <CardHeader className="pb-3">
                            <CardTitle className="flex items-center gap-2 text-sm font-semibold text-foreground">
                                <Info className="size-4 text-muted-foreground" />
                                Prosedur Penukaran
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <ol className="space-y-3 text-xs leading-relaxed text-muted-foreground">
                                <li>
                                    <strong className="text-foreground">
                                        01. Cek Ketersediaan:
                                    </strong>{" "}
                                    Pastikan barang pengganti berstatus Ready
                                    mencukupi sebelum diserahkan.
                                </li>
                                <li>
                                    <strong className="text-foreground">
                                        02. Dokumentasi Visual:
                                    </strong>{" "}
                                    Foto Before opsional, disarankan memperlihatkan nomor seri/kerusakan.
                                </li>
                                <li>
                                    <strong className="text-foreground">
                                        03. Penugasan Teknisi:
                                    </strong>{" "}
                                    Jika diputuskan Repair, sistem akan otomatis
                                    menerbitkan Work Order dan menugaskan
                                    teknisi pilihan.
                                </li>
                                <li>
                                    <strong className="text-foreground">
                                        04. Mutasi Stok:
                                    </strong>{" "}
                                    Stok Ready barang pengganti otomatis
                                    dikurangi satu oleh sistem database secara
                                    instan.
                                </li>
                            </ol>
                        </CardContent>
                    </Card>
                </aside>
            </form>

            {/* SCAN BARCODE / QR DIALOG */}
            <Dialog
                open={!!scannerTarget}
                onOpenChange={(val) => {
                    if (!val) {
                        stopCamera();
                        setScannerTarget(null);
                    }
                }}
            >
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2">
                            <Scan className="size-5 text-primary" />
                            Scan QR Barang {scannerTarget === "broken" ? "Rusak" : "Pengganti"}
                        </DialogTitle>
                        <DialogDescription>
                            Gunakan scanner QR fisik (USB/Bluetooth) atau kamera untuk memilih barang secara otomatis.
                        </DialogDescription>
                    </DialogHeader>

                    <div className="space-y-4 py-2">
                        {/* Live Camera View */}
                        {cameraActive ? (
                            <QrCamera
                                onDetect={handleApplyBarcode}
                                onError={(message) => {
                                    setScanError(message);
                                    stopCamera();
                                }}
                                onStop={stopCamera}
                            />
                        ) : (
                            <div className="rounded-lg border border-dashed border-border bg-muted/20 p-4 text-center space-y-2">
                                <QrCode className="size-8 mx-auto text-muted-foreground" />
                                <p className="text-xs text-muted-foreground">
                                    Gunakan kamera ponsel / laptop untuk memindai kode stiker fisik.
                                </p>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={() => {
                                        setScanError("");
                                        setCameraActive(true);
                                    }}
                                    className="gap-1.5"
                                >
                                    <Camera className="size-4" />
                                    Buka Kamera Scanner
                                </Button>
                            </div>
                        )}

                        {/* Barcode Gun / Manual Input */}
                        <div className="space-y-2">
                            <label className="text-xs font-semibold text-foreground flex items-center justify-between">
                                <span>Input Cepat / Scanner Fisik:</span>
                                <span className="text-[10px] text-muted-foreground">Tekan Enter setelah scan</span>
                            </label>
                            <div className="flex gap-2">
                                <Input
                                    autoFocus
                                    placeholder="Scan QR di sini atau ketik kode..."
                                    value={scannedCode}
                                    onChange={(e) => {
                                        setScannedCode(e.target.value);
                                        setScanError("");
                                    }}
                                    onKeyDown={(e) => {
                                        if (e.key === "Enter") {
                                            e.preventDefault();
                                            handleApplyBarcode(scannedCode);
                                        }
                                    }}
                                    className="font-mono text-sm"
                                />
                                <Button
                                    type="button"
                                    onClick={() => handleApplyBarcode(scannedCode)}
                                    disabled={!scannedCode.trim()}
                                >
                                    Terapkan
                                </Button>
                            </div>
                        </div>

                        {/* Error Alert */}
                        {scanError && (
                            <div className="rounded-lg bg-rose-500/10 border border-rose-500/20 p-2.5 text-xs text-rose-700 dark:text-rose-300 flex items-start gap-2">
                                <CircleAlert className="size-4 shrink-0 mt-0.5" />
                                <span>{scanError}</span>
                            </div>
                        )}
                    </div>

                    <DialogFooter className="pt-2">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => {
                                stopCamera();
                                setScannerTarget(null);
                            }}
                        >
                            Tutup
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </Workspace>
    );
}
