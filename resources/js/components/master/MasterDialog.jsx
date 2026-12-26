import React from "react";
import {
    Button,
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    Field,
    Input,
    Textarea,
} from "@/components/ui";
import { useMasterForm } from "./use-master-form";

export function MasterDialog({ kind, item, open, onOpenChange }) {
    const { cfg, data, setData, processing, errors, submit } = useMasterForm({ kind, item, open, onOpenChange });

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>
                        {item ? "Ubah" : "Tambah"} {cfg.title}
                    </DialogTitle>
                    <DialogDescription>
                        Lengkapi informasi formulir di bawah untuk memperbarui
                        data master.
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={submit} className="space-y-4 pt-2">
                    {cfg.fields.map(([key, label, type, required]) => (
                        <Field
                            key={key}
                            label={label}
                            error={errors[key]}
                            required={required}
                        >
                            {type === "textarea" ? (
                                <Textarea
                                    value={data[key] ?? ""}
                                    onChange={(e) =>
                                        setData(key, e.target.value)
                                    }
                                    placeholder={`Masukkan ${label.toLowerCase()}...`}
                                />
                            ) : (
                                <Input
                                    type={type}
                                    min={type === "number" ? 0 : undefined}
                                    required={!!required}
                                    value={data[key] ?? ""}
                                    onChange={(e) =>
                                        setData(key, type === "number" && e.target.value !== "" ? Number(e.target.value) : e.target.value)
                                    }
                                    placeholder={`Masukkan ${label.toLowerCase()}...`}
                                />
                            )}
                        </Field>
                    ))}

                    <div className="flex items-center justify-between rounded-lg border border-border bg-muted/20 p-3">
                        <label
                            htmlFor="aktif"
                            className="text-sm font-medium text-foreground select-none cursor-pointer"
                        >
                            Status Data Aktif
                        </label>
                        <input
                            id="aktif"
                            type="checkbox"
                            checked={!!data.aktif}
                            onChange={(e) => setData("aktif", e.target.checked)}
                            className="size-4 rounded border-input text-primary focus:ring-ring cursor-pointer"
                        />
                    </div>
                    {errors.aktif && (
                        <p className="text-xs text-destructive">
                            {errors.aktif}
                        </p>
                    )}

                    <DialogFooter className="pt-4">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => onOpenChange(false)}
                        >
                            Batal
                        </Button>
                        <Button type="submit" disabled={processing}>
                            {processing ? "Menyimpan..." : "Simpan Data"}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
