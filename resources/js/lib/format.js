export const rows = (value) =>
    Array.isArray(value) ? value : (value?.data ?? []);

export const fmtDate = (value) =>
    value
        ? new Intl.DateTimeFormat("id-ID", {
              dateStyle: "medium",
              timeStyle: "short",
          }).format(new Date(value))
        : "—";

export const fmtDay = (value) =>
    value
        ? new Intl.DateTimeFormat("id-ID", { dateStyle: "medium" }).format(new Date(value))
        : "—";

/** Tanggal hari ini menurut jam perangkat, dalam format input tanggal. */
export const today = () => new Date().toLocaleDateString("sv-SE");

export const fmtSize = (bytes) =>
    bytes < 1024 * 1024
        ? `${fmtNumber(Math.ceil(bytes / 1024))} KB`
        : `${fmtNumber((bytes / 1024 / 1024).toFixed(1))} MB`;

export const priorityOptions = [
    { value: "high", label: "Tinggi" },
    { value: "medium", label: "Sedang" },
    { value: "low", label: "Rendah" },
];

export const priorityLabel = (value) =>
    (priorityOptions.find((option) => option.value === value) || priorityOptions[1]).label;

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
