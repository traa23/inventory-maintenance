import React from "react";
import { Head, useForm, usePage } from "@inertiajs/react";
import { Activity, Lock, Mail } from "lucide-react";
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
        <div className="relative min-h-screen flex flex-col items-center justify-center px-4 py-12 sm:px-6 lg:px-8 overflow-hidden select-none">
            <Head title="Masuk Sistem · Besmindo Inventory" />

            {/* Background Image Layer (Optimized WebP with JPG fallback) */}
            <picture className="absolute inset-0 w-full h-full -z-20 pointer-events-none">
                <source srcSet="/images/login-bg.webp" type="image/webp" />
                <img
                    src="/images/login-bg.jpg"
                    alt="PT Besmindo Materi Sewatama Rig Site"
                    className="w-full h-full object-cover object-center"
                />
            </picture>

            {/* Dark Overlay Gradient & Subtle Blur for Contrast and High Legibility */}
            <div className="absolute inset-0 bg-slate-950/45 backdrop-blur-[2px] -z-10 pointer-events-none" />
            <div className="absolute inset-0 bg-gradient-to-t from-slate-950/85 via-slate-950/30 to-slate-950/60 -z-10 pointer-events-none" />

            <div className="relative z-10 w-full max-w-md space-y-6">
                {/* Brand Logo & Header */}
                <div className="flex flex-col items-center text-center space-y-3">
                    <div className="p-3 bg-white/95 rounded-2xl shadow-xl border border-white/40 backdrop-blur-sm inline-flex items-center justify-center transition-transform hover:scale-105 duration-300">
                        <img
                            src="/images/logo.png"
                            alt="PT Besmindo Materi Sewatama"
                            className="h-14 w-auto object-contain"
                        />
                    </div>
                    <div className="space-y-1">
                        <p className="text-xs text-white uppercase tracking-widest font-bold drop-shadow-[0_2px_4px_rgba(0,0,0,0.8)]">
                            PT Besmindo Materi Sewatama
                        </p>
                        <p className="text-xs text-slate-100 font-medium drop-shadow-[0_1px_3px_rgba(0,0,0,0.8)]">
                            Sistem Informasi Penukaran & Perbaikan Barang
                        </p>
                    </div>
                </div>

                {/* Login Card */}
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

                            <div className="flex items-center space-x-2 pt-1">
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

                {/* Secure Access Footer */}
                <p className="text-center text-xs text-slate-200 font-medium drop-shadow-[0_1px_3px_rgba(0,0,0,0.8)]">
                    Akses terbatas untuk personel operasional gudang dan manajer
                    yang berwenang.
                </p>
            </div>
        </div>
    );
}
