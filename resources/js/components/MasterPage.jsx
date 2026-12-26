import React, { useEffect, useState, useRef } from "react";
import { Link, router, useForm, usePage } from "@inertiajs/react";
import { QRCodeSVG } from "qrcode.react";
import { notify } from "@/components/Notifications";
import {
    Boxes,
    FileSpreadsheet,
    Info,
    MoreHorizontal,
    Package,
    Pencil,
    Plus,
    Printer,
    QrCode,
    Trash2,
} from "lucide-react";
import {
    Badge,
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
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
    Field,
    Input,
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
    Textarea,
} from "./ui";
import {
    Empty,
    fmtNumber,
    Pagination,
    rows,
    SearchBox,
    urls,
    Workspace,
} from "./Workspace";

const config = {
    barang: {
        title: "Master Barang",
        desc: "Kelola katalog aset dan ketersediaan stok peralatan siap pakai.",
        endpoint: urls.barang,
        key: "barang",
        columns: [
            ["kode_barang", "Kode Barang"],
            ["nama_barang", "Nama Barang"],
            ["kategori", "Kategori"],
            ["stok_ready", "Stok Ready"],
            ["min_stok", "Batas Min"],
            ["satuan", "Satuan"],
        ],
        fields: [
            ["kode_barang", "Kode Barang", "text", true],
            ["nama_barang", "Nama Barang", "text", true],
            ["kategori", "Kategori", "text"],
            ["spesifikasi", "Spesifikasi Teknis", "textarea"],
            ["satuan", "Satuan Unit", "text", true],
            ["stok_ready", "Stok Ready Awal", "number", true],
            ["min_stok", "Batas Minimum Stok (Peringatan)", "number"],
        ],
        defaults: {
            kode_barang: "",
            nama_barang: "",
            kategori: "",
            spesifikasi: "",
            satuan: "unit",
            stok_ready: 0,
            min_stok: 0,
            aktif: true,
        },
    },
    pic: {
        title: "PIC Lapangan",
        desc: "Data penanggung jawab lapangan yang berwenang menukar barang.",
        endpoint: urls.pic,
        key: "pic",
        columns: [
            ["nama", "Nama PIC"],
            ["nomor_identitas", "Nomor Pekerja / NIK"],
            ["departemen", "Departemen"],
            ["lokasi", "Lokasi Penempatan"],
        ],
        fields: [
            ["nama", "Nama PIC", "text", true],
            ["nomor_identitas", "Nomor Pekerja / NIK", "text"],
            ["departemen", "Departemen", "text"],
            ["lokasi", "Lokasi Kerja", "text"],
        ],
        defaults: {
            nama: "",
            nomor_identitas: "",
            departemen: "",
            lokasi: "",
            aktif: true,
        },
    },
    teknisi: {
        title: "Teknisi Maintenance",
        desc: "Data teknisi internal penerima penugasan work order perbaikan.",
        endpoint: urls.teknisi,
        key: "teknisi",
        columns: [
            ["nama", "Nama Teknisi"],
            ["keahlian", "Keahlian / Spesialisasi"],
            ["kontak", "Kontak Internal"],
        ],
        fields: [
            ["nama", "Nama Teknisi", "text", true],
            ["keahlian", "Keahlian / Spesialisasi", "text"],
            ["kontak", "Kontak Internal", "text"],
        ],
        defaults: {
            nama: "",
            keahlian: "",
            kontak: "",
            aktif: true,
        },
    },
};

