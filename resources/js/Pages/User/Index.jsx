import React, { useState } from "react";
import { Link, router, useForm } from "@inertiajs/react";
import { Plus } from "lucide-react";
import {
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
    Field,
    Input,
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from "@/components/ui";
import { confirmAction } from "@/components/shared/ConfirmDialog";
import { Workspace } from "@/components/layout/Workspace";
import { TemporaryPasswordDialog } from "@/components/user/TemporaryPasswordDialog";
import { useListFilters } from "@/hooks/use-list-filters";
import { Empty } from "@/components/shared/Empty";
import { Pagination } from "@/components/shared/Pagination";
import { SearchBox } from "@/components/shared/SearchBox";
import { fmtDate, rows } from "@/lib/format";
import { urls } from "@/lib/urls";

export default function UserIndex({ users = [], filters = {}, canManage = true, auth = {} }) {
    const [filter, setFilter] = useListFilters(urls.users, {
        search: filters.search || "",
        status: filters.status || "",
    });
    const [resetting, setResetting] = useState(null);
    const [createOpen, setCreateOpen] = useState(false);
    const [editOpen, setEditOpen] = useState(false);
    const [selectedUser, setSelectedUser] = useState(null);

    const createForm = useForm({
        name: "",
        email: "",
        password: "",
        role: "operator",
        departemen: "",
        aktif: true,
    });

    const editForm = useForm({
        name: "",
        email: "",
        password: "",
        role: "operator",
        departemen: "",
        aktif: true,
    });

    const handleCreate = (e) => {
        e.preventDefault();
        createForm.post("/admin/users", {
            onSuccess: () => {
                setCreateOpen(false);
                createForm.reset();
            },
        });
    };

    const handleEditOpen = (user) => {
        setSelectedUser(user);
        editForm.setData({
            name: user.name || "",
            email: user.email || "",
            password: "",
            role: user.role || "operator",
            departemen: user.departemen || "",
            aktif: Boolean(user.aktif),
        });
        setEditOpen(true);
    };

    const handleUpdate = (e) => {
        e.preventDefault();
        if (!selectedUser) return;
        editForm.put(`/admin/users/${selectedUser.id}`, {
            onSuccess: () => {
                setEditOpen(false);
                setSelectedUser(null);
                editForm.reset();
            },
        });
    };

    const handleToggleActive = async (user) => {
        const confirmed = await confirmAction({
            title: user.aktif ? "Nonaktifkan akun ini?" : "Aktifkan akun ini?",
            description: user.aktif
                ? `${user.name} akan langsung dikeluarkan dan tidak bisa masuk sampai diaktifkan lagi.`
                : `${user.name} akan bisa masuk ke sistem lagi.`,
            confirmLabel: user.aktif ? "Nonaktifkan" : "Aktifkan",
            destructive: Boolean(user.aktif),
        });

        if (confirmed) {
            router.delete(`/admin/users/${user.id}`, { preserveScroll: true });
        }
    };

    const userList = rows(users);

    const getRoleLabel = (role) => {
        switch (role) {
            case "admin":
                return "Admin Gudang";
            case "supervisor":
                return "Supervisor";
            case "operator":
                return "Operator Lapangan";
            default:
                return role || "—";
        }
    };

    return (
        <Workspace
            title="Kelola Pengguna"
            description="Manajemen akun personel, hak akses peran operasional, dan status aktif staf inventaris."
            breadcrumbs={[{ label: "Keamanan & Pengaturan" }, { label: "Kelola Pengguna" }]}
            autoReload={!createOpen && !editOpen && !resetting}
            actions={
                canManage && (
                    <Button onClick={() => setCreateOpen(true)} className="gap-1.5 font-medium shadow-xs">
                        <Plus className="size-4" />
                        Tambah Pengguna
                    </Button>
                )
            }
        >
            <Card className="border-border shadow-xs">
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between p-4 border-b border-border">
                    <SearchBox
                        value={filter.search}
                        onChange={(search) => setFilter({ search })}
                        placeholder="Cari nama, email, atau departemen..."
                        className="sm:w-80"
                    />
                    <div className="text-xs text-muted-foreground">
                        Total: <strong className="text-foreground">{users.total ?? userList.length}</strong> pengguna
                    </div>
                </div>

                {filter.status === "lupa-sandi" && (
                    <div className="flex flex-wrap items-center justify-between gap-2 border-b border-border bg-muted/30 px-4 py-2.5 text-xs text-muted-foreground">
                        Hanya menampilkan pengguna yang lupa kata sandi.
                        <Link href={urls.users} className="font-medium text-foreground hover:underline">
                            Tampilkan semua
                        </Link>
                    </div>
                )}

                <CardContent className="p-0">
                    <div className="overflow-x-auto">
                        <Table>
                            <TableHeader>
                                <TableRow className="bg-muted/30">
                                    <TableHead className="w-12 text-center">No</TableHead>
                                    <TableHead>Nama Lengkap</TableHead>
                                    <TableHead>Alamat Email</TableHead>
                                    <TableHead>Peran / Role</TableHead>
                                    <TableHead>Departemen</TableHead>
                                    <TableHead className="text-center">Status Akun</TableHead>
                                    {canManage && <TableHead className="text-right">Aksi</TableHead>}
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {userList.length === 0 ? (
                                    <TableRow>
                                        <TableCell colSpan={7} className="h-48 text-center">
                                            <Empty
                                                title="Tidak ada data pengguna"
                                                description={filter.search ? "Coba gunakan kata kunci pencarian yang lain." : "Belum ada akun pengguna terdaftar."}
                                            />
                                        </TableCell>
                                    </TableRow>
                                ) : (
                                    userList.map((u, idx) => (
                                        <TableRow key={u.id} className="hover:bg-muted/40">
                                            <TableCell className="text-center font-mono text-xs text-muted-foreground">
                                                {((users.current_page || 1) - 1) * (users.per_page || 15) + idx + 1}
                                            </TableCell>
                                            <TableCell>
                                                <div className="flex items-center gap-1.5 font-semibold text-foreground">
                                                    {u.name}
                                                    {u.is_super_admin && <Badge variant="outline">Super Admin</Badge>}
                                                    {auth?.user?.id === u.id && (
                                                        <span className="text-xs text-muted-foreground font-normal">(Anda)</span>
                                                    )}
                                                </div>
                                                {u.password_reset_requested_at && Boolean(u.aktif) && (
                                                    <div className="mt-1 whitespace-nowrap text-xs font-normal text-muted-foreground">
                                                        <Badge variant="warning">Lupa kata sandi</Badge>
                                                        <p className="mt-1">{fmtDate(u.password_reset_requested_at)}</p>
                                                    </div>
                                                )}
                                            </TableCell>
                                            <TableCell className="font-mono text-xs text-muted-foreground">{u.email}</TableCell>
                                            <TableCell className="text-sm text-foreground">{getRoleLabel(u.role)}</TableCell>
                                            <TableCell className="text-xs text-muted-foreground">{u.departemen || "—"}</TableCell>
                                            <TableCell className="text-center">
                                                <span className="inline-flex items-center gap-1.5 text-xs text-muted-foreground">
                                                    <span className={`size-1.5 rounded-full ${u.aktif ? "bg-foreground/70" : "bg-muted-foreground/30"}`} />
                                                    {u.aktif ? "Aktif" : "Nonaktif"}
                                                </span>
                                            </TableCell>
                                            {canManage && (
                                                <TableCell className="text-right">
                                                    <div className="flex items-center justify-end gap-1.5">
                                                        <Button
                                                            size="xs"
                                                            variant="outline"
                                                            onClick={() => handleEditOpen(u)}
                                                            className="h-7 px-2.5 text-xs font-normal"
                                                        >
                                                            Edit
                                                        </Button>
                                                        {auth?.user?.id !== u.id && Boolean(u.aktif) && (
                                                            <Button
                                                                size="xs"
                                                                variant="outline"
                                                                onClick={() => setResetting(u)}
                                                                className="h-7 px-2.5 text-xs font-normal"
                                                            >
                                                                Reset Sandi
                                                            </Button>
                                                        )}
                                                        {auth?.user?.id !== u.id && (
                                                            <Button
                                                                size="xs"
                                                                variant="outline"
                                                                onClick={() => handleToggleActive(u)}
                                                                className="h-7 px-2.5 text-xs font-normal text-muted-foreground hover:text-foreground"
                                                            >
                                                                {u.aktif ? "Nonaktifkan" : "Aktifkan"}
                                                            </Button>
                                                        )}
                                                    </div>
                                                </TableCell>
                                            )}
                                        </TableRow>
                                    ))
                                )}
                            </TableBody>
                        </Table>
                    </div>

                    <div className="p-4 border-t border-border">
                        <Pagination data={users} />
                    </div>
                </CardContent>
            </Card>

            {resetting && <TemporaryPasswordDialog user={resetting} onClose={() => setResetting(null)} />}

            {/* DIALOG TAMBAH PENGGUNA */}
            <Dialog open={createOpen} onOpenChange={setCreateOpen}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>Tambah Pengguna Baru</DialogTitle>
                        <DialogDescription>
                            Daftarkan akun staf baru untuk mengakses sistem inventaris Besmindo.
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={handleCreate} className="space-y-4 py-2">
                        <Field label="Nama Lengkap" error={createForm.errors.name} required>
                            <Input
                                placeholder="Contoh: Budi Santoso"
                                value={createForm.data.name}
                                onChange={(e) => createForm.setData("name", e.target.value)}
                                required
                            />
                        </Field>

                        <Field label="Alamat Email" error={createForm.errors.email} required>
                            <Input
                                type="email"
                                placeholder="nama@besmindo.com"
                                value={createForm.data.email}
                                onChange={(e) => createForm.setData("email", e.target.value)}
                                required
                            />
                        </Field>

                        <Field label="Kata Sandi Awal" error={createForm.errors.password} required>
                            <Input
                                type="password"
                                placeholder="Minimal 6 karakter"
                                value={createForm.data.password}
                                onChange={(e) => createForm.setData("password", e.target.value)}
                                required
                            />
                        </Field>

                        <div className="grid grid-cols-2 gap-3">
                            <Field label="Peran / Role" error={createForm.errors.role} required>
                                <Select
                                    value={createForm.data.role}
                                    onValueChange={(val) => createForm.setData("role", val)}
                                >
                                    <SelectTrigger>
                                        <SelectValue placeholder="Pilih Peran" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="admin">Admin Gudang</SelectItem>
                                        <SelectItem value="supervisor">Supervisor</SelectItem>
                                        <SelectItem value="operator">Operator Lapangan</SelectItem>
                                    </SelectContent>
                                </Select>
                            </Field>

                            <Field label="Departemen" error={createForm.errors.departemen}>
                                <Input
                                    placeholder="Contoh: Logistik / Maintenance"
                                    value={createForm.data.departemen}
                                    onChange={(e) => createForm.setData("departemen", e.target.value)}
                                />
                            </Field>
                        </div>

                        <DialogFooter className="pt-2">
                            <Button type="button" variant="outline" onClick={() => setCreateOpen(false)}>
                                Batal
                            </Button>
                            <Button type="submit" disabled={createForm.processing}>
                                {createForm.processing ? "Menyimpan..." : "Simpan Pengguna"}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* DIALOG EDIT PENGGUNA */}
            <Dialog open={editOpen} onOpenChange={setEditOpen}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>Edit Pengguna</DialogTitle>
                        <DialogDescription>
                            Perbarui informasi profil, departemen, peran, atau reset kata sandi.
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={handleUpdate} className="space-y-4 py-2">
                        <Field label="Nama Lengkap" error={editForm.errors.name} required>
                            <Input
                                value={editForm.data.name}
                                onChange={(e) => editForm.setData("name", e.target.value)}
                                required
                            />
                        </Field>

                        <Field label="Alamat Email" error={editForm.errors.email} required>
                            <Input
                                type="email"
                                value={editForm.data.email}
                                onChange={(e) => editForm.setData("email", e.target.value)}
                                required
                            />
                        </Field>

                        <Field label="Ganti Kata Sandi (Kosongkan jika tidak diubah)" error={editForm.errors.password}>
                            <Input
                                type="password"
                                placeholder="Masukkan sandi baru jika ingin diubah"
                                value={editForm.data.password}
                                onChange={(e) => editForm.setData("password", e.target.value)}
                            />
                        </Field>

                        <div className="grid grid-cols-2 gap-3">
                            <Field label="Peran / Role" error={editForm.errors.role} required>
                                <Select
                                    value={editForm.data.role}
                                    onValueChange={(val) => editForm.setData("role", val)}
                                >
                                    <SelectTrigger>
                                        <SelectValue placeholder="Pilih Peran" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="admin">Admin Gudang</SelectItem>
                                        <SelectItem value="supervisor">Supervisor</SelectItem>
                                        <SelectItem value="operator">Operator Lapangan</SelectItem>
                                    </SelectContent>
                                </Select>
                            </Field>

                            <Field label="Departemen" error={editForm.errors.departemen}>
                                <Input
                                    value={editForm.data.departemen}
                                    onChange={(e) => editForm.setData("departemen", e.target.value)}
                                />
                            </Field>
                        </div>

                        <DialogFooter className="pt-2">
                            <Button type="button" variant="outline" onClick={() => setEditOpen(false)}>
                                Batal
                            </Button>
                            <Button type="submit" disabled={editForm.processing}>
                                {editForm.processing ? "Menyimpan..." : "Perbarui Akun"}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </Workspace>
    );
}
