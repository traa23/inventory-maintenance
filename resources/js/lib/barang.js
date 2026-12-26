/** Pilihan barang untuk SearchableSelect, bisa dicari lewat kode, nama, part number, dan rak. */
export const barangOptions = (list) =>
    list.map((item) => ({
        value: item.id,
        label: `${item.kode_barang ? `${item.kode_barang} · ` : ""}${item.nama_barang}`,
        nama: item.nama_barang,
        kode: item.kode_barang || "",
        sublabel: [
            `Kode: ${item.kode_barang || "—"}`,
            item.part_number && `PN: ${item.part_number}`,
            item.lokasi_rak && `Rak: ${item.lokasi_rak}`,
            item.kategori && `Kategori: ${item.kategori}`,
        ].filter(Boolean).join(" · "),
        badge: item.stok_ready != null ? `Stok Ready: ${item.stok_ready}` : null,
    }));
