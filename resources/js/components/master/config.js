import { urls } from "@/lib/urls";

/** Judul, kolom tabel, isian form, dan nilai awal tiap data master. */
export const config = {
    barang: {
        title: "Master Barang",
        desc: "Kelola katalog aset dan ketersediaan stok peralatan siap pakai.",
        endpoint: urls.barang,
        key: "barang",
        columns: [
            ["kode_barang", "Kode Barang"],
            ["nama_barang", "Nama Barang"],
            ["kategori", "Kategori"],
            ["stok_ready", "Stok Ready"],
            ["min_stok", "Batas Min"],
            ["satuan", "Satuan"],
        ],
        fields: [
            ["kode_barang", "Kode Barang", "text", true],
            ["nama_barang", "Nama Barang", "text", true],
            ["kategori", "Kategori", "text"],
            ["spesifikasi", "Spesifikasi Teknis", "textarea"],
            ["satuan", "Satuan Unit", "text", true],
            ["stok_ready", "Stok Ready Awal", "number", true],
            ["min_stok", "Batas Minimum Stok (Peringatan)", "number"],
        ],
        defaults: {
            kode_barang: "",
            nama_barang: "",
            kategori: "",
            spesifikasi: "",
            satuan: "unit",
            stok_ready: 0,
            min_stok: 0,
            aktif: true,
        },
    },
    pic: {
        title: "PIC Lapangan",
        desc: "Data penanggung jawab lapangan yang berwenang menukar barang.",
        endpoint: urls.pic,
        key: "pic",
        columns: [
            ["nama", "Nama PIC"],
            ["nomor_identitas", "Nomor Pekerja / NIK"],
            ["departemen", "Departemen"],
            ["lokasi", "Lokasi Penempatan"],
        ],
        fields: [
            ["nama", "Nama PIC", "text", true],
            ["nomor_identitas", "Nomor Pekerja / NIK", "text"],
            ["departemen", "Departemen", "text"],
            ["lokasi", "Lokasi Kerja", "text"],
        ],
        defaults: {
            nama: "",
            nomor_identitas: "",
            departemen: "",
            lokasi: "",
            aktif: true,
        },
    },
    teknisi: {
        title: "Teknisi Maintenance",
        desc: "Data teknisi internal penerima penugasan work order perbaikan.",
        endpoint: urls.teknisi,
        key: "teknisi",
        columns: [
            ["nama", "Nama Teknisi"],
            ["keahlian", "Keahlian / Spesialisasi"],
            ["kontak", "Kontak Internal"],
        ],
        fields: [
            ["nama", "Nama Teknisi", "text", true],
            ["keahlian", "Keahlian / Spesialisasi", "text"],
            ["kontak", "Kontak Internal", "text"],
        ],
        defaults: {
            nama: "",
            keahlian: "",
            kontak: "",
            aktif: true,
        },
    },
};
