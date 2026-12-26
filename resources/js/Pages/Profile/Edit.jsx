import React from "react";
import { useForm } from "@inertiajs/react";
import { KeyRound, Shield, User } from "lucide-react";
import {
    Button,
    Card,
    CardContent,
    CardDescription,
    CardFooter,
    CardHeader,
    CardTitle,
    Field,
    Input,
} from "@/components/ui";
import { Workspace } from "@/components/Workspace";

export default function ProfileEdit({ user = {} }) {
    const profileForm = useForm({
        name: user.name || "",
        email: user.email || "",
        departemen: user.departemen || "",
    });

    const passwordForm = useForm({
        current_password: "",
        password: "",
        password_confirmation: "",
    });

    const handleProfileSubmit = (e) => {
        e.preventDefault();
        profileForm.put("/admin/profile", {
            preserveScroll: true,
        });

        if (passwordForm.data.current_password && passwordForm.data.password) {
            passwordForm.put("/admin/profile/password", {
                preserveScroll: true,
                onSuccess: () => passwordForm.reset(),
            });
        }
    };

    const handlePasswordSubmit = (e) => {
        e.preventDefault();

        if (profileForm.isDirty) {
            profileForm.put("/admin/profile", {
                preserveScroll: true,
            });
        }

        passwordForm.put("/admin/profile/password", {
            preserveScroll: true,
            onSuccess: () => passwordForm.reset(),
        });
    };

    const roleName = {
        admin: "Admin Gudang",
        supervisor: "Supervisor",
        operator: "Operator Lapangan",
    }[user.role] || user.role || "Pengguna";

    return (
        <Workspace
            title="Pengaturan Profil Saya"
            description="Perbarui informasi data pribadi dan amankan akun dengan kata sandi baru."
            breadcrumbs={[{ label: "Pengaturan" }, { label: "Profil Saya" }]}
        >
            <div className="grid gap-6 md:grid-cols-2">
                {/* INFORMASI PROFIL */}
                <Card className="border-border shadow-xs">
                    <CardHeader>
                        <div className="flex items-center gap-2">
                            <User className="size-4 text-muted-foreground" />
                            <CardTitle className="text-base">Informasi Akun</CardTitle>
                        </div>
                        <CardDescription>
                            Perbarui nama tampilan, alamat email kantor, dan departemen penempatan Anda.
                        </CardDescription>
                    </CardHeader>

                    <form onSubmit={handleProfileSubmit}>
                        <CardContent className="space-y-4">
                            <Field label="Nama Lengkap" error={profileForm.errors.name} required>
                                <Input
                                    value={profileForm.data.name}
                                    onChange={(e) => profileForm.setData("name", e.target.value)}
                                    required
                                />
                            </Field>

                            <Field label="Alamat Email" error={profileForm.errors.email} required>
                                <Input
                                    type="email"
                                    value={profileForm.data.email}
                                    onChange={(e) => profileForm.setData("email", e.target.value)}
                                    required
                                />
                            </Field>

                            <Field label="Departemen" error={profileForm.errors.departemen}>
                                <Input
                                    value={profileForm.data.departemen}
                                    onChange={(e) => profileForm.setData("departemen", e.target.value)}
                                    placeholder="Contoh: Warehouse / Maintenance"
                                />
                            </Field>

                            <div className="rounded-md border border-border bg-muted/20 p-3 text-xs space-y-1.5">
                                <div className="flex justify-between text-muted-foreground">
                                    <span>Hak Akses Peran:</span>
                                    <strong className="text-foreground">{roleName}</strong>
                                </div>
                                <div className="flex justify-between text-muted-foreground">
                                    <span>Status Akun:</span>
                                    <strong className="text-foreground">Aktif</strong>
                                </div>
                            </div>
                        </CardContent>

                        <CardFooter className="border-t border-border pt-4">
                            <Button type="submit" disabled={profileForm.processing} size="sm">
                                {profileForm.processing ? "Menyimpan..." : "Simpan Perubahan Profil"}
                            </Button>
                        </CardFooter>
                    </form>
                </Card>

                {/* GANTI KATA SANDI */}
                <Card className="border-border shadow-xs">
                    <CardHeader>
                        <div className="flex items-center gap-2">
                            <KeyRound className="size-4 text-muted-foreground" />
                            <CardTitle className="text-base">Ganti Kata Sandi</CardTitle>
                        </div>
                        <CardDescription>
                            Pastikan akun Anda menggunakan kata sandi yang aman dan tidak dibagikan ke orang lain.
                        </CardDescription>
                    </CardHeader>

                    <form onSubmit={handlePasswordSubmit}>
                        <CardContent className="space-y-4">
                            <Field label="Kata Sandi Saat Ini" error={passwordForm.errors.current_password} required>
                                <Input
                                    type="password"
                                    placeholder="Masukkan kata sandi lama"
                                    value={passwordForm.data.current_password}
                                    onChange={(e) => passwordForm.setData("current_password", e.target.value)}
                                    required
                                />
                            </Field>

                            <Field label="Kata Sandi Baru" error={passwordForm.errors.password} required>
                                <Input
                                    type="password"
                                    placeholder="Minimal 6 karakter"
                                    value={passwordForm.data.password}
                                    onChange={(e) => passwordForm.setData("password", e.target.value)}
                                    required
                                />
                            </Field>

                            <Field label="Konfirmasi Kata Sandi Baru" error={passwordForm.errors.password_confirmation} required>
                                <Input
                                    type="password"
                                    placeholder="Ulangi kata sandi baru"
                                    value={passwordForm.data.password_confirmation}
                                    onChange={(e) => passwordForm.setData("password_confirmation", e.target.value)}
                                    required
                                />
                            </Field>
                        </CardContent>

                        <CardFooter className="border-t border-border pt-4">
                            <Button type="submit" disabled={passwordForm.processing} size="sm">
                                {passwordForm.processing ? "Menyimpan..." : "Perbarui Kata Sandi"}
                            </Button>
                        </CardFooter>
                    </form>
                </Card>
            </div>
        </Workspace>
    );
}
