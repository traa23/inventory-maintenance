import React, { useRef } from "react";
import { Link, useForm } from "@inertiajs/react";
import { ArrowLeft, Plus, Trash2 } from "lucide-react";
import {
    Button,
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
    Field,
    Input,
    SearchableSelect,
    Textarea,
} from "@/components/ui";
import { Workspace } from "@/components/layout/Workspace";
import { barangOptions } from "@/lib/barang";
import { fmtNumber, today } from "@/lib/format";
import { urls } from "@/lib/urls";

const MAX_ITEMS = 50;

export default function StockInCreate({ barang = [] }) {
    const nextKey = useRef(1);
    const { data, setData, post, processing, errors, clearErrors } = useForm({
        tanggal_masuk: today(),
        pemasok: "",
        nomor_dokumen: "",
        keterangan: "",
        items: [{ key: 0, master_barang_id: "", jumlah: "" }],
    });
    const options = barangOptions(barang);

    const setItem = (key, changes) =>
        setData("items", data.items.map((item) => (item.key === key ? { ...item, ...changes } : item)));

    const removeItem = (key) => {
        clearErrors();
        setData("items", data.items.filter((item) => item.key !== key));
    };

    const submit = (e) => {
        e.preventDefault();
        post(urls.stockIn, { preserveScroll: true });
    };

    return (
        <Workspace
            title="Catat Barang Masuk"
            description="Satu kedatangan bisa berisi beberapa barang. Stok ready bertambah setelah disimpan."
            breadcrumbs={[{ label: "Barang Masuk", href: urls.stockIn }, { label: "Catat Baru" }]}
            autoReload={false}
            actions={
                <Button asChild variant="outline" size="sm">
                    <Link href={urls.stockIn}>
                        <ArrowLeft className="size-4" />
                        Kembali
                    </Link>
                </Button>
            }
        >
            <form onSubmit={submit} className="max-w-4xl space-y-6">
                <Card className="border-border shadow-xs">
                    <CardHeader className="pb-3">
                        <CardTitle className="text-base font-semibold">01 · Data Kedatangan</CardTitle>
                        <CardDescription>Isi sesuai surat jalan atau nota pembelian</CardDescription>
                    </CardHeader>
                    <CardContent className="grid grid-cols-1 gap-5 sm:grid-cols-3">
                        <Field label="Tanggal Masuk" error={errors.tanggal_masuk} required>
                            <Input
                                type="date"
                                value={data.tanggal_masuk}
                                max={today()}
                                onChange={(e) => setData("tanggal_masuk", e.target.value)}
                                required
                            />
                        </Field>
                        <Field label="Pemasok" error={errors.pemasok}>
                            <Input
                                value={data.pemasok}
                                onChange={(e) => setData("pemasok", e.target.value)}
                                placeholder="Nama toko atau vendor"
                                maxLength={150}
                            />
                        </Field>
                        <Field label="Nomor Dokumen" error={errors.nomor_dokumen}>
                            <Input
                                value={data.nomor_dokumen}
                                onChange={(e) => setData("nomor_dokumen", e.target.value)}
                                placeholder="Nomor surat jalan / PO"
                                maxLength={100}
                            />
                        </Field>
                    </CardContent>
                </Card>

                <Card className="border-border shadow-xs">
                    <CardHeader className="pb-3">
                        <CardTitle className="text-base font-semibold">02 · Barang yang Datang</CardTitle>
                        <CardDescription>
                            Barang yang belum terdaftar ditambahkan dulu di Master Barang dengan stok awal 0
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        {data.items.map((item, index) => {
                            const selected = barang.find((b) => b.id === item.master_barang_id);

                            return (
                                <div
                                    key={item.key}
                                    className="grid grid-cols-[minmax(0,1fr)_auto] items-start gap-3 rounded-lg border border-border p-3 sm:grid-cols-[minmax(0,1fr)_9rem_auto]"
                                >
                                    <div className="col-span-2 sm:col-span-1">
                                        <Field
                                            label={`Barang ${index + 1}`}
                                            error={errors[`items.${index}.master_barang_id`]}
                                            required
                                        >
                                            <SearchableSelect
                                                value={item.master_barang_id}
                                                onValueChange={(id) => setItem(item.key, { master_barang_id: id })}
                                                options={options}
                                                placeholder="Pilih barang..."
                                                searchPlaceholder="Ketik kode, nama, atau part number..."
                                            />
                                        </Field>
                                    </div>
                                    <Field
                                        label={`Jumlah${selected ? ` (${selected.satuan})` : ""}`}
                                        error={errors[`items.${index}.jumlah`]}
                                        required
                                        hint={
                                            selected && Number(item.jumlah) > 0
                                                ? `Stok: ${fmtNumber(selected.stok_ready)} → ${fmtNumber(selected.stok_ready + Number(item.jumlah))}`
                                                : undefined
                                        }
                                    >
                                        <Input
                                            type="number"
                                            min={1}
                                            max={1000000}
                                            value={item.jumlah}
                                            onChange={(e) => setItem(item.key, { jumlah: e.target.value })}
                                            className="h-9"
                                            required
                                        />
                                    </Field>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        className="mt-[22px] size-9"
                                        aria-label={`Hapus barang ${index + 1}`}
                                        disabled={data.items.length === 1}
                                        onClick={() => removeItem(item.key)}
                                    >
                                        <Trash2 className="size-4" />
                                    </Button>
                                </div>
                            );
                        })}
                        {errors.items && <p className="text-xs font-medium text-destructive">{errors.items}</p>}
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            disabled={data.items.length >= MAX_ITEMS}
                            onClick={() =>
                                setData("items", [
                                    ...data.items,
                                    { key: nextKey.current++, master_barang_id: "", jumlah: "" },
                                ])
                            }
                        >
                            <Plus className="size-4" />
                            Tambah Baris
                        </Button>
                    </CardContent>
                </Card>

                <Card className="border-border shadow-xs">
                    <CardContent className="pt-6">
                        <Field label="Keterangan" error={errors.keterangan}>
                            <Textarea
                                value={data.keterangan}
                                onChange={(e) => setData("keterangan", e.target.value)}
                                placeholder="Catatan tambahan (opsional)"
                                maxLength={1000}
                            />
                        </Field>
                    </CardContent>
                </Card>

                <Button type="submit" disabled={processing}>
                    {processing ? "Menyimpan..." : "Simpan Barang Masuk"}
                </Button>
            </form>
        </Workspace>
    );
}
