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

export default function ForgotPassword({ status }) {
    const { data, setData, post, processing, errors } = useForm({ email: "" });

    const submit = (e) => {
        e.preventDefault();
        post("/lupa-password");
    };

    return (
        <AuthLayout title="Lupa Kata Sandi">
            <Card className="border-border/60 bg-card/95 shadow-2xl backdrop-blur-md">
                <CardHeader className="space-y-1 pb-4">
                    <CardTitle className="text-lg font-semibold tracking-tight text-foreground">
                        Lupa Kata Sandi
                    </CardTitle>
                    <CardDescription>
                        Permintaan Anda diteruskan ke Super Admin, yang akan memberi kata sandi sementara.
                    </CardDescription>
                </CardHeader>
                {status ? (
                    <CardContent>
                        <p
                            role="status"
                            className="rounded-md border border-emerald-500/20 bg-emerald-500/10 p-3 text-sm leading-relaxed text-emerald-800 dark:text-emerald-300"
                        >
                            {status}
                        </p>
                    </CardContent>
                ) : (
                    <form onSubmit={submit}>
                        <CardContent>
                            <Field label="Alamat Email" error={errors.email} required>
                                <Input
                                    type="email"
                                    placeholder="nama@perusahaan.com"
                                    value={data.email}
                                    onChange={(e) => setData("email", e.target.value)}
                                    autoComplete="username"
                                    autoFocus
                                    required
                                />
                            </Field>
                        </CardContent>
                        <CardFooter>
                            <Button type="submit" className="w-full font-medium" disabled={processing}>
                                {processing ? "Mengirim..." : "Kirim Permintaan"}
                            </Button>
                        </CardFooter>
                    </form>
                )}
                <p className="pb-6 text-center text-xs">
                    <Link href="/login" className="font-medium text-foreground underline-offset-4 hover:underline">
                        Kembali ke halaman masuk
                    </Link>
                </p>
            </Card>
        </AuthLayout>
    );
}
