import React from "react";
import { Link, useForm } from "@inertiajs/react";
import { ArrowLeft, Camera, ExternalLink, Printer, Upload, X } from "lucide-react";
import {
    AppSelect,
    Button,
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
    Field,
    Textarea,
} from "@/components/ui";
import { fmtDate, Status, urls, Workspace } from "@/components/Workspace";

const Info = ({ label, value }) => (
    <div className="flex justify-between gap-4 border-b border-border py-2.5 text-sm">
        <dt className="text-muted-foreground">{label}</dt>
        <dd className="text-right font-medium text-foreground">
            {value || "—"}
        </dd>
    </div>
);

export default function WoShow({ workOrder, teknisi = [], canManage = true }) {
    const wo = workOrder || {},
        trx = wo.transaksi_penukaran || wo.penukaran,
        item = wo.master_barang || wo.barang,
        cancelled = wo.status === "cancelled",
        closed = cancelled || ["completed", "failed"].includes(wo.status);

    // Form untuk penutupan/penyelesaian Work Order
    const { data, setData, post, processing, errors, progress } = useForm({
        rincian_perbaikan: "",
        foto_after: null,
        hasil: "berhasil",
    });

    // Form khusus untuk mengunggah / memperbarui Foto After kapan saja
    const uploadForm = useForm({
        foto_after: null,
    });
    const [isReplacingAfter, setIsReplacingAfter] = React.useState(false);

    const submit = (e) => {
        e.preventDefault();
        post(`${urls.wo}/${wo.id}/handover`, { forceFormData: true });
    };

    const submitAfterPhoto = (e) => {
        e.preventDefault();
        uploadForm.post(`${urls.wo}/${wo.id}/foto-after`, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                uploadForm.reset();
                setIsReplacingAfter(false);
            },
        });
    };

    const before = wo.foto_before_url || trx?.foto_before_url;
    const after = wo.foto_after_url;

    const isFormActive = !closed && canManage && Boolean(data.rincian_perbaikan || data.foto_after);
    const isUploadingPhoto = Boolean(uploadForm.data.foto_after);

    return (
        <Workspace
            title={wo.nomor_wo || "Detail Work Order"}
            description="Tinjau detail kerusakan peralatan, penugasan teknisi, dan dokumentasi penyelesaian perbaikan."
            breadcrumbs={[
                { label: "Operasional", href: urls.wo },
                { label: "Work Order", href: urls.wo },
                { label: wo.nomor_wo || "Detail" },
            ]}
            autoReload={!isFormActive && !isUploadingPhoto}
            actions={
                <div className="flex flex-wrap items-center gap-2">
                    <Button asChild variant="outline" size="sm">
                        <Link href={urls.wo}>
                            <ArrowLeft className="size-4" />
                            Kembali
                        </Link>
                    </Button>
                    <Button asChild variant="outline" size="sm">
                        <a
                            href={`${urls.wo}/${wo.id}/print`}
                            target="_blank"
                            rel="noopener noreferrer"
                        >
                            <Printer className="size-4 mr-1.5" />
                            Cetak Surat Perintah Kerja (PDF)
                        </a>
                    </Button>
                    {closed && !cancelled && (
                        <Button asChild variant="outline" size="sm">
                            <a
                                href={`${urls.wo}/${wo.id}/hasil/print`}
                                target="_blank"
                                rel="noopener noreferrer"
                            >
                                <Printer className="size-4 mr-1.5" />
                                Cetak Laporan Hasil Pekerjaan (PDF)
                            </a>
                        </Button>
                    )}
                </div>
            }
        >
            <div className="grid gap-6 xl:grid-cols-[1fr_380px]">
                <div className="space-y-6">
                    <Card className="border-border shadow-xs">
                        <CardHeader className="flex flex-row items-center justify-between pb-3">
                            <CardTitle className="text-base font-semibold">
                                Informasi Pekerjaan
                            </CardTitle>
                            <Status value={wo.status} />
                        </CardHeader>
                        <CardContent>
                            <dl>
                                <Info
                                    label="Nomor Work Order"
                                    value={wo.nomor_wo}
                                />
                                <Info
                                    label="Barang Yang Diperbaiki"
                                    value={item?.nama_barang || item?.nama}
                                />
                                <Info
                                    label="Kode Barang"
                                    value={item?.kode_barang || item?.kode}
                                />
                                <Info
                                    label="PIC Lapangan"
                                    value={
                                        trx?.pic_lapangan?.nama ||
                                        trx?.nama_pekerja_lapangan
                                    }
                                />
                                <Info
                                    label="Teknisi Penanggung Jawab"
                                    value={wo.teknisi?.nama || wo.nama_teknisi}
                                />
                                <Info
                                    label="Waktu Dibuat"
                                    value={fmtDate(
                                        wo.dibuat_at || wo.created_at,
                                    )}
                                />
                                <Info
                                    label="Uraian Kerusakan Fisik"
                                    value={
                                        wo.detail_kerusakan ||
                                        trx?.uraian_kerusakan
                                    }
                                />
                                <Info
                                    label="Asal Penukaran"
                                    value={
                                        trx && (
                                            <Link
                                                className="font-medium text-foreground hover:underline"
                                                href={`${urls.penukaran}/${trx.id}`}
                                            >
                                                {trx.nomor_transaksi ||
                                                    `#${trx.id}`}
                                            </Link>
                                        )
                                    }
                                />
                            </dl>
                        </CardContent>
                    </Card>

                    {!closed && canManage ? (
                        <Card className="border-border shadow-xs">
                            <CardHeader className="pb-3">
                                <CardTitle className="text-base font-semibold">
                                    Serah Terima & Penyelesaian WO
                                </CardTitle>
                                <CardDescription>
                                    Diisi oleh admin gudang setelah menerima
                                    fisik barang dan laporan pekerjaan dari
                                    teknisi{" "}
                                    <strong>
                                        {wo.teknisi?.nama ||
                                            wo.nama_teknisi ||
                                            ""}
                                    </strong>
                                    .
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <form onSubmit={submit} className="space-y-4">
                                    <Field
                                        label="Rincian Hasil Pekerjaan Perbaikan"
                                        required
                                        error={errors.rincian_perbaikan}
                                    >
                                        <Textarea
                                            required
                                            value={data.rincian_perbaikan}
                                            onChange={(e) =>
                                                setData(
                                                    "rincian_perbaikan",
                                                    e.target.value,
                                                )
                                            }
                                            placeholder="Jelaskan tindakan perbaikan yang telah dilakukan dan kondisi akhir barang..."
                                        />
                                    </Field>

                                    <Field
                                        label="Bukti Fisik Foto After (Opsional)"
                                        error={errors.foto_after}
                                        hint="Opsional · Gambar otomatis dikompresi (Maksimal 5MB, JPG/PNG/WEBP)"
                                    >
                                        {data.foto_after ? (
                                            <div className="flex items-center justify-between rounded-lg border border-border bg-muted/30 p-3">
                                                <div className="flex items-center gap-3 overflow-hidden">
                                                    <div className="rounded-md bg-primary/10 p-2 text-primary">
                                                        <Camera className="size-5" />
                                                    </div>
                                                    <div className="truncate">
                                                        <p className="truncate text-sm font-medium text-foreground">
                                                            {data.foto_after.name}
                                                        </p>
                                                        <p className="text-xs text-muted-foreground">
                                                            {(data.foto_after.size / 1024).toFixed(1)} KB
                                                        </p>
                                                    </div>
                                                </div>
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="sm"
                                                    onClick={() => setData("foto_after", null)}
                                                    className="text-destructive hover:bg-destructive/10"
                                                >
                                                    <X className="size-4" />
                                                    Hapus
                                                </Button>
                                            </div>
                                        ) : (
                                            <label className="flex min-h-24 cursor-pointer flex-col items-center justify-center rounded-lg border-2 border-dashed border-border bg-muted/20 text-center hover:border-primary/50 transition-colors p-4">
                                                <Camera className="size-5 text-muted-foreground" />
                                                <span className="mt-2 text-xs font-medium text-foreground">
                                                    Klik untuk mengunggah foto kondisi akhir (Opsional)
                                                </span>
                                                <span className="mt-0.5 text-[11px] text-muted-foreground">
                                                    Tidak wajib diisi, foto juga dapat ditambahkan nanti setelah penutupan WO
                                                </span>
                                                <input
                                                    type="file"
                                                    accept="image/*"
                                                    className="sr-only"
                                                    onChange={(e) =>
                                                        setData(
                                                            "foto_after",
                                                            e.target.files[0] ||
                                                                null,
                                                        )
                                                    }
                                                />
                                            </label>
                                        )}
                                    </Field>

                                    {progress && (
                                        <p className="text-xs text-muted-foreground">
                                            Mengunggah foto:{" "}
                                            {progress.percentage}%
                                        </p>
                                    )}

                                    <Field
                                        label="Keputusan Akhir Kondisi Barang"
                                        required
                                        error={errors.hasil}
                                    >
                                        <AppSelect
                                            value={data.hasil}
                                            onValueChange={(v) =>
                                                setData("hasil", v)
                                            }
                                            options={[
                                                {
                                                    value: "berhasil",
                                                    label: "Berhasil Diperbaiki · Masuk ke Stok Ready",
                                                },
                                                {
                                                    value: "gagal",
                                                    label: "Gagal / Rusak Total · Ditetapkan Sebagai Scrap",
                                                },
                                            ]}
                                        />
                                    </Field>

                                    <div className="rounded-lg border border-border bg-muted/40 p-3 text-xs text-muted-foreground">
                                        Perhatian: Menutup work order akan
                                        memperbarui stok inventaris secara
                                        otomatis dan permanen. Pastikan
                                        pemeriksaan fisik telah sesuai.
                                    </div>

                                    <Button
                                        type="submit"
                                        className="w-full"
                                        disabled={processing}
                                    >
                                        {processing
                                            ? "Memproses Penutupan..."
                                            : "Tutup & Simpan Penyelesaian Work Order"}
                                    </Button>
                                </form>
                            </CardContent>
                        </Card>
                    ) : (
                        <Card className="border-border shadow-xs">
                            <CardHeader className="pb-3">
                                <CardTitle className="text-base font-semibold">
                                    Hasil Akhir Perbaikan
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                <dl>
                                    <Info
                                        label="Keputusan Akhir"
                                        value={<Status value={wo.status} />}
                                    />
                                    <Info
                                        label="Rincian Pekerjaan"
                                        value={wo.rincian_perbaikan}
                                    />
                                    <Info
                                        label="Waktu Penutupan"
                                        value={fmtDate(
                                            wo.ditutup_at || wo.closed_at,
                                        )}
                                    />
                                    <Info
                                        label="Ditutup Oleh"
                                        value={
                                            wo.ditutup_oleh?.name ||
                                            wo.closed_by?.name
                                        }
                                    />
                                </dl>
                            </CardContent>
                        </Card>
                    )}
                </div>

                {/* Right Side Before / After Images */}
                <div className="space-y-6">
                    {/* Foto Before Card */}
                    <Card className="border-border shadow-xs">
                        <CardHeader className="pb-2">
                            <CardTitle className="text-sm font-semibold">
                                Foto Sebelum Perbaikan (Before)
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            {before ? (
                                <a
                                    href={before}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    className="group block"
                                >
                                    <img
                                        src={before}
                                        alt="Foto Sebelum Perbaikan kondisi fisik"
                                        className="max-h-80 w-full rounded-lg border border-border object-contain bg-muted/20"
                                    />
                                    <span className="mt-2 inline-flex items-center gap-1 text-xs font-medium text-foreground hover:underline">
                                        Buka foto asli{" "}
                                        <ExternalLink className="size-3.5" />
                                    </span>
                                </a>
                            ) : (
                                <div className="rounded-lg border border-dashed border-border bg-muted/30 p-6 text-center text-xs text-muted-foreground">
                                    Foto dokumentasi fisik awal tidak tersedia.
                                </div>
                            )}
                        </CardContent>
                    </Card>

                    {/* Foto After Card */}
                    <Card className="border-border shadow-xs">
                        <CardHeader className="pb-2 flex flex-row items-center justify-between">
                            <CardTitle className="text-sm font-semibold">
                                Foto Hasil Akhir (After)
                            </CardTitle>
                            {after && canManage && !cancelled && !isReplacingAfter && (
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    className="h-7 text-xs text-muted-foreground hover:text-foreground"
                                    onClick={() => setIsReplacingAfter(true)}
                                >
                                    <Upload className="size-3 mr-1" />
                                    Ganti Foto
                                </Button>
                            )}
                        </CardHeader>
                        <CardContent className="space-y-3">
                            {after && !isReplacingAfter ? (
                                <div>
                                    <a
                                        href={after}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        className="group block"
                                    >
                                        <img
                                            src={after}
                                            alt="Foto Hasil Akhir kondisi fisik"
                                            className="max-h-80 w-full rounded-lg border border-border object-contain bg-muted/20"
                                        />
                                        <span className="mt-2 inline-flex items-center gap-1 text-xs font-medium text-foreground hover:underline">
                                            Buka foto asli{" "}
                                            <ExternalLink className="size-3.5" />
                                        </span>
                                    </a>
                                </div>
                            ) : canManage && !cancelled ? (
                                <form onSubmit={submitAfterPhoto} className="space-y-3">
                                    {uploadForm.data.foto_after ? (
                                        <div className="flex items-center justify-between rounded-lg border border-border bg-muted/30 p-3">
                                            <div className="flex items-center gap-2 overflow-hidden">
                                                <Camera className="size-4 text-primary shrink-0" />
                                                <span className="truncate text-xs font-medium text-foreground">
                                                    {uploadForm.data.foto_after.name}
                                                </span>
                                            </div>
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="sm"
                                                className="h-6 w-6 p-0 text-destructive"
                                                onClick={() => uploadForm.setData("foto_after", null)}
                                            >
                                                <X className="size-3.5" />
                                            </Button>
                                        </div>
                                    ) : (
                                        <label className="flex min-h-28 cursor-pointer flex-col items-center justify-center rounded-lg border-2 border-dashed border-border bg-muted/20 text-center hover:border-primary/50 transition-colors p-4">
                                            <Camera className="size-5 text-muted-foreground" />
                                            <span className="mt-2 text-xs font-medium text-foreground">
                                                {after ? "Pilih foto pengganti baru" : "Klik untuk menambahkan Foto After"}
                                            </span>
                                            <span className="mt-0.5 text-[11px] text-muted-foreground">
                                                Otomatis dikompresi (Maksimal 5MB)
                                            </span>
                                            <input
                                                type="file"
                                                accept="image/*"
                                                required
                                                className="sr-only"
                                                onChange={(e) =>
                                                    uploadForm.setData(
                                                        "foto_after",
                                                        e.target.files[0] || null,
                                                    )
                                                }
                                            />
                                        </label>
                                    )}

                                    {uploadForm.progress && (
                                        <p className="text-xs text-muted-foreground">
                                            Mengunggah: {uploadForm.progress.percentage}%
                                        </p>
                                    )}
                                    {uploadForm.errors.foto_after && (
                                        <p className="text-xs text-destructive">
                                            {uploadForm.errors.foto_after}
                                        </p>
                                    )}

                                    <div className="flex gap-2">
                                        <Button
                                            type="submit"
                                            size="sm"
                                            disabled={!uploadForm.data.foto_after || uploadForm.processing}
                                            className="flex-1"
                                        >
                                            <Upload className="size-3.5 mr-1" />
                                            {uploadForm.processing ? "Menyimpan..." : "Simpan Foto After"}
                                        </Button>
                                        {isReplacingAfter && (
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                onClick={() => {
                                                    setIsReplacingAfter(false);
                                                    uploadForm.reset();
                                                }}
                                            >
                                                Batal
                                            </Button>
                                        )}
                                    </div>
                                </form>
                            ) : (
                                <div className="rounded-lg border border-dashed border-border bg-muted/30 p-6 text-center text-xs text-muted-foreground">
                                    Foto dokumentasi fisik setelah perbaikan belum tersedia.
                                </div>
                            )}
                        </CardContent>
                    </Card>
                </div>
            </div>
        </Workspace>
    );
}
