import React, { useEffect, useState } from "react";
import { Camera, X } from "lucide-react";

const MAX_SIZE_MB = 5;

/** Mengambil pesan error pertama untuk sebuah field beserta isinya (mis. foto_after.0). */
export const photoError = (errors, field) =>
    Object.entries(errors).find(([key]) => key === field || key.startsWith(`${field}.`))?.[1];

/**
 * Pemilih beberapa foto dengan pratinjau. `max` adalah jumlah foto yang masih boleh ditambahkan.
 */
export function PhotoPicker({ files, onChange, max, title }) {
    const [previews, setPreviews] = useState([]);
    const [notice, setNotice] = useState("");

    useEffect(() => {
        const urls = files.map((file) => URL.createObjectURL(file));
        setPreviews(urls);

        return () => urls.forEach((url) => URL.revokeObjectURL(url));
    }, [files]);

    const addFiles = (event) => {
        const picked = [...event.target.files];
        event.target.value = "";

        const accepted = picked.filter((file) => file.size <= MAX_SIZE_MB * 1024 * 1024);
        const messages = [];
        if (accepted.length < picked.length) {
            messages.push(`Foto di atas ${MAX_SIZE_MB} MB tidak ditambahkan.`);
        }
        if (files.length + accepted.length > max) {
            messages.push(`Hanya ${max} foto yang dapat ditambahkan.`);
        }
        setNotice(messages.join(" "));
        onChange([...files, ...accepted].slice(0, max));
    };

    const removeFile = (index) => {
        setNotice("");
        onChange(files.filter((_, i) => i !== index));
    };

    return (
        <div className="space-y-2">
            {files.length > 0 && (
                <ul className="grid grid-cols-3 gap-2">
                    {files.map((file, index) => (
                        <li
                            key={`${file.name}-${file.lastModified}-${index}`}
                            className="relative overflow-hidden rounded-lg border border-border bg-muted/20"
                        >
                            <img
                                src={previews[index]}
                                alt={`Pratinjau ${file.name}`}
                                className="aspect-square w-full object-cover"
                            />
                            <button
                                type="button"
                                onClick={() => removeFile(index)}
                                aria-label={`Batalkan foto ${file.name}`}
                                className="absolute right-1 top-1 rounded-full bg-black/60 p-1 text-white hover:bg-destructive focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
                            >
                                <X className="size-3.5" />
                            </button>
                        </li>
                    ))}
                </ul>
            )}

            {files.length < max && (
                <label className="flex min-h-24 cursor-pointer flex-col items-center justify-center rounded-lg border-2 border-dashed border-border bg-muted/20 p-4 text-center transition-colors hover:border-primary/50 focus-within:border-primary">
                    <Camera className="size-5 text-muted-foreground" />
                    <span className="mt-2 text-xs font-medium text-foreground">
                        {files.length > 0 ? "Tambah foto lagi" : title}
                    </span>
                    <span className="mt-0.5 text-[11px] text-muted-foreground">
                        Bisa pilih {max - files.length} foto lagi · Maks. {MAX_SIZE_MB} MB per foto · Dikompresi otomatis
                    </span>
                    <input
                        type="file"
                        accept="image/jpeg,image/png,image/webp"
                        multiple
                        className="sr-only"
                        onChange={addFiles}
                    />
                </label>
            )}

            {notice && (
                <p role="alert" className="text-xs font-medium text-destructive">
                    {notice}
                </p>
            )}
        </div>
    );
}
