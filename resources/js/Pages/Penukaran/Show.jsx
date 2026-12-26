import React, { useState } from "react";
import { Link, useForm } from "@inertiajs/react";
import {
    AlertTriangle,
    ArrowLeft,
    ClipboardCheck,
    ExternalLink,
    Printer,
    RotateCcw,
} from "lucide-react";
import {
    Button,
    Card,
    CardContent,
    CardHeader,
    CardTitle,
    CardDescription,
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    Field,
    Textarea,
} from "@/components/ui";
import { Workspace } from "@/components/layout/Workspace";
import { Status } from "@/components/shared/Status";
import { useCanManageInventory } from "@/hooks/use-can-manage-inventory";
import { fmtDate } from "@/lib/format";
import { urls } from "@/lib/urls";

const Line = ({ label, value }) => (
    <div className="flex justify-between gap-4 border-b border-border py-2.5 text-sm">
        <dt className="text-muted-foreground">{label}</dt>
        <dd className="min-w-0 wrap-anywhere text-right font-medium text-foreground">
            {value ?? "—"}
        </dd>
    </div>
);

export default function PenukaranShow({ penukaran }) {
    const canManage = useCanManageInventory();
    const item = penukaran || {};
    const [reverseOpen, setReverseOpen] = useState(false);

    const reverseForm = useForm({
        alasan: "",
    });

    const handleReverse = (e) => {
        e.preventDefault();
        reverseForm.post(`/admin/penukaran/${item.id}/reverse`, {
            onSuccess: () => {
                setReverseOpen(false);
                reverseForm.reset();
            },
        });
    };

    return (
        <Workspace
            title={item.nomor_transaksi || "Detail Penukaran"}
            description="Informasi serah terima barang rusak dari lapangan dan barang pengganti siap pakai."
            breadcrumbs={[
                { label: "Operasional", href: urls.penukaran },
                { label: "Penukaran Barang", href: urls.penukaran },
                { label: item.nomor_transaksi || "Detail" },
            ]}
            actions={
                <div className="flex flex-wrap items-center gap-2">
                    <Button asChild variant="outline" size="sm">
                        <Link href={urls.penukaran}>
                            <ArrowLeft className="size-4" />
                            Kembali
                        </Link>
                    </Button>
                    <Button asChild variant="outline" size="sm">
                        <a
                            href={`${urls.penukaran}/${item.id}/print`}
                            target="_blank"
                            rel="noopener noreferrer"
                        >
                            <Printer className="size-4 mr-1.5" />
                            Cetak BAST (PDF)
                        </a>
                    </Button>
                    {!item.is_reversed && canManage && item.barang_pengganti && (
                        <Button
                            variant="destructive"
                            size="sm"
                            onClick={() => setReverseOpen(true)}
                        >
                            <RotateCcw className="size-4 mr-1.5" />
                            Batalkan Transaksi
                        </Button>
                    )}
                    {item.status_awal === "scrap" && (
                        <Button asChild variant="outline" size="sm">
                            <a
                                href={`${urls.penukaran}/${item.id}/scrap/print`}
                                target="_blank"
                                rel="noopener noreferrer"
                            >
                                <Printer className="size-4 mr-1.5" />
                                Form Scrap (PDF)
                            </a>
                        </Button>
                    )}
                </div>
            }
        >
            <div className="space-y-6">
                {item.is_reversed && (
                    <div className="rounded-xl border border-rose-500/30 bg-rose-500/10 p-4 text-rose-800 dark:text-rose-300 space-y-1">
                        <div className="flex items-center gap-2 font-bold text-sm text-rose-700 dark:text-rose-300">
                            <RotateCcw className="size-4 shrink-0" />
                            Transaksi Ini Telah Dibatalkan (Reversal)
                        </div>
                        <p className="text-xs">
                            Dibatalkan pada {fmtDate(item.reversed_at)} {item.reversed_by?.name ? `oleh ${item.reversed_by.name}` : ""}.
                            <br />
                            <strong>Alasan Pembatalan:</strong> {item.alasan_reversal || "—"}
                        </p>
                    </div>
                )}

                {!item.is_reversed && canManage && !item.barang_pengganti && (
                    <div className="flex items-start gap-2 rounded-xl border border-amber-500/20 bg-amber-500/10 p-4 text-xs text-amber-800 dark:text-amber-300">
                        <AlertTriangle className="size-4 shrink-0" />
                        <p>
                            Transaksi ini tidak memiliki data barang pengganti, sehingga tidak dapat dibatalkan otomatis. Koreksi stoknya melalui menu{" "}
                            <Link href={urls.opname} className="font-semibold underline">
                                Penyesuaian Stok
                            </Link>
                            .
                        </p>
                    </div>
                )}

                <div className="grid grid-cols-1 gap-6 lg:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)]">
                <div className="space-y-6">
                    <Card className="border-border shadow-xs">
                        <CardHeader className="pb-3">
                            <CardTitle className="text-base font-semibold">
                                Ringkasan Transaksi
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <dl>
                                <Line
                                    label="Nomor Transaksi"
                                    value={item.nomor_transaksi}
                                />
                                <Line
                                    label="Waktu Pencatatan"
                                    value={fmtDate(item.created_at)}
                                />
                                <Line
                                    label="PIC Lapangan"
                                    value={item.pic?.nama}
                                />
                                <Line
                                    label="Dicatat Oleh"
                                    value={
                                        item.created_by?.name || item.user?.name
                                    }
                                />
                                <Line
                                    label="Status Awal"
                                    value={<Status value={item.status_awal} />}
                                />
                            </dl>
                        </CardContent>
                    </Card>

                    <Card className="border-border shadow-xs">
                        <CardHeader className="pb-3">
                            <CardTitle className="text-base font-semibold">
                                Barang & Keputusan Awal
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <dl>
                                <Line
                                    label="Barang Rusak Diterima"
                                    value={`${item.barang_rusak?.kode || ""} ${item.barang_rusak?.nama || item.barang?.nama || "—"}`}
                                />
                                <Line
                                    label="Barang Pengganti Diserahkan"
                                    value={item.barang_pengganti?.nama}
                                />
                                <Line
                                    label="Jumlah Unit Keluar"
                                    value={`${item.jumlah} unit`}
                                />
                                <Line
                                    label="Uraian Kerusakan Fisik"
                                    value={item.uraian_kerusakan}
                                />
                                <Line
                                    label="Teknisi Ditugaskan"
                                    value={item.work_order?.nama_teknisi}
                                />
                            </dl>
                            {item.work_order && (
                                <div className="mt-5 pt-3 border-t border-border">
                                    <Button
                                        asChild
                                        variant="secondary"
                                        size="sm"
                                        className="h-auto max-w-full whitespace-normal py-1.5 text-left"
                                    >
                                        <Link
                                            href={`${urls.wo}/${item.work_order.id}`}
                                        >
                                            <ClipboardCheck className="size-4 mr-1.5" />
                                            <span className="min-w-0 wrap-anywhere">
                                                Buka Work Order{" "}
                                                {item.work_order.nomor_wo || ""}
                                            </span>
                                        </Link>
                                    </Button>
                                </div>
                            )}
                        </CardContent>
                    </Card>
                </div>

                <Card className="h-fit border-border shadow-xs">
                    <CardHeader className="pb-3">
                        <CardTitle className="text-base font-semibold">
                            Bukti Fisik (Foto Before)
                        </CardTitle>
                        <CardDescription>
                            Dokumentasi visual saat barang diterima dari
                            lapangan
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        {item.foto_before_url ? (
                            <a
                                href={item.foto_before_url}
                                target="_blank"
                                rel="noopener noreferrer"
                                className="group block"
                            >
                                <img
                                    src={item.foto_before_url}
                                    alt="Kondisi barang sebelum perbaikan"
                                    className="max-h-96 w-full rounded-lg border border-border object-contain bg-muted/20"
                                />
                                <span className="mt-2.5 inline-flex items-center gap-1 text-xs font-medium text-foreground hover:underline">
                                    Buka foto ukuran penuh{" "}
                                    <ExternalLink className="size-3.5" />
                                </span>
                            </a>
                        ) : (
                            <p className="text-xs text-muted-foreground py-4 text-center">
                                Foto kondisi sebelum perbaikan tidak tersedia.
                            </p>
                        )}
                    </CardContent>
                </Card>
            </div>
            </div>

            {/* DIALOG KONFIRMASI REVERSAL / PEMBATALAN */}
            <Dialog open={reverseOpen} onOpenChange={setReverseOpen}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2 text-rose-600 dark:text-rose-400">
                            <AlertTriangle className="size-5" />
                            Batalkan Transaksi Penukaran?
                        </DialogTitle>
                        <DialogDescription>
                            Tindakan ini akan mengembalikan stok barang pengganti ke status Ready dan membatalkan mutasi barang rusak secara atomik.
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={handleReverse} className="space-y-4 py-2">
                        <div className="rounded-lg bg-amber-500/10 border border-amber-500/20 p-3 text-xs text-amber-800 dark:text-amber-300 space-y-1">
                            <p className="font-semibold">Dampak Pembatalan Stok:</p>
                            <ul className="list-disc pl-4 space-y-0.5">
                                <li>Barang Pengganti ({item.barang_pengganti?.nama || "Unit"}): Stok Ready bertambah +{item.jumlah} unit.</li>
                                <li>Barang Rusak ({item.barang_rusak?.nama || "Unit"}): Stok {item.status_awal === "repair" ? "Repair" : "Scrap"} berkurang -{item.jumlah} unit.</li>
                                {item.work_order && <li>Work Order terkait ({item.work_order.nomor_wo}) akan otomatis ditutup/dibatalkan.</li>}
                            </ul>
                        </div>

                        <Field label="Alasan Pembatalan / Koreksi" error={reverseForm.errors.alasan} required>
                            <Textarea
                                placeholder="Jelaskan alasan pembatalan transaksi ini (misal: salah input jumlah unit / barang tertukar)..."
                                value={reverseForm.data.alasan}
                                onChange={(e) => reverseForm.setData("alasan", e.target.value)}
                                rows={3}
                                required
                            />
                        </Field>

                        <DialogFooter className="pt-2">
                            <Button type="button" variant="outline" onClick={() => setReverseOpen(false)}>
                                Batal
                            </Button>
                            <Button type="submit" variant="destructive" disabled={reverseForm.processing}>
                                {reverseForm.processing ? "Memproses..." : "Ya, Batalkan Transaksi"}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </Workspace>
    );
}