/** Mencetak label 50 × 30 mm berisi QR kode barang. */
function printLabel(item) {
    const qr = document.querySelector("#printable-barcode-sticker svg");
    const win = window.open("", "", "width=500,height=400");
    if (!qr || !win) {
        win?.close();
        notify(
            "error",
            "Jendela cetak diblokir browser. Izinkan pop-up untuk situs ini, lalu coba lagi.",
        );
        return;
    }

    const { document: doc } = win;
    const add = (parent, tag, text = "", className = "") => {
        const element = doc.createElement(tag);
        element.textContent = text;
        element.className = className;
        parent.appendChild(element);
        return element;
    };

    doc.title = `Label ${item.kode_barang}`;
    add(
        doc.head,
        "style",
        `@page { size: 50mm 30mm; margin: 0; }
        * { box-sizing: border-box; margin: 0; }
        body { width: 50mm; height: 30mm; padding: 2mm; display: flex; align-items: center; gap: 2mm; font-family: sans-serif; color: #000; }
        svg { width: 24mm; height: 24mm; flex-shrink: 0; }
        div { min-width: 0; overflow-wrap: anywhere; }
        p { font-size: 6pt; line-height: 1.25; }
        .kode { font: bold 9pt monospace; margin: 1mm 0; }
        .nama { font-weight: bold; max-height: 3.75em; overflow: hidden; }`,
    );
    doc.body.appendChild(doc.importNode(qr, true));
    const info = add(doc.body, "div");
    add(info, "p", "PT Besmindo Materi Sewatama");
    add(info, "p", item.kode_barang, "kode");
    add(info, "p", item.nama_barang, "nama");
    add(info, "p", `Rak: ${item.lokasi_rak || "Utama"}`);

    win.focus();
    win.print();
    win.close();
}

