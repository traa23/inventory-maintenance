import React from "react";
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
import { DateRangeFilter } from "@/components/shared/DateRangeFilter";
import { Empty } from "@/components/shared/Empty";
import { Pagination } from "@/components/shared/Pagination";
import { SearchBox } from "@/components/shared/SearchBox";
import { useListFilters } from "@/hooks/use-list-filters";
import { fmtNumber, rows } from "@/lib/format";
import { urls } from "@/lib/urls";

export default function AuditIndex({ activities = [], filters = {} }) {
    const [filter, setFilter] = useListFilters(urls.audit, {
        search: filters.search || "",
        start_date: filters.start_date || "",
        end_date: filters.end_date || "",
    });
    const records = rows(activities);

    return (
        <Workspace
            title="Audit Trail"
            description="Jejak rekam aktivitas sistem, mutasi stok, dan pembaharuan transaksi untuk akuntabilitas operasional."
            breadcrumbs={[{ label: "Keamanan & Pengaturan" }, { label: "Audit Trail" }]}
        >
            <Card className="border-border shadow-xs">
                <div className="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between p-4 border-b border-border">
                    <div>
                        <p className="text-sm font-semibold text-foreground">
                            Riwayat Aktivitas Pengguna
                        </p>
                        <p className="text-xs text-muted-foreground">
                            {fmtNumber(activities?.total ?? records.length)} log
                            aktivitas tercatat
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <DateRangeFilter
                            start={filter.start_date}
                            end={filter.end_date}
                            onChange={setFilter}
                        />
                        <SearchBox
                            value={filter.search}
                            onChange={(search) => setFilter({ search })}
                            placeholder="Cari jenis aksi / pengguna..."
                        />
                    </div>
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
                                {records.map((item) => (
                                    <TableRow key={item.id}>
                                        <TableCell className="whitespace-nowrap text-xs text-muted-foreground">
                                            {item.waktu}
                                        </TableCell>
                                        <TableCell className="font-medium text-foreground">
                                            {item.pengguna}
                                        </TableCell>
                                        <TableCell>
                                            <Badge
                                                variant="outline"
                                                className="whitespace-nowrap text-[11px] font-normal"
                                            >
                                                {item.aksi}
                                            </Badge>
                                        </TableCell>
                                        <TableCell className="min-w-40">
                                            <p className="font-medium text-foreground">
                                                {item.objek_nama}
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                {item.objek}
                                            </p>
                                        </TableCell>
                                        <TableCell className="wrap-anywhere min-w-64 max-w-lg text-xs text-muted-foreground leading-relaxed">
                                            {item.perubahan}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    ) : (
                        <Empty
                            label={
                                Object.values(filter).some(Boolean)
                                    ? "Tidak ada aktivitas yang cocok dengan pencarian atau tanggal ini."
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
