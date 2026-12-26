import React, { useState } from "react";
import { Link, useForm } from "@inertiajs/react";
import { ArrowLeft, Download, FileUp } from "lucide-react";
import {
    Badge,
    Button,
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from "@/components/ui";
import { Workspace } from "@/components/layout/Workspace";
import { fmtNumber } from "@/lib/format";
import { urls } from "@/lib/urls";

const URL = `${urls.barang}/import`;
const FIRST_ROWS = 100;

/** Urutan tampil: yang perlu diperbaiki dulu, yang tidak berubah paling akhir. */
const STATUSES = {
    salah: { label: "Perlu diperbaiki", variant: "destructive" },
    baru: { label: "Barang baru", variant: "success" },
    ubah: { label: "Diperbarui", variant: "info" },
    tetap: { label: "Tidak berubah", variant: "secondary" },
};

export default function BarangImport({ preview }) {
    return (
        <Workspace
            title="Impor Barang dari Excel"
            description="Tambah atau perbarui banyak barang sekaligus. Datanya diperiksa dulu sebelum disimpan."
            breadcrumbs={[{ label: "Master Barang", href: urls.barang }, { label: "Impor Excel" }]}
            autoReload={false}
            actions={
                <Button asChild variant="outline" size="sm">
                    <Link href={urls.barang}>
                        <ArrowLeft className="size-4" />
                        Kembali
                    </Link>
                </Button>
            }
        >
            {preview ? <Preview key={preview.fingerprint} preview={preview} /> : <Upload />}
        </Workspace>
    );
}

function Upload() {
    const { setData, data, post, processing, progress, errors } = useForm({ file: null });

    /** Isian dikosongkan lagi supaya file yang sama bisa dipilih ulang setelah diperbaiki di Excel. */
    const pick = (e) => {
        const [file] = e.target.files;
        e.target.value = "";
        if (file) setData("file", file);
    };

    const submit = (e) => {
        e.preventDefault();
        post(URL);
    };

    return (
        <div className="grid grid-cols-1 items-start gap-6 lg:grid-cols-2">
            <Card className="border-border shadow-xs">
                <CardHeader className="pb-3">
                    <CardTitle className="text-base font-semibold">01 · Siapkan File</CardTitle>
                    <CardDescription>Pakai salah satu file ini supaya judul kolomnya sesuai</CardDescription>
                </CardHeader>
                <CardContent className="space-y-4">
                    <div className="flex flex-wrap gap-2">
                        <Button asChild variant="outline" size="sm">
                            <a href={`${URL}/template?isi=1`} download>
                                <Download className="size-4" />
                                Data Barang Sekarang
                            </a>
                        </Button>
                        <Button asChild variant="outline" size="sm">
                            <a href={`${URL}/template`} download>
                                <Download className="size-4" />
                                Template Kosong
                            </a>
                        </Button>
                    </div>
                    <ul className="list-disc space-y-1.5 pl-4 text-xs leading-relaxed text-muted-foreground">
                        <li>Kode yang sudah ada akan diperbarui. Kode baru akan ditambahkan.</li>
                        <li>Sel yang dikosongkan tidak mengubah data yang sudah ada.</li>
                        <li>
                            Isi <strong className="text-foreground">Stok Fisik</strong> dengan hasil hitung di gudang.
                            Selisihnya tercatat sebagai Penyesuaian Stok.
                        </li>
                    </ul>
                </CardContent>
            </Card>

            <Card className="border-border shadow-xs">
                <CardHeader className="pb-3">
                    <CardTitle className="text-base font-semibold">02 · Unggah File</CardTitle>
                    <CardDescription>File .xlsx, maksimal 5 MB dan 2.000 barang</CardDescription>
                </CardHeader>
                <CardContent>
                    <form onSubmit={submit} className="space-y-4">
                        <label className="flex cursor-pointer flex-col items-center gap-2 rounded-lg border border-dashed border-border p-6 text-center transition-colors focus-within:outline-2 focus-within:outline-ring hover:bg-muted/40">
                            <FileUp className="size-6 text-muted-foreground" />
                            <span className="wrap-anywhere text-sm font-medium text-foreground">
                                {data.file ? data.file.name : "Pilih file Excel"}
                            </span>
                            <input
                                type="file"
                                accept=".xlsx"
                                className="sr-only"
                                onChange={pick}
                            />
                        </label>
                        {errors.file && <p className="text-xs font-medium text-destructive">{errors.file}</p>}
                        <Button type="submit" disabled={!data.file || processing}>
                            {processing ? `Memeriksa${progress ? ` ${progress.percentage}%` : ""}...` : "Periksa File"}
                        </Button>
                    </form>
                </CardContent>
            </Card>
        </div>
    );
}

function Preview({ preview }) {
    const [showAll, setShowAll] = useState(false);
    const { post, delete: destroy, processing, errors } = useForm({ fingerprint: preview.fingerprint });
    const { counts } = preview;
    const total = counts.baru + counts.ubah;
    const order = Object.keys(STATUSES);
    const sorted = [...preview.rows].sort((a, b) => order.indexOf(a.status) - order.indexOf(b.status));
    const visible = showAll ? sorted : sorted.slice(0, FIRST_ROWS);

    const save = () => post(`${URL}/save`, { preserveScroll: true });
    const cancel = () => destroy(URL);

    return (
        <Card className="border-border shadow-xs">
            <div className="flex flex-col gap-4 border-b border-border p-4 lg:flex-row lg:items-center lg:justify-between">
                <div className="min-w-0 space-y-2">
                    <p className="wrap-anywhere text-sm font-semibold text-foreground">{preview.name}</p>
                    <div className="flex flex-wrap gap-2">
                        {order.filter((status) => counts[status]).map((status) => (
                            <Badge key={status} variant={STATUSES[status].variant}>
                                {fmtNumber(counts[status])} {STATUSES[status].label.toLowerCase()}
                            </Badge>
                        ))}
                    </div>
                    <p className="text-xs text-muted-foreground">
                        Belum ada yang disimpan.
                        {counts.salah > 0 &&
                            ` ${fmtNumber(counts.salah)} baris yang perlu diperbaiki akan dilewati. Perbaiki di Excel lalu unggah lagi${total ? ", atau simpan sisanya" : ""}.`}
                    </p>
                    {errors.file && <p className="text-xs font-medium text-destructive">{errors.file}</p>}
                </div>
                <div className="flex shrink-0 flex-wrap gap-2">
                    <Button variant="outline" onClick={cancel} disabled={processing}>
                        Ganti File
                    </Button>
                    <Button onClick={save} disabled={!total || processing}>
                        {total ? `Simpan ${fmtNumber(total)} Barang` : "Tidak Ada yang Disimpan"}
                    </Button>
                </div>
            </div>

            <CardContent className="p-0">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Baris</TableHead>
                            <TableHead>Barang</TableHead>
                            <TableHead>Hasil</TableHead>
                            <TableHead>Rincian</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {visible.map((row) => (
                            <TableRow key={row.baris}>
                                <TableCell className="text-xs text-muted-foreground">{row.baris}</TableCell>
                                <TableCell className="min-w-44">
                                    <p className="font-medium text-foreground">{row.nama || "—"}</p>
                                    <p className="text-xs text-muted-foreground">{row.kode || "Tanpa kode"}</p>
                                </TableCell>
                                <TableCell className="whitespace-nowrap">
                                    <Badge variant={STATUSES[row.status].variant}>{STATUSES[row.status].label}</Badge>
                                </TableCell>
                                <TableCell className="wrap-anywhere min-w-56 text-xs text-foreground">
                                    <Details row={row} />
                                </TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
                {visible.length < sorted.length && (
                    <div className="border-t border-border p-3 text-center">
                        <Button variant="ghost" size="sm" onClick={() => setShowAll(true)}>
                            Tampilkan {fmtNumber(sorted.length - visible.length)} baris lainnya
                        </Button>
                    </div>
                )}
            </CardContent>
        </Card>
    );
}

function Details({ row }) {
    if (row.errors.length) {
        return row.errors.map((error) => (
            <p key={error} className="text-destructive">
                {error}
            </p>
        ));
    }

    if (row.status === "baru") {
        return `Stok awal: ${fmtNumber(row.data.stok_fisik ?? 0)} ${row.data.satuan}`;
    }

    return row.perubahan.length
        ? row.perubahan.map(({ label, lama, baru }) => (
              <p key={label}>
                  {label}: {lama || "kosong"} → <strong>{baru}</strong>
              </p>
          ))
        : "—";
}
