import React from "react";
import { Link, useForm } from "@inertiajs/react";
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
import { AuthLayout } from "@/components/layout/AuthLayout";

export default function ChangePassword() {
    const { data, setData, put, processing, errors } = useForm({ password: "", password_confirmation: "" });

    const submit = (e) => {
        e.preventDefault();
        put("/ganti-password");
    };

    return (
        <AuthLayout title="Ganti Kata Sandi">
            <Card className="border-border/60 bg-card/95 shadow-2xl backdrop-blur-md">
                <CardHeader className="space-y-1 pb-4">
                    <CardTitle className="text-lg font-semibold tracking-tight text-foreground">
                        Buat Kata Sandi Baru
                    </CardTitle>
                    <CardDescription>
                        Anda masuk dengan kata sandi sementara. Ganti dulu sebelum melanjutkan.
                    </CardDescription>
                </CardHeader>
                <form onSubmit={submit}>
                    <CardContent className="space-y-4">
                        <Field label="Kata Sandi Baru" error={errors.password} required>
                            <Input
                                type="password"
                                placeholder="Minimal 6 karakter"
                                value={data.password}
                                onChange={(e) => setData("password", e.target.value)}
                                autoComplete="new-password"
                                minLength={6}
                                autoFocus
                                required
                            />
                        </Field>
                        <Field label="Ulangi Kata Sandi Baru" required>
                            <Input
                                type="password"
                                value={data.password_confirmation}
                                onChange={(e) => setData("password_confirmation", e.target.value)}
                                autoComplete="new-password"
                                minLength={6}
                                required
                            />
                        </Field>
                    </CardContent>
                    <CardFooter className="flex-col gap-3">
                        <Button type="submit" className="w-full font-medium" disabled={processing}>
                            {processing ? "Menyimpan..." : "Simpan Kata Sandi"}
                        </Button>
                        <Link
                            href="/logout"
                            method="post"
                            as="button"
                            className="text-xs font-medium text-foreground underline-offset-4 hover:underline"
                        >
                            Keluar
                        </Link>
                    </CardFooter>
                </form>
            </Card>
        </AuthLayout>
    );
}
