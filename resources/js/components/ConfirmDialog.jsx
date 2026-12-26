import React from "react";
import { createStore } from "@/lib/store";
import {
    Button,
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from "@/components/ui";

const request = createStore(null);

/**
 * Pengganti window.confirm(). Menghasilkan true jika pengguna menyetujui.
 */
export function confirmAction(options) {
    request.get()?.resolve(false);

    return new Promise((resolve) => request.set({ ...options, resolve }));
}

/** Dipasang satu kali di akar aplikasi. */
export function ConfirmDialog() {
    const current = request.use();

    const answer = (accepted) => {
        current?.resolve(accepted);
        request.set(null);
    };

    return (
        <Dialog open={Boolean(current)} onOpenChange={(open) => !open && answer(false)}>
            <DialogContent role="alertdialog" className="w-[calc(100%-2rem)] rounded-lg sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>{current?.title}</DialogTitle>
                    <DialogDescription className="leading-relaxed">
                        {current?.description}
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter className="gap-2 pt-2 sm:space-x-0">
                    <Button variant="outline" onClick={() => answer(false)}>
                        Batal
                    </Button>
                    <Button
                        variant={current?.destructive ? "destructive" : "default"}
                        onClick={() => answer(true)}
                    >
                        {current?.confirmLabel}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
