import React, { useState } from "react";
import { router, useHttp } from "@inertiajs/react";
import { Check, Copy } from "lucide-react";
import {
    Button,
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from "@/components/ui";
import { notify } from "@/components/shared/Notifications";
import { urls } from "@/lib/urls";

/** Membuat kata sandi sementara dan menampilkannya satu kali. */
export function TemporaryPasswordDialog({ user, onClose }) {
    const { post, processing } = useHttp({});
    const [password, setPassword] = useState("");
    const [copied, setCopied] = useState(false);

    const create = async () => {
        try {
            const result = await post(`${urls.users}/${user.id}/temporary-password`);
            setPassword(result.password);
        } catch {
            notify("error", "Kata sandi sementara belum berhasil dibuat. Muat ulang halaman lalu coba lagi.");
        }
    };

    /** Clipboard hanya tersedia di alamat aman, jadi teksnya dipilih supaya tetap bisa disalin manual. */
    const copy = async (event) => {
        const text = event.currentTarget.parentElement.querySelector("code");
        try {
            await navigator.clipboard.writeText(password);
            setCopied(true);
        } catch {
            window.getSelection().selectAllChildren(text);
            notify("error", "Browser ini tidak mengizinkan salin otomatis. Tekan Ctrl+C untuk menyalin.");
        }
    };

    const close = () => {
        onClose();
        if (password) router.reload({ preserveScroll: true });
    };

    return (
        <Dialog open onOpenChange={(open) => !open && !processing && close()}>
            <DialogContent
                className="w-[calc(100%-2rem)] rounded-lg sm:max-w-md"
                onInteractOutside={(event) => password && event.preventDefault()}
            >
                <DialogHeader>
                    <DialogTitle>{password ? "Kata sandi sementara" : "Beri kata sandi sementara?"}</DialogTitle>
                    <DialogDescription className="leading-relaxed">
                        {password ? (
                            <>
                                Sampaikan ke <strong>{user.name}</strong>. Kata sandi ini hanya tampil sekali dan wajib
                                diganti saat masuk.
                            </>
                        ) : (
                            <>
                                Kata sandi lama <strong>{user.name}</strong> tidak berlaku lagi dan akunnya keluar dari
                                semua perangkat. Pastikan permintaannya memang dari orangnya.
                            </>
                        )}
                    </DialogDescription>
                </DialogHeader>

                {password && (
                    <div className="flex items-center justify-between gap-3 rounded-md border border-border bg-muted/40 p-3">
                        <code className="text-lg font-semibold tracking-wider text-foreground">{password}</code>
                        <Button type="button" variant="outline" size="sm" onClick={copy}>
                            {copied ? <Check className="size-4" /> : <Copy className="size-4" />}
                            {copied ? "Tersalin" : "Salin"}
                        </Button>
                    </div>
                )}

                <DialogFooter className="gap-2 sm:space-x-0">
                    {password ? (
                        <Button type="button" onClick={close}>
                            Selesai
                        </Button>
                    ) : (
                        <>
                            <Button type="button" variant="outline" onClick={close} disabled={processing}>
                                Batal
                            </Button>
                            <Button type="button" onClick={create} disabled={processing}>
                                {processing ? "Membuat..." : "Buat Kata Sandi"}
                            </Button>
                        </>
                    )}
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
