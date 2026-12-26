import React, { useEffect, useState } from "react";
import { router } from "@inertiajs/react";
import { AlertCircle, CheckCircle2, X } from "lucide-react";
import { MotionConfig } from "motion/react";
import { AnimatedList } from "@/components/ui/animated-list";
import { createStore } from "@/lib/store";
import { cn } from "@/lib/utils";

const MAX_VISIBLE = 3;

const TYPES = {
    success: {
        title: "Berhasil",
        icon: CheckCircle2,
        color: "bg-emerald-500/10 text-emerald-600 dark:text-emerald-400",
        duration: 4000,
    },
    error: {
        title: "Belum berhasil",
        icon: AlertCircle,
        color: "bg-destructive/10 text-destructive",
        duration: 7000,
    },
};

const notifications = createStore([]);
let nextId = 1;

/** Menampilkan notifikasi. Pesan yang masih tampil cukup diperpanjang, tidak ditumpuk. */
export function notify(type, message) {
    const items = notifications.get();
    const isSame = (item) => item.type === type && item.message === message;

    notifications.set(
        items.some(isSame)
            ? items.map((item) => (isSame(item) ? { ...item, repeats: item.repeats + 1 } : item))
            : [...items, { id: nextId++, type, message, repeats: 0 }].slice(-MAX_VISIBLE),
    );
}

const dismiss = (id) =>
    notifications.set(notifications.get().filter((item) => item.id !== id));

function notifyFlash(flash) {
    if (flash?.success) notify("success", flash.success);
    if (flash?.error) notify("error", flash.error);
}

function Notification({ id, type, message, repeats }) {
    const [paused, setPaused] = useState(false);
    const { title, icon: Icon, color, duration } = TYPES[type];

    useEffect(() => {
        if (paused) return;
        const timer = setTimeout(() => dismiss(id), duration);

        return () => clearTimeout(timer);
    }, [id, duration, paused, repeats]);

    return (
        <div
            onMouseEnter={() => setPaused(true)}
            onMouseLeave={() => setPaused(false)}
            className="pointer-events-auto flex w-full items-start gap-3 rounded-xl border border-border bg-popover p-3.5 text-popover-foreground shadow-lg"
        >
            <span className={cn("shrink-0 rounded-full p-1.5", color)}>
                <Icon className="size-4" />
            </span>
            <div className="min-w-0 flex-1">
                <p className="text-sm font-semibold">{title}</p>
                <p className="wrap-anywhere mt-0.5 text-xs leading-relaxed text-muted-foreground">
                    {message}
                </p>
            </div>
            <button
                type="button"
                onClick={() => dismiss(id)}
                aria-label="Tutup notifikasi"
                className="shrink-0 rounded-md p-1 text-muted-foreground transition-colors hover:bg-muted hover:text-foreground focus-visible:outline-2 focus-visible:outline-ring"
            >
                <X className="size-3.5" />
            </button>
        </div>
    );
}

/** Dipasang satu kali di akar aplikasi agar notifikasi bertahan saat pindah halaman. */
export function Notifications({ initialFlash }) {
    const items = notifications.use();

    useEffect(() => {
        notifyFlash(initialFlash);

        const stopSuccess = router.on("success", (event) =>
            notifyFlash(event.detail.page.props.flash),
        );
        const stopError = router.on("error", (event) => {
            // Halaman login sudah menampilkan pesannya di dalam formulir
            const [message] = Object.values(event.detail.errors).flat();
            if (message && window.location.pathname !== "/login") notify("error", message);
        });

        return () => {
            stopSuccess();
            stopError();
        };
    }, []);

    return (
        <MotionConfig reducedMotion="user">
            <div
                data-notifications
                aria-live="polite"
                className="no-print pointer-events-none fixed right-4 top-20 z-[60] w-[calc(100%-2rem)] max-w-sm"
            >
                <AnimatedList delay={150} className="gap-2">
                    {items.map((item) => (
                        <Notification key={item.id} {...item} />
                    ))}
                </AnimatedList>
            </div>
        </MotionConfig>
    );
}
