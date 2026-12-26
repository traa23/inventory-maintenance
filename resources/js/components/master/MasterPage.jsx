import React, { useState } from "react";
import { Link, router } from "@inertiajs/react";
import {
    FileSpreadsheet,
    FileUp,
    History,
    MoreHorizontal,
    Pencil,
    Plus,
    QrCode,
    Trash2,
} from "lucide-react";
import {
    AppSelect,
    Badge,
    Button,
    Card,
    CardContent,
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
import { SearchBox } from "@/components/shared/SearchBox";
import { useListFilters, withFilters } from "@/hooks/use-list-filters";
import { fmtNumber, rows } from "@/lib/format";
import { BarangDialog } from "./BarangDialog";
import { config } from "./config";
import { MasterDialog } from "./MasterDialog";
import { QrLabelDialog } from "./QrLabelDialog";

export function MasterPage({
    kind,
    data,
    filters = {},
    canManage = true,
}) {
    const cfg = config[kind];
    const FormDialog = kind === "barang" ? BarangDialog : MasterDialog;
    const [filter, setFilter] = useListFilters(cfg.endpoint, {
        search: filters?.search ?? "",
        status: filters?.status ?? "",
    });
    const [edit, setEdit] = useState(null);
    const [open, setOpen] = useState(false);
    const [deleting, setDeleting] = useState(null);
    const [barcodeItem, setBarcodeItem] = useState(null);
    const records = rows(data);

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
                <div className="flex flex-wrap items-center gap-2">
                    {kind === "barang" && canManage && (
                        <Button asChild variant="outline" size="sm">
                            <Link href={`${cfg.endpoint}/import`}>
                                <FileUp className="size-4" />
                                Impor Excel
                            </Link>
                        </Button>
                    )}
                    {kind === "barang" && canManage && (
                        <Button asChild variant="outline" size="sm">
                            <a href={withFilters("/admin/barang/export", filter)} download>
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
                    <div className="flex flex-wrap items-center gap-2">
                        <div className="w-full sm:w-40">
                            <AppSelect
                                value={filter.status || "semua"}
                                onValueChange={(status) =>
                                    setFilter({ status: status === "semua" ? "" : status })
                                }
                                options={[
                                    { value: "semua", label: "Semua Status" },
                                    { value: "aktif", label: "Aktif" },
                                    { value: "nonaktif", label: "Nonaktif" },
                                    ...(cfg.extraStatuses ?? []),
                                ]}
                            />
                        </div>
                        <SearchBox
                            value={filter.search}
                            onChange={(search) => setFilter({ search })}
                            placeholder={cfg.searchPlaceholder}
                        />
                    </div>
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
                                                ) : key === "kode_barang" ? (
                                                    <>
                                                        {item.kode_barang}
                                                        {item.part_number && (
                                                            <p className="text-xs font-normal text-muted-foreground">
                                                                PN: {item.part_number}
                                                            </p>
                                                        )}
                                                    </>
                                                ) : key === "nama_barang" ? (
                                                    <Link
                                                        href={`${cfg.endpoint}/${item.id}/kartu-stok`}
                                                        className="hover:underline"
                                                        title="Lihat kartu stok"
                                                    >
                                                        {item.nama_barang}
                                                    </Link>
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
                                                            <DropdownMenuItem asChild className="cursor-pointer">
                                                                <Link href={`${cfg.endpoint}/${item.id}/kartu-stok`}>
                                                                    <History className="mr-2 size-4 text-muted-foreground" />
                                                                    <span>Kartu Stok</span>
                                                                </Link>
                                                            </DropdownMenuItem>
                                                        )}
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
                                                        {item.aktif && (
                                                            <>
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
                                                            </>
                                                        )}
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
                                Object.values(filter).some(Boolean)
                                    ? "Tidak ada data yang cocok dengan pencarian atau status ini."
                                    : "Belum ada data master. Klik tombol tambah untuk memulai."
                            }
                        />
                    )}
                </CardContent>

                {/* Pagination */}
                <Pagination data={data} />
            </Card>

            {/* Edit / Create Dialog */}
            <FormDialog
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

            <QrLabelDialog item={barcodeItem} onClose={() => setBarcodeItem(null)} />
        </Workspace>
    );
}
