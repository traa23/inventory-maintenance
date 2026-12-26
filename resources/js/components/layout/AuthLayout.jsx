import React from "react";
import { Head } from "@inertiajs/react";

/** Latar dan logo untuk halaman di luar panel: masuk, lupa kata sandi, dan ganti kata sandi. */
export function AuthLayout({ title, children }) {
    return (
        <div className="relative min-h-screen flex flex-col items-center justify-center px-4 py-12 sm:px-6 lg:px-8 overflow-hidden select-none">
            <Head title={`${title} · Besmindo Inventory`} />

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

                {children}

                {/* Secure Access Footer */}
                <p className="text-center text-xs text-slate-200 font-medium drop-shadow-[0_1px_3px_rgba(0,0,0,0.8)]">
                    Akses terbatas untuk personel operasional gudang dan manajer
                    yang berwenang.
                </p>
            </div>
        </div>
    );
}
