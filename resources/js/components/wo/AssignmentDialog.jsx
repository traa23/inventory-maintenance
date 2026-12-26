import React from "react";
import { useForm } from "@inertiajs/react";
import {
    AppSelect,
    Button,
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    Field,
    Input,
} from "@/components/ui";
import { priorityOptions, today } from "@/lib/format";
import { urls } from "@/lib/urls";

function AssignmentForm({ wo, teknisi, onClose }) {
    const { data, setData, put, processing, errors } = useForm({
        teknisi_id: wo.teknisi_id ? String(wo.teknisi_id) : "",
        prioritas: wo.prioritas || "medium",
        target_selesai: wo.target_selesai || "",
    });

    const options = teknisi.map((item) => ({
        value: item.id,
        label: item.keahlian ? `${item.nama} · ${item.keahlian}` : item.nama,
    }));
    if (wo.teknisi_id && !teknisi.some((item) => item.id === wo.teknisi_id)) {
        options.unshift({
            value: wo.teknisi_id,
            label: `${wo.teknisi?.nama || wo.nama_teknisi} (nonaktif)`,
        });
    }

    const submit = (e) => {
        e.preventDefault();
        put(`${urls.wo}/${wo.id}`, { preserveScroll: true, onSuccess: onClose });
    };

    return (
        <form onSubmit={submit} className="space-y-4 py-2">
            <Field label="Teknisi Penanggung Jawab" required error={errors.teknisi_id}>
                <AppSelect
                    value={data.teknisi_id}
                    onValueChange={(v) => setData("teknisi_id", v)}
                    placeholder="Pilih teknisi..."
                    options={options}
                />
            </Field>
            <Field label="Prioritas" required error={errors.prioritas}>
                <AppSelect
                    value={data.prioritas}
                    onValueChange={(v) => setData("prioritas", v)}
                    options={priorityOptions}
                />
            </Field>
            <Field
                label="Target Selesai (Opsional)"
                error={errors.target_selesai}
                hint="Tanpa target, WO ditandai terlambat setelah 30 hari."
            >
                <Input
                    type="date"
                    aria-label="Target selesai"
                    min={wo.target_selesai && wo.target_selesai < today() ? wo.target_selesai : today()}
                    value={data.target_selesai}
                    onChange={(e) => setData("target_selesai", e.target.value)}
                />
            </Field>
            {errors.status && (
                <p role="alert" className="text-xs font-medium text-destructive">
                    {errors.status}
                </p>
            )}
            <DialogFooter className="gap-2 pt-2 sm:space-x-0">
                <Button type="button" variant="outline" onClick={onClose}>
                    Batal
                </Button>
                <Button type="submit" disabled={processing || !data.teknisi_id}>
                    {processing ? "Menyimpan..." : "Simpan Penugasan"}
                </Button>
            </DialogFooter>
        </form>
    );
}

export function AssignmentDialog({ wo, teknisi = [], open, onOpenChange }) {
    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Ubah Penugasan</DialogTitle>
                    <DialogDescription>
                        Atur teknisi, prioritas, dan target selesai Work Order ini.
                    </DialogDescription>
                </DialogHeader>
                <AssignmentForm wo={wo} teknisi={teknisi} onClose={() => onOpenChange(false)} />
            </DialogContent>
        </Dialog>
    );
}
