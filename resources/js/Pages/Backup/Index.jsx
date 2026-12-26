import React from "react";
import { Database, Download, HardDrive, Server, ShieldCheck } from "lucide-react";
import {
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

export default function BackupIndex({ database = {}, tables = [] }) {
    return (
        <Workspace
            title="Cadangan Data Database (Backup)"
            description="Manajemen pencadangan basis data MySQL untuk menjamin keamanan dan keberlanjutan data operasional."
            breadcrumbs={[{ label: "Keamanan & Pengaturan" }, { label: "Cadangan Database" }]}
            actions={
                <Button asChild size="sm" className="gap-1.5 font-medium">
                    <a href="/admin/backup/download" download>
                        <Download className="size-4" />
                        Unduh Cadangan Database (.sql)
                    </a>
                </Button>
            }
        >
            {/* OVERVIEW CARDS */}
            <div className="grid grid-cols-2 gap-4 sm:grid-cols-4 mb-6">
                <Card className="border-border p-4 shadow-xs">
                    <div className="flex items-center gap-2 text-muted-foreground text-xs">
                        <Database className="size-4" />
                        <span>Nama Database</span>
                    </div>
                    <p className="text-lg font-bold font-mono text-foreground mt-1">
                        {database.name || "inventory-maintenance"}
                    </p>
                </Card>

                <Card className="border-border p-4 shadow-xs">
                    <div className="flex items-center gap-2 text-muted-foreground text-xs">
                        <Server className="size-4" />
                        <span>Engine & Host</span>
                    </div>
                    <p className="text-lg font-bold font-mono text-foreground mt-1">
                        {database.engine || "MySQL 8.0"}
                    </p>
                    <p className="text-[11px] text-muted-foreground">{database.host}</p>
                </Card>

                <Card className="border-border p-4 shadow-xs">
                    <div className="flex items-center gap-2 text-muted-foreground text-xs">
                        <HardDrive className="size-4" />
                        <span>Total Tabel</span>
                    </div>
                    <p className="text-lg font-bold font-mono text-foreground mt-1">
                        {database.total_tables || tables.length} tabel
                    </p>
                </Card>

                <Card className="border-border p-4 shadow-xs">
                    <div className="flex items-center gap-2 text-muted-foreground text-xs">
                        <ShieldCheck className="size-4" />
                        <span>Ukuran Database</span>
                    </div>
                    <p className="text-lg font-bold font-mono text-foreground mt-1">
                        {database.total_size_mb || "1.2"} MB
                    </p>
                </Card>
            </div>

            {/* RESTORE INSTRUCTIONS BANNER */}
            <Card className="border-border shadow-xs mb-6 bg-muted/20">
                <CardContent className="p-4 text-xs text-muted-foreground space-y-1.5">
                    <p className="font-semibold text-foreground text-sm flex items-center gap-2">
                        <ShieldCheck className="size-4" />
                        Informasi Pemulihan Data (Restore)
                    </p>
                    <p>
                        File yang diunduh berformat SQL standar (<code className="font-mono text-foreground">.sql</code>) yang mencakup seluruh skema tabel, relasi foreign key, dan seluruh data operasional (Katalog Barang, Transaksi Penukaran, Work Order, PIC, Teknisi, Akun Pengguna, dan Audit Trail).
                    </p>
                    <p>
                        Untuk melakukan pemulihan (*restore*), file SQL ini dapat langsung diimpor melalui aplikasi <strong>HeidiSQL</strong> (bawaan Laragon), <strong>phpMyAdmin</strong>, atau command line:
                        <br />
                        <code className="font-mono bg-background px-2 py-0.5 rounded border border-border inline-block mt-1 text-foreground">
                            mysql -u root -p {database.name || "inventory-maintenance"} &lt; backup_file.sql
                        </code>
                    </p>
                </CardContent>
            </Card>

            {/* TABLES LIST */}
            <Card className="border-border shadow-xs">
                <CardHeader className="border-b border-border pb-3">
                    <CardTitle className="text-sm font-semibold">Struktur Tabel Aktif di MySQL</CardTitle>
                    <CardDescription className="text-xs">
                        Daftar seluruh tabel yang tersimpan dan dicadangkan secara otomatis.
                    </CardDescription>
                </CardHeader>
                <CardContent className="p-0">
                    <div className="overflow-x-auto">
                        <Table>
                            <TableHeader>
                                <TableRow className="bg-muted/30">
                                    <TableHead className="w-12 text-center">No</TableHead>
                                    <TableHead>Nama Tabel Database</TableHead>
                                    <TableHead className="text-right">Jumlah Baris (Records)</TableHead>
                                    <TableHead className="text-right">Ukuran Data</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {tables.map((t, idx) => (
                                    <TableRow key={t.name}>
                                        <TableCell className="text-center font-mono text-xs text-muted-foreground">
                                            {idx + 1}
                                        </TableCell>
                                        <TableCell className="font-mono text-xs font-semibold text-foreground">
                                            {t.name}
                                        </TableCell>
                                        <TableCell className="text-right font-mono text-xs text-foreground">
                                            {fmtNumber(t.rows)} baris
                                        </TableCell>
                                        <TableCell className="text-right font-mono text-xs text-muted-foreground">
                                            {fmtNumber(t.size_kb)} KB
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                </CardContent>
            </Card>
        </Workspace>
    );
}
