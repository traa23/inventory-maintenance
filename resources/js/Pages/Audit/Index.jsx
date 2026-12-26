import React, { useEffect, useState } from "react";
import { router } from "@inertiajs/react";
import {
    Badge,
    Card,
    CardContent,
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
import { fmtDate, fmtNumber, rows } from "@/lib/format";

export default function AuditIndex({ activities = [], filters = {} }) {
    const [search, setSearch] = useState(filters.search || "");

    useEffect(() => {
        const timer = setTimeout(() => {
            if (search !== (filters.search || "")) {
                router.get("/admin/audit", search ? { search } : {}, {
                    preserveState: true,
                    replace: true,
                });
            }
        }, 350);

        return () => clearTimeout(timer);
    }, [search, filters.search]);

    const records = rows(activities);

    return (
        <Workspace
            title="Audit Trail"
            description="Jejak rekam aktivitas sistem, mutasi stok, dan pembaharuan transaksi untuk akuntabilitas operasional."
            breadcrumbs={[{ label: "Keamanan & Pengaturan" }, { label: "Audit Trail" }]}
        >
            <Card className="border-border shadow-xs">
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between p-4 border-b border-border">
                    <div>
                        <p className="text-sm font-semibold text-foreground">
                            Riwayat Aktivitas Pengguna
                        </p>
                        <p className="text-xs text-muted-foreground">
                            {fmtNumber(activities?.total ?? records.length)} log
                            aktivitas tercatat
                        </p>
                    </div>
                    <SearchBox
                        value={search}
                        onChange={setSearch}
                        placeholder="Cari aktivitas / pengguna..."
                    />
                </div>

                <CardContent className="p-0">
                    {records.length ? (
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Waktu Kejadian</TableHead>
                                    <TableHead>Aktor / Pengguna</TableHead>
                                    <TableHead>Jenis Aksi</TableHead>
                                    <TableHead>Objek / Entitas</TableHead>
                                    <TableHead>Detail Perubahan</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {records.map((item, index) => (
                                    <TableRow key={item.id ?? index}>
                                        <TableCell className="whitespace-nowrap text-xs text-muted-foreground">
                                            {item.created_at_human ||
                                                fmtDate(item.created_at)}
                                        </TableCell>
                                        <TableCell className="font-medium text-foreground">
                                            {item.user?.name ||
                                                item.actor?.name ||
                                                "Sistem"}
                                        </TableCell>
                                        <TableCell>
                                            <Badge
                                                variant="outline"
                                                className="text-[11px] font-normal"
                                            >
                                                {item.action_label ||
                                                    item.action ||
                                                    item.aksi ||
                                                    "Aktivitas"}
                                            </Badge>
                                        </TableCell>
                                        <TableCell>
                                            <span className="font-medium text-foreground">
                                                {item.subject_label ||
                                                    item.subject_type_label ||
                                                    item.model ||
                                                    "—"}
                                            </span>
                                            {(item.subject_id ||
                                                item.model_id) && (
                                                <span className="ml-1 text-xs text-muted-foreground font-mono">
                                                    #
                                                    {item.subject_id ||
                                                        item.model_id}
                                                </span>
                                            )}
                                        </TableCell>
                                        <TableCell className="max-w-lg text-xs text-muted-foreground leading-relaxed">
                                            {item.perubahan_ringkasan ||
                                                item.description ||
                                                "—"}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    ) : (
                        <Empty
                            label={
                                search
                                    ? "Tidak ada aktivitas yang cocok dengan kata kunci pencarian."
                                    : "Belum ada log aktivitas tercatat."
                            }
                        />
                    )}
                </CardContent>

                <Pagination data={activities} />
            </Card>
        </Workspace>
    );
}
