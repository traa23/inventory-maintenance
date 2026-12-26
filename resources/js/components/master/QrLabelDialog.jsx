import React from "react";
import { Printer, QrCode } from "lucide-react";
import { QRCodeSVG } from "qrcode.react";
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

/** Mencetak label 50 × 30 mm berisi QR kode barang. */
function printLabel(item) {
    const qr = document.querySelector("#printable-barcode-sticker svg");
    const win = window.open("", "", "width=500,height=400");
    if (!qr || !win) {
        win?.close();
        notify(
            "error",
            "Jendela cetak diblokir browser. Izinkan pop-up untuk situs ini, lalu coba lagi.",
        );
        return;
    }

    const { document: doc } = win;
    const add = (parent, tag, text = "", className = "") => {
        const element = doc.createElement(tag);
        element.textContent = text;
        element.className = className;
        parent.appendChild(element);
        return element;
    };

    doc.title = `Label ${item.kode_barang}`;
    add(
        doc.head,
        "style",
        `@page { size: 50mm 30mm; margin: 0; }
        * { box-sizing: border-box; margin: 0; }
        body { width: 50mm; height: 30mm; padding: 2mm; display: flex; align-items: center; gap: 2mm; font-family: sans-serif; color: #000; }
        svg { width: 24mm; height: 24mm; flex-shrink: 0; }
        div { min-width: 0; overflow-wrap: anywhere; }
        p { font-size: 6pt; line-height: 1.25; }
        .kode { font: bold 9pt monospace; margin: 1mm 0; }
        .nama { font-weight: bold; max-height: 3.75em; overflow: hidden; }`,
    );
    doc.body.appendChild(doc.importNode(qr, true));
    const info = add(doc.body, "div");
    add(info, "p", "PT Besmindo Materi Sewatama");
    add(info, "p", item.kode_barang, "kode");
    add(info, "p", item.nama_barang, "nama");
    add(info, "p", `Rak: ${item.lokasi_rak || "Utama"}`);

    win.focus();
    win.print();
    win.close();
}

export function QrLabelDialog({ item, onClose }) {
    return (
        <Dialog open={!!item} onOpenChange={(val) => !val && onClose()}>
            <DialogContent className="sm:max-w-sm">
                <DialogHeader>
                    <DialogTitle className="flex items-center gap-2">
                        <QrCode className="size-5 text-primary" />
                        Cetak Label QR
                    </DialogTitle>
                    <DialogDescription>
                        Label fisik standar untuk ditempelkan pada fisik barang atau rak gudang.
                    </DialogDescription>
                </DialogHeader>

                {item && (
                    <div className="py-2 space-y-4">
                        {/* Sticker Preview Frame */}
                        <div
                            id="printable-barcode-sticker"
                            className="mx-auto w-[280px] rounded-lg border-2 border-dashed border-slate-300 dark:border-slate-700 bg-white text-slate-900 p-4 shadow-sm text-center select-none"
                        >
                            <p className="text-[10px] font-extrabold uppercase tracking-widest text-slate-800">
                                PT Besmindo Materi Sewatama
                            </p>
                            <p className="text-[8px] text-slate-500 uppercase tracking-wider mb-2">
                                Oilfield Equipment Management
                            </p>

                            <div className="my-2 flex justify-center bg-white">
                                <QRCodeSVG
                                    value={item.kode_barang}
                                    size={112}
                                    level="M"
                                    marginSize={2}
                                />
                            </div>

                            <p className="font-mono text-sm font-extrabold tracking-widest text-slate-950 mt-1">
                                {item.kode_barang}
                            </p>

                            <div className="border-t border-slate-200 mt-2 pt-1.5 text-left">
                                <p className="text-[11px] font-bold text-slate-950 truncate">
                                    {item.nama_barang}
                                </p>
                                <div className="flex justify-between text-[9px] text-slate-600 mt-0.5">
                                    <span>Kat: {item.kategori || "General"}</span>
                                    <span className="font-semibold">Rak: {item.lokasi_rak || "Utama"}</span>
                                </div>
                            </div>
                        </div>

                        <p className="text-center text-[11px] text-muted-foreground">
                            Format stiker label: 50mm × 30mm (Thermal Label Printer)
                        </p>
                    </div>
                )}

                <DialogFooter className="pt-2">
                    <Button variant="outline" onClick={onClose}>
                        Tutup
                    </Button>
                    <Button
                        onClick={() => printLabel(item)}
                    >
                        <Printer className="size-4 mr-1.5" />
                        Cetak Stiker Sekarang
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