function MasterDialog({ kind, item, open, onOpenChange }) {
    const cfg = config[kind];
    const { data, setData, post, put, transform, processing, errors, reset, clearErrors } =
        useForm(cfg.defaults);

    useEffect(() => {
        if (open) {
            clearErrors();
            setData(
                item
                    ? Object.fromEntries(
                          Object.keys(cfg.defaults).map((key) => [
                              key,
                              item[key] ?? cfg.defaults[key],
                          ]),
                      )
                    : { ...cfg.defaults },
            );
        } else {
            reset();
        }
    }, [item, open]);

    const submit = (e) => {
        e.preventDefault();
        const options = {
            onSuccess: () => onOpenChange(false),
            preserveScroll: true,
        };

        if (item) {
            // Stok hanya diubah lewat Penyesuaian Stok agar perubahannya tercatat.
            transform(({ stok_ready, ...rest }) => rest);
            put(`${cfg.endpoint}/${item.id}`, options);
        } else {
            transform((values) => values);
            post(cfg.endpoint, options);
        }
    };

    if (kind === "barang") {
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
                                label="Spesifikasi Teknis / Lokasi Rak"
                                error={errors.spesifikasi}
                                hint="Rincian dimensi, toleransi tekanan, letak rak gudang, atau catatan tambahan"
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

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>
                        {item ? "Ubah" : "Tambah"} {cfg.title}
                    </DialogTitle>
                    <DialogDescription>
                        Lengkapi informasi formulir di bawah untuk memperbarui
                        data master.
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={submit} className="space-y-4 pt-2">
                    {cfg.fields.map(([key, label, type, required]) => (
                        <Field
                            key={key}
                            label={label}
                            error={errors[key]}
                            required={required}
                        >
                            {type === "textarea" ? (
                                <Textarea
                                    value={data[key] ?? ""}
                                    onChange={(e) =>
                                        setData(key, e.target.value)
                                    }
                                    placeholder={`Masukkan ${label.toLowerCase()}...`}
                                />
                            ) : (
                                <Input
                                    type={type}
                                    min={type === "number" ? 0 : undefined}
                                    required={!!required}
                                    value={data[key] ?? ""}
                                    onChange={(e) =>
                                        setData(key, type === "number" && e.target.value !== "" ? Number(e.target.value) : e.target.value)
                                    }
                                    placeholder={`Masukkan ${label.toLowerCase()}...`}
                                />
                            )}
                        </Field>
                    ))}

                    <div className="flex items-center justify-between rounded-lg border border-border bg-muted/20 p-3">
                        <label
                            htmlFor="aktif"
                            className="text-sm font-medium text-foreground select-none cursor-pointer"
                        >
                            Status Data Aktif
                        </label>
                        <input
                            id="aktif"
                            type="checkbox"
                            checked={!!data.aktif}
                            onChange={(e) => setData("aktif", e.target.checked)}
                            className="size-4 rounded border-input text-primary focus:ring-ring cursor-pointer"
                        />
                    </div>
                    {errors.aktif && (
                        <p className="text-xs text-destructive">
                            {errors.aktif}
                        </p>
                    )}

                    <DialogFooter className="pt-4">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => onOpenChange(false)}
                        >
                            Batal
                        </Button>
                        <Button type="submit" disabled={processing}>
                            {processing ? "Menyimpan..." : "Simpan Data"}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function MasterPage({
    kind,
    data,
    filters = {},
    canManage = true,
}) {
    const cfg = config[kind];
    const initialSearch =
        filters?.search ?? usePage().props.filters?.search ?? "";
    const [search, setSearch] = useState(initialSearch);
    const [edit, setEdit] = useState(null);
    const [open, setOpen] = useState(false);
    const [deleting, setDeleting] = useState(null);
    const [barcodeItem, setBarcodeItem] = useState(null);
    const records = rows(data);
    const isMounted = React.useRef(false);

    useEffect(() => {
        if (!isMounted.current) {
            isMounted.current = true;
            return;
        }

        const timer = setTimeout(() => {
            router.get(
                cfg.endpoint,
                search ? { search: search.trim() } : {},
                {
                    preserveState: true,
                    preserveScroll: true,
                    replace: true,
                }
            );
        }, 300);

        return () => clearTimeout(timer);
    }, [search]);

    const remove = () => {
        if (!deleting) return;
        router.delete(`${cfg.endpoint}/${deleting.id}`, {
            preserveScroll: true,
            onSuccess: () => setDeleting(null),
        });
    };

    return (
        <Workspace
            title={cfg.title}
            description={cfg.desc}
            breadcrumbs={[{ label: "Data Master" }, { label: cfg.title }]}
            autoReload={!open && !deleting}
            actions={
                <div className="flex items-center gap-2">
                    {kind === "barang" && canManage && (
                        <Button asChild variant="outline" size="sm">
                            <a href="/admin/barang/export" download>
                                <FileSpreadsheet className="size-4 mr-1.5" />
                                Ekspor Excel
                            </a>
                        </Button>
                    )}
                    {canManage && (
                        <Button
                            size="sm"
                            onClick={() => {
                                setEdit(null);
                                setOpen(true);
                            }}
                        >
                            <Plus className="size-4" />
                            Tambah{" "}
                            {kind === "barang"
                                ? "Barang"
                                : kind === "pic"
                                  ? "PIC"
                                  : "Teknisi"}
                        </Button>
                    )}
                </div>
            }
        >
            <Card className="border-border shadow-xs">
                {/* Table Header Filter Toolbar */}
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between p-4 border-b border-border">
                    <div>
                        <p className="text-sm font-semibold text-foreground">
                            Katalog {cfg.title}
                        </p>
                        <p className="text-xs text-muted-foreground">
                            {fmtNumber(data?.total ?? records.length)} data
                            terdaftar
                        </p>
                    </div>
                    <SearchBox
                        value={search}
                        onChange={setSearch}
                        placeholder={`Cari ${kind}...`}
                    />
                </div>

                {/* Table Content */}
                <CardContent className="p-0">
                    {records.length ? (
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    {cfg.columns.map(([key, title]) => (
                                        <TableHead key={key}>{title}</TableHead>
                                    ))}
                                    <TableHead>Status</TableHead>
                                    {canManage && (
                                        <TableHead className="w-28 text-right">
                                            Aksi
                                        </TableHead>
                                    )}
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {records.map((item) => (
                                    <TableRow key={item.id}>
                                        {cfg.columns.map(([key]) => (
                                            <TableCell
                                                key={key}
                                                className={
                                                    key === "nama" ||
                                                    key === "kode_barang" ||
                                                    key === "nama_barang"
                                                        ? "font-medium text-foreground"
                                                        : ""
                                                }
                                            >
                                                {key === "stok_ready" ? (
                                                    <div className="flex items-center gap-1.5">
                                                        <span className="font-bold">{fmtNumber(item[key])}</span>
                                                        {kind === "barang" && item.stok_ready <= (item.min_stok || 0) && (
                                                            <span className="text-[10px] font-bold px-1.5 py-0.2 rounded bg-rose-500/10 text-rose-600 dark:text-rose-400 border border-rose-500/20">
                                                                Kritis
                                                            </span>
                                                        )}
                                                    </div>
                                                ) : key === "min_stok" ? (
                                                    <span className="font-mono text-xs text-muted-foreground">{item.min_stok ?? 0}</span>
                                                ) : (
                                                    item[key] ?? "—"
                                                )}
                                            </TableCell>
                                        ))}
                                        <TableCell>
                                            <Badge
                                                variant={
                                                    item.aktif
                                                        ? "success"
                                                        : "outline"
                                                }
                                            >
                                                {item.aktif
                                                    ? "Aktif"
                                                    : "Nonaktif"}
                                            </Badge>
                                        </TableCell>
                                        {canManage && (
                                            <TableCell className="text-right">
                                                <div className="flex items-center justify-end gap-1">
                                                    <Button
                                                        variant="ghost"
                                                        size="sm"
                                                        className="h-8 gap-1 px-2 text-xs text-muted-foreground hover:text-foreground"
                                                        onClick={() => {
                                                            setEdit(item);
                                                            setOpen(true);
                                                        }}
                                                        title="Ubah data"
                                                    >
                                                        <Pencil className="size-3.5" />
                                                        <span className="hidden sm:inline">Ubah</span>
                                                    </Button>
                                                    <DropdownMenu>
                                                        <DropdownMenuTrigger
                                                            asChild
                                                        >
                                                            <Button
                                                                variant="ghost"
                                                                size="icon"
                                                                className="size-8 p-0"
                                                            >
                                                                <MoreHorizontal className="size-4" />
                                                                <span className="sr-only">
                                                                    Menu aksi
                                                                </span>
                                                            </Button>
                                                        </DropdownMenuTrigger>
                                                    <DropdownMenuContent align="end">
                                                        {kind === "barang" && (
                                                            <DropdownMenuItem
                                                                onClick={() => setBarcodeItem(item)}
                                                                className="cursor-pointer"
                                                            >
                                                                <QrCode className="mr-2 size-4 text-muted-foreground" />
                                                                <span>Cetak Label QR</span>
                                                            </DropdownMenuItem>
                                                        )}
                                                        <DropdownMenuItem
                                                            onClick={() => {
                                                                setEdit(item);
                                                                setOpen(true);
                                                            }}
                                                            className="cursor-pointer"
                                                        >
                                                            <Pencil className="mr-2 size-4 text-muted-foreground" />
                                                            <span>
                                                                Ubah data
                                                            </span>
                                                        </DropdownMenuItem>
                                                        <DropdownMenuSeparator />
                                                        <DropdownMenuItem
                                                            onClick={() =>
                                                                setDeleting(
                                                                    item,
                                                                )
                                                            }
                                                            className="cursor-pointer text-destructive focus:bg-destructive/10 focus:text-destructive"
                                                        >
                                                            <Trash2 className="mr-2 size-4" />
                                                            <span>
                                                                Nonaktifkan
                                                            </span>
                                                        </DropdownMenuItem>
                                                    </DropdownMenuContent>
                                                </DropdownMenu>
                                            </div>
                                        </TableCell>
                                        )}
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    ) : (
                        <Empty
                            label={
                                search
                                    ? "Tidak ada hasil pencarian yang cocok."
                                    : "Belum ada data master. Klik tombol tambah untuk memulai."
                            }
                        />
                    )}
                </CardContent>

                {/* Pagination */}
                <Pagination data={data} />
            </Card>

            {/* Edit / Create Dialog */}
            <MasterDialog
                kind={kind}
                item={edit}
                open={open}
                onOpenChange={setOpen}
            />

            {/* Confirm Deactivate Dialog */}
            <Dialog
                open={!!deleting}
                onOpenChange={(value) => !value && setDeleting(null)}
            >
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>Nonaktifkan Data?</DialogTitle>
                        <DialogDescription className="leading-relaxed">
                            Data{" "}
                            <strong>
                                {deleting?.nama || deleting?.nama_barang}
                            </strong>{" "}
                            akan dinonaktifkan. Data ini tidak akan muncul pada
                            pilihan transaksi baru, namun riwayat penukaran dan
                            work order terdahulu akan tetap aman tersimpan.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter className="pt-2">
                        <Button
                            variant="outline"
                            onClick={() => setDeleting(null)}
                        >
                            Batal
                        </Button>
                        <Button variant="destructive" onClick={remove}>
                            Ya, Nonaktifkan
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            {/* Cetak Label QR Dialog */}
            <Dialog open={!!barcodeItem} onOpenChange={(val) => !val && setBarcodeItem(null)}>
                <DialogContent className="sm:max-w-sm">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2">
                            <QrCode className="size-5 text-primary" />
                            Cetak Label QR
                        </DialogTitle>
                        <DialogDescription>
                            Label fisik standar untuk ditempelkan pada fisik barang atau rak gudang.
                        </DialogDescription>
                    </DialogHeader>

                    {barcodeItem && (
                        <div className="py-2 space-y-4">
                            {/* Sticker Preview Frame */}
                            <div
                                id="printable-barcode-sticker"
                                className="mx-auto w-[280px] rounded-lg border-2 border-dashed border-slate-300 dark:border-slate-700 bg-white text-slate-900 p-4 shadow-sm text-center select-none"
                            >
                                <p className="text-[10px] font-extrabold uppercase tracking-widest text-slate-800">
                                    PT Besmindo Materi Sewatama
                                </p>
                                <p className="text-[8px] text-slate-500 uppercase tracking-wider mb-2">
                                    Oilfield Equipment Management
                                </p>

                                <div className="my-2 flex justify-center bg-white">
                                    <QRCodeSVG
                                        value={barcodeItem.kode_barang}
                                        size={112}
                                        level="M"
                                        marginSize={2}
                                    />
                                </div>

                                <p className="font-mono text-sm font-extrabold tracking-widest text-slate-950 mt-1">
                                    {barcodeItem.kode_barang}
                                </p>

                                <div className="border-t border-slate-200 mt-2 pt-1.5 text-left">
                                    <p className="text-[11px] font-bold text-slate-950 truncate">
                                        {barcodeItem.nama_barang}
                                    </p>
                                    <div className="flex justify-between text-[9px] text-slate-600 mt-0.5">
                                        <span>Kat: {barcodeItem.kategori || "General"}</span>
                                        <span className="font-semibold">Rak: {barcodeItem.lokasi_rak || "Utama"}</span>
                                    </div>
                                </div>
                            </div>

                            <p className="text-center text-[11px] text-muted-foreground">
                                Format stiker label: 50mm × 30mm (Thermal Label Printer)
                            </p>
                        </div>
                    )}

                    <DialogFooter className="pt-2">
                        <Button variant="outline" onClick={() => setBarcodeItem(null)}>
                            Tutup
                        </Button>
                        <Button
                            onClick={() => printLabel(barcodeItem)}
                        >
                            <Printer className="size-4 mr-1.5" />
                            Cetak Stiker Sekarang
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </Workspace>
    );
}
