import React from "react";
import { Link, useForm, usePage } from "@inertiajs/react";
import { Lock, Mail } from "lucide-react";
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

export default function Login({ status = "" }) {
    const { data, setData, post, processing, errors } = useForm({
        email: "",
        password: "",
        remember: false,
    });

    const { errors: pageErrors = {} } = usePage().props;

    const submit = (e) => {
        e.preventDefault();
        post("/login");
    };

    return (
        <AuthLayout title="Masuk Sistem">
            <Card className="border-border/60 bg-card/95 backdrop-blur-md shadow-2xl">
                <CardHeader className="space-y-1 pb-4">
                    <CardTitle className="text-lg font-semibold tracking-tight text-foreground">
                        Masuk ke Akun
                    </CardTitle>
                    <CardDescription>
                        Gunakan kredensial akun Admin Gudang yang terdaftar
                        untuk mengakses panel operasional.
                    </CardDescription>
                </CardHeader>

                <form onSubmit={submit}>
                    <CardContent className="space-y-4">
                        {status && (
                            <div
                                role="status"
                                className="rounded-md border border-emerald-500/20 bg-emerald-500/10 p-3 text-xs font-medium text-emerald-800 dark:text-emerald-300"
                            >
                                {status}
                            </div>
                        )}

                        <Field
                            label="Alamat Email"
                            error={errors.email || pageErrors.email}
                            required
                        >
                            <div className="relative">
                                <Mail className="absolute left-3 top-2.5 size-4 text-muted-foreground" />
                                <Input
                                    type="email"
                                    placeholder="nama@perusahaan.com"
                                    value={data.email}
                                    onChange={(e) =>
                                        setData("email", e.target.value)
                                    }
                                    className="pl-9"
                                    autoComplete="username"
                                    required
                                />
                            </div>
                        </Field>

                        <Field
                            label="Kata Sandi"
                            error={errors.password}
                            required
                        >
                            <div className="relative">
                                <Lock className="absolute left-3 top-2.5 size-4 text-muted-foreground" />
                                <Input
                                    type="password"
                                    placeholder="••••••••"
                                    value={data.password}
                                    onChange={(e) =>
                                        setData("password", e.target.value)
                                    }
                                    className="pl-9"
                                    autoComplete="current-password"
                                    required
                                />
                            </div>
                        </Field>

                        <div className="flex flex-wrap items-center justify-between gap-2 pt-1">
                            <div className="flex items-center space-x-2">
                                <input
                                    id="remember"
                                    type="checkbox"
                                    checked={data.remember}
                                    onChange={(e) =>
                                        setData("remember", e.target.checked)
                                    }
                                    className="size-4 rounded border-input text-primary focus:ring-ring"
                                />
                                <label
                                    htmlFor="remember"
                                    className="text-xs font-medium text-muted-foreground select-none cursor-pointer"
                                >
                                    Ingat sesi login saya
                                </label>
                            </div>
                            <Link
                                href="/lupa-password"
                                className="text-xs font-medium text-foreground underline-offset-4 hover:underline"
                            >
                                Lupa kata sandi?
                            </Link>
                        </div>
                    </CardContent>

                    <CardFooter className="pt-2">
                        <Button
                            type="submit"
                            className="w-full font-medium"
                            disabled={processing}
                        >
                            {processing
                                ? "Memproses..."
                                : "Masuk ke Dashboard"}
                        </Button>
                    </CardFooter>
                </form>
            </Card>
        </AuthLayout>
    );
}
