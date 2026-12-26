export const rows = (value) =>
    Array.isArray(value) ? value : (value?.data ?? []);

export const fmtDate = (value) =>
    value
        ? new Intl.DateTimeFormat("id-ID", {
              dateStyle: "medium",
              timeStyle: "short",
          }).format(new Date(value))
        : "—";

export const fmtNumber = (value) =>
    new Intl.NumberFormat("id-ID").format(Number(value ?? 0));

export const statusVariant = (value) =>
    ({
        ready: "success",
        completed: "success",
        berhasil: "success",
        aktif: "success",
        open: "info",
        "in progress": "warning",
        in_progress: "warning",
        repair: "warning",
        scrap: "destructive",
        failed: "destructive",
        gagal: "destructive",
        cancelled: "outline",
        nonaktif: "outline",
    })[String(value ?? "").toLowerCase()] || "secondary";

export const statusLabel = (value) =>
    ({
        in_progress: "Dalam proses",
        completed: "Selesai",
        failed: "Gagal / Scrap",
        cancelled: "Dibatalkan",
        open: "Terbuka",
        repair: "Perbaikan",
        ready: "Siap pakai",
        scrap: "Scrap",
    })[String(value ?? "").toLowerCase()] ||
    value ||
    "—";
