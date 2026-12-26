import React from "react";
import { Head } from "@inertiajs/react";
import { ArrowLeft, Home, RotateCw } from "lucide-react";
import { Button } from "@/components/ui";

const MESSAGES = {
    403: ["Akses ditolak", "Akun Anda tidak memiliki izin untuk membuka halaman ini."],
    404: ["Halaman tidak ditemukan", "Alamatnya salah, atau datanya sudah tidak ada."],
    429: ["Terlalu banyak permintaan", "Tunggu sekitar satu menit, lalu coba lagi."],
    500: ["Terjadi gangguan di sistem", "Permintaan Anda belum dapat diproses. Coba lagi, dan hubungi administrator jika masih terjadi."],
    503: ["Sistem sedang diperbarui", "Tunggu beberapa saat, lalu muat ulang halaman ini."],
};

export default function Error({ status, message }) {
    const [title, description] = MESSAGES[status] ?? MESSAGES[500];
    const canRetry = [429, 500, 503].includes(status);

    return (
        <main className="flex min-h-screen flex-col items-center justify-center gap-6 bg-background px-4 py-12 text-center">
            <Head title={`${title} · Besmindo Inventory`} />
            <img
                src="/images/logo.png"
                alt="PT Besmindo Materi Sewatama"
                className="h-14 w-auto rounded-xl bg-white p-2"
            />
            <div className="max-w-md space-y-2">
                <p className="font-mono text-sm font-semibold text-muted-foreground">
                    Kode {status}
                </p>
                <h1 className="text-2xl font-bold tracking-tight text-foreground">
                    {title}
                </h1>
                <p className="text-sm leading-relaxed text-muted-foreground">
                    {message || description}
                </p>
            </div>
            <div className="flex flex-wrap justify-center gap-2">
                {canRetry ? (
                    <Button variant="outline" onClick={() => window.location.reload()}>
                        <RotateCw className="size-4" />
                        Coba Lagi
                    </Button>
                ) : (
                    <Button variant="outline" onClick={() => window.history.back()}>
                        <ArrowLeft className="size-4" />
                        Kembali
                    </Button>
                )}
                {/* Tautan biasa: halaman error tidak selalu membawa data sesi */}
                <Button asChild>
                    <a href="/admin">
                        <Home className="size-4" />
                        Ke Dashboard
                    </a>
                </Button>
            </div>
        </main>
    );
}
