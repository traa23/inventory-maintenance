import React, { useState } from "react";
import { Link, router, useForm } from "@inertiajs/react";
import { ArrowLeft, ExternalLink, Play, Printer, Trash2, Upload, UserCog } from "lucide-react";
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
import { confirmAction } from "@/components/shared/ConfirmDialog";
import { photoError, PhotoPicker } from "@/components/shared/PhotoPicker";
import { Workspace } from "@/components/layout/Workspace";
import { Status } from "@/components/shared/Status";
import { AssignmentDialog } from "@/components/wo/AssignmentDialog";
import { OverdueBadge, PriorityBadge } from "@/components/wo/WoBadges";
import { useCanManageInventory } from "@/hooks/use-can-manage-inventory";
import { fmtDate, fmtDay } from "@/lib/format";
import { urls } from "@/lib/urls";

const MAX_AFTER_PHOTOS = 3;

const Info = ({ label, value }) => (
    <div className="flex justify-between gap-4 border-b border-border py-2.5 text-sm">
        <dt className="text-muted-foreground">{label}</dt>
        <dd className="min-w-0 wrap-anywhere text-right font-medium text-foreground">
            {value || "—"}
        </dd>
    </div>
);

export default function WoShow({ workOrder, teknisi = [], canManage = true }) {
    const canAssign = useCanManageInventory();
    const [assignOpen, setAssignOpen] = useState(false);
    const [starting, setStarting] = useState(false);
    const wo = workOrder || {},
        trx = wo.transaksi_penukaran || wo.penukaran,
        item = wo.master_barang || wo.barang,
        cancelled = wo.status === "cancelled",
        closed = cancelled || ["completed", "failed"].includes(wo.status);

    // Form untuk penutupan/penyelesaian Work Order
    const { data, setData, post, processing, errors, progress } = useForm({
        rincian_perbaikan: "",
        foto_after: [],
        hasil: "berhasil",
    });

    // Form khusus untuk menambahkan Foto After kapan saja
    const uploadForm = useForm({
        foto_after: [],
    });

    const submit = (e) => {
        e.preventDefault();
        post(`${urls.wo}/${wo.id}/handover`, { forceFormData: true });
    };

    const submitAfterPhoto = (e) => {
        e.preventDefault();
        uploadForm.post(`${urls.wo}/${wo.id}/foto-after`, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => uploadForm.reset(),
        });
    };

    const deletePhoto = async (photo, index) => {
        const confirmed = await confirmAction({
            title: `Hapus foto ${index + 1}?`,
            description: "Foto yang dihapus tidak dapat dikembalikan.",
            confirmLabel: "Hapus",
            destructive: true,
        });

        if (confirmed) {
            router.delete(`${urls.wo}/${wo.id}/foto-after/${photo.name}`, {
                preserveScroll: true,
                preserveState: true,
            });
        }
    };

    const startWork = () =>
        router.post(`${urls.wo}/${wo.id}/start`, {}, {
            preserveScroll: true,
            onStart: () => setStarting(true),
            onFinish: () => setStarting(false),
        });

    const before = wo.foto_before_url || trx?.foto_before_url;
    const photos = wo.foto_after_photos || [];
    const remainingPhotos = MAX_AFTER_PHOTOS - photos.length;
    const canEditPhotos = canManage && !cancelled;

    const isFormActive = !closed && canManage && Boolean(data.rincian_perbaikan || data.foto_after.length);
    const isUploadingPhoto = uploadForm.data.foto_after.length > 0;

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
        >
            <div className="no-print flex flex-col gap-2 rounded-xl border border-border bg-card p-2 shadow-xs lg:flex-row lg:items-center lg:justify-between">
                <Button asChild variant="ghost" size="sm" className="justify-start lg:justify-center">
                    <Link href={urls.wo}>
                        <ArrowLeft className="size-4" />
                        Kembali
                    </Link>
                </Button>
                <div className="grid gap-2 sm:grid-flow-col sm:auto-cols-fr lg:auto-cols-auto">
                    {wo.status === "open" && canManage && (
                        <Button size="sm" onClick={startWork} disabled={starting}>
                            <Play className="size-4" />
                            Mulai Dikerjakan
                        </Button>
                    )}
                    {!closed && canAssign && (
                        <Button variant="outline" size="sm" onClick={() => setAssignOpen(true)}>
                            <UserCog className="size-4" />
                            Ubah Penugasan
                        </Button>
                    )}
                    <Button asChild variant="outline" size="sm">
                        <a
                            href={`${urls.wo}/${wo.id}/print`}
                            target="_blank"
                            rel="noopener noreferrer"
                        >
                            <Printer className="size-4" />
                            Cetak Surat Perintah Kerja
                        </a>
                    </Button>
                    {closed && !cancelled && (
                        <Button asChild variant="outline" size="sm">
                            <a
                                href={`${urls.wo}/${wo.id}/hasil/print`}
                                target="_blank"
                                rel="noopener noreferrer"
                            >
                                <Printer className="size-4" />
                                Cetak Laporan Hasil Pekerjaan
                            </a>
                        </Button>
                    )}
                </div>
            </div>

            <div className="grid grid-cols-1 gap-6 xl:grid-cols-[minmax(0,1fr)_380px]">
                <div className="space-y-6">
                    <Card className="border-border shadow-xs">
                        <CardHeader className="flex flex-row items-center justify-between pb-3">
                            <CardTitle className="text-base font-semibold">
                                Informasi Pekerjaan
                            </CardTitle>
                            <div className="flex flex-wrap justify-end gap-1.5">
                                <Status value={wo.status} />
                                <OverdueBadge wo={wo} />
                            </div>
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
                                    label="Prioritas"
                                    value={<PriorityBadge value={wo.prioritas} />}
                                />
                                <Info
                                    label="Target Selesai"
                                    value={wo.target_selesai_at && fmtDay(wo.target_selesai_at)}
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
                                        label={`Bukti Fisik Foto After (Opsional, maksimal ${MAX_AFTER_PHOTOS} foto)`}
                                        error={photoError(errors, "foto_after")}
                                        hint={
                                            remainingPhotos > 0
                                                ? "Foto juga dapat ditambahkan nanti setelah WO ditutup."
                                                : `Sudah ada ${MAX_AFTER_PHOTOS} foto. Hapus salah satu di kartu Foto Hasil Akhir untuk menggantinya.`
                                        }
                                    >
                                        {remainingPhotos > 0 && (
                                            <PhotoPicker
                                                files={data.foto_after}
                                                onChange={(files) => setData("foto_after", files)}
                                                max={remainingPhotos}
                                                title="Klik untuk memilih foto kondisi akhir"
                                            />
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
                            <span className="text-xs text-muted-foreground">
                                {photos.length}/{MAX_AFTER_PHOTOS} foto
                            </span>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            {photos.length > 0 && (
                                <ul className={photos.length > 1 ? "grid grid-cols-3 gap-2" : ""}>
                                    {photos.map((photo, index) => (
                                        <li
                                            key={photo.name}
                                            className="relative overflow-hidden rounded-lg border border-border bg-muted/20"
                                        >
                                            {photo.url ? (
                                                <a
                                                    href={photo.url}
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    title="Buka foto asli"
                                                >
                                                    <img
                                                        src={photo.url}
                                                        alt={`Foto hasil akhir ${index + 1}`}
                                                        className={
                                                            photos.length > 1
                                                                ? "aspect-square w-full object-cover"
                                                                : "max-h-80 w-full object-contain"
                                                        }
                                                    />
                                                </a>
                                            ) : (
                                                <div className="flex aspect-square items-center justify-center p-3 text-center text-xs text-muted-foreground">
                                                    File foto tidak ditemukan
                                                </div>
                                            )}
                                            {canEditPhotos && (
                                                <button
                                                    type="button"
                                                    onClick={() => deletePhoto(photo, index)}
                                                    aria-label={`Hapus foto hasil akhir ${index + 1}`}
                                                    title="Hapus foto"
                                                    className="absolute right-1.5 top-1.5 rounded-full bg-black/60 p-1.5 text-white hover:bg-destructive focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
                                                >
                                                    <Trash2 className="size-3.5" />
                                                </button>
                                            )}
                                        </li>
                                    ))}
                                </ul>
                            )}

                            {canEditPhotos && remainingPhotos > 0 ? (
                                <form onSubmit={submitAfterPhoto} className="space-y-3">
                                    <PhotoPicker
                                        files={uploadForm.data.foto_after}
                                        onChange={(files) => uploadForm.setData("foto_after", files)}
                                        max={remainingPhotos}
                                        title="Klik untuk menambahkan Foto After"
                                    />

                                    {uploadForm.progress && (
                                        <p className="text-xs text-muted-foreground">
                                            Mengunggah: {uploadForm.progress.percentage}%
                                        </p>
                                    )}
                                    {photoError(uploadForm.errors, "foto_after") && (
                                        <p role="alert" className="text-xs text-destructive">
                                            {photoError(uploadForm.errors, "foto_after")}
                                        </p>
                                    )}

                                    {isUploadingPhoto && (
                                        <Button
                                            type="submit"
                                            size="sm"
                                            disabled={uploadForm.processing}
                                            className="w-full"
                                        >
                                            <Upload className="size-3.5" />
                                            {uploadForm.processing
                                                ? "Menyimpan..."
                                                : `Simpan ${uploadForm.data.foto_after.length} Foto After`}
                                        </Button>
                                    )}
                                </form>
                            ) : (
                                photos.length === 0 && (
                                    <div className="rounded-lg border border-dashed border-border bg-muted/30 p-6 text-center text-xs text-muted-foreground">
                                        Foto dokumentasi fisik setelah perbaikan belum tersedia.
                                    </div>
                                )
                            )}
                        </CardContent>
                    </Card>
                </div>
            </div>

            {!closed && canAssign && (
                <AssignmentDialog
                    wo={wo}
                    teknisi={teknisi}
                    open={assignOpen}
                    onOpenChange={setAssignOpen}
                />
            )}
        </Workspace>
    );
}
