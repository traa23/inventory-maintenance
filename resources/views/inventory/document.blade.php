@php
    $logo = $logo ?? null;
    $title = match ($kind) {
        'work_order' => 'SURAT PERINTAH KERJA (WORK ORDER MAINTENANCE)',
        'repair_result' => 'BERITA ACARA LAPORAN HASIL PERBAIKAN',
        'scrap' => 'BERITA ACARA PENETAPAN BARANG AFKIR (SCRAP)',
        default => 'BERITA ACARA SERAH TERIMA & PENUKARAN BARANG'
    };
    $docCode = match ($kind) {
        'work_order' => 'BMS-SOP-WO-01',
        'repair_result' => 'BMS-SOP-RP-02',
        'scrap' => 'BMS-SOP-SC-03',
        default => 'BMS-SOP-EX-01'
    };
    $statusColor = match ($trx?->status_awal) {
        'repair' => '#0369a1',
        'scrap' => '#b91c1c',
        default => '#15803d'
    };
    $statusBg = match ($trx?->status_awal) {
        'repair' => '#f0f9ff',
        'scrap' => '#fef2f2',
        default => '#f0fdf4'
    };
    $statusBorder = match ($trx?->status_awal) {
        'repair' => '#bae6fd',
        'scrap' => '#fecaca',
        default => '#bbf7d0'
    };
@endphp
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $title }} — {{ $trx?->nomor_transaksi ?? $wo?->nomor_wo }}</title>
    <style>
        @page {
            margin: 10mm 14mm 8mm 14mm;
            size: a4 portrait;
        }
        * {
            box-sizing: border-box;
            font-family: 'Times New Roman', 'Times-Roman', Times, serif !important;
        }
        body {
            font-family: 'Times New Roman', 'Times-Roman', Times, serif;
            font-size: 8.5pt;
            line-height: 1.35;
            color: #0f172a;
            margin: 0;
            padding: 0;
            background: #ffffff;
        }
        
        /* Corporate Kop Surat */
        .kop-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 0;
        }
        .kop-table td {
            vertical-align: middle;
            padding: 0;
            border: none;
        }
        .kop-logo {
            width: 140px;
            text-align: left;
        }
        .kop-logo img {
            max-height: 44px;
            width: auto;
            display: block;
        }
        .kop-text {
            padding-left: 12px;
            text-align: left;
        }
        .company-name {
            font-size: 13pt;
            font-weight: bold;
            color: #0f172a;
            letter-spacing: 0.5px;
            margin: 0 0 2px 0;
            text-transform: uppercase;
        }
        .company-tagline {
            font-size: 7.5pt;
            font-style: italic;
            font-weight: bold;
            color: #0284c7;
            letter-spacing: 0.4px;
            text-transform: uppercase;
            margin: 0 0 2px 0;
        }
        .company-address {
            font-size: 7.5pt;
            color: #475569;
            margin: 0;
            line-height: 1.25;
        }
        .company-division {
            font-size: 7.5pt;
            font-weight: bold;
            color: #1e293b;
            margin-top: 2px;
            letter-spacing: 0.3px;
        }
        
        /* Dual Divider Line */
        .divider-container {
            margin: 6px 0 8px 0;
        }
        .divider-thick {
            height: 2px;
            background: #0f172a;
            margin-bottom: 1.5px;
        }
        .divider-thin {
            height: 0.8px;
            background: #0284c7;
        }

        /* Document Title Banner */
        .title-banner {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 7px;
            background: #f8fafc;
            border: 1px solid #cbd5e1;
        }
        .title-banner td {
            padding: 6px 10px;
            vertical-align: middle;
            border: none;
        }
        .doc-title {
            font-size: 10.5pt;
            font-weight: bold;
            color: #0f172a;
            letter-spacing: 0.3px;
            margin: 0 0 2px 0;
        }
        .doc-subtitle {
            font-size: 7.5pt;
            color: #475569;
            margin: 0;
        }
        .doc-meta {
            text-align: right;
            vertical-align: middle;
        }
        .doc-number {
            font-size: 9pt;
            font-weight: bold;
            color: #0f172a;
            margin: 0 0 3px 0;
        }
        .status-badge {
            display: inline-block;
            padding: 2px 7px;
            border-radius: 2px;
            font-size: 7pt;
            font-weight: bold;
            letter-spacing: 0.4px;
            text-transform: uppercase;
        }

        /* Section Styling */
        .section-header {
            font-size: 8pt;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            color: #0f172a;
            background: #f1f5f9;
            padding: 3px 8px;
            border-left: 3.5px solid #0f172a;
            margin: 7px 0 4px 0;
        }

        /* Data Tables */
        .info-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 5px;
        }
        .info-table td {
            padding: 3px 6px;
            font-size: 8pt;
            border-bottom: 1px solid #e2e8f0;
            vertical-align: top;
        }
        .info-table .label {
            width: 22%;
            color: #475569;
            font-weight: bold;
        }
        .info-table .value {
            width: 28%;
            color: #0f172a;
            font-weight: bold;
        }
        
        /* Equipment Grid Table */
        .item-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 3px;
            margin-bottom: 6px;
        }
        .item-table th {
            background: #0f172a;
            color: #ffffff;
            font-size: 7.5pt;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.3px;
            padding: 4px 6px;
            border: 1px solid #0f172a;
            text-align: left;
        }
        .item-table td {
            padding: 4px 6px;
            font-size: 8pt;
            border: 1px solid #cbd5e1;
            vertical-align: middle;
        }
        .item-table tr:nth-child(even) td {
            background-color: #f8fafc;
        }
        .tag-broken {
            color: #b91c1c;
            font-weight: bold;
            font-size: 7.5pt;
            text-transform: uppercase;
        }
        .tag-ready {
            color: #15803d;
            font-weight: bold;
            font-size: 7.5pt;
            text-transform: uppercase;
        }

        /* Description Box */
        .desc-box {
            background: #fafaf9;
            border: 1px solid #cbd5e1;
            border-left: 3.5px solid #475569;
            padding: 4px 8px;
            font-size: 8pt;
            color: #0f172a;
            margin-bottom: 6px;
            line-height: 1.35;
        }

        /* Photo Evidence Section */
        .photo-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 3px;
            margin-bottom: 6px;
        }
        .photo-table td {
            width: 50%;
            padding: 3px;
            vertical-align: top;
            border: none;
        }
        .photo-card {
            border: 1px solid #cbd5e1;
            border-radius: 2px;
            padding: 4px;
            background: #f8fafc;
            text-align: center;
        }
        .photo-title {
            font-size: 7pt;
            font-weight: bold;
            text-transform: uppercase;
            color: #475569;
            margin: 0 0 3px 0;
            letter-spacing: 0.3px;
        }
        .photo-img {
            max-height: 80px;
            max-width: 100%;
            object-fit: contain;
            display: block;
            margin: 0 auto;
            border: 1px solid #cbd5e1;
            background: #ffffff;
            border-radius: 2px;
        }

        /* Signatures (3 Pihak) */
        .signatures-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 8px;
            page-break-inside: avoid;
        }
        .signatures-table td {
            width: 33.33%;
            border: 1px solid #cbd5e1;
            padding: 6px 8px;
            text-align: center;
            vertical-align: top;
            background: #ffffff;
        }
        .sig-header {
            font-size: 7.5pt;
            font-weight: bold;
            color: #334155;
            text-transform: uppercase;
            letter-spacing: 0.3px;
            margin-bottom: 40px;
        }
        .sig-name {
            font-size: 8.5pt;
            font-weight: bold;
            color: #0f172a;
            border-top: 1px solid #475569;
            padding-top: 3px;
            margin: 0;
        }
        .sig-title {
            font-size: 7pt;
            color: #475569;
            margin-top: 1.5px;
        }
        .sig-date {
            font-size: 6.5pt;
            color: #64748b;
            margin-top: 1.5px;
        }

        /* Footer */
        .doc-footer {
            margin-top: 8px;
            padding-top: 4px;
            border-top: 1px dashed #cbd5e1;
            font-size: 7pt;
            color: #64748b;
            display: table;
            width: 100%;
        }
        .doc-footer-left {
            display: table-cell;
            text-align: left;
        }
        .doc-footer-right {
            display: table-cell;
            text-align: right;
        }
    </style>
</head>
<body>

    <!-- KOP SURAT RESMI -->
    <table class="kop-table">
        <tr>
            @if ($logo)
                <td class="kop-logo">
                    <img src="{{ $logo }}" alt="Logo PT Besmindo Materi Sewatama">
                </td>
            @endif
            <td class="kop-text">
                <div class="company-name">PT Besmindo Materi Sewatama</div>
                <div class="company-tagline">Manufacturing, Repair & Inspection of Oilfield Drilling Equipment</div>
                <div class="company-address">Kawasan Gudang Operasional Lapangan & Workshop Pemeliharaan Alat Perminyakan</div>
                <div class="company-division">DIVISI LOGISTIK GUDANG & PENGENDALIAN MUTU (QC / MAINTENANCE)</div>
            </td>
        </tr>
    </table>

    <!-- DOUBLE DIVIDER -->
    <div class="divider-container">
        <div class="divider-thick"></div>
        <div class="divider-thin"></div>
    </div>

    <!-- DOCUMENT TITLE BANNER -->
    <table class="title-banner">
        <tr>
            <td>
                <div class="doc-title">{{ $title }}</div>
                <div class="doc-subtitle">Dokumen Resmi Mutasi Fisik & Penjaminan Kelayakan Peralatan Lapangan · Ref: {{ $docCode }}</div>
            </td>
            <td class="doc-meta">
                <div class="doc-number">{{ $trx?->nomor_transaksi ?? $wo?->nomor_wo }}</div>
                <div>
                    <span class="status-badge" style="background: {{ $statusBg }}; color: {{ $statusColor }}; border: 1px solid {{ $statusBorder }};">
                        STATUS: {{ strtoupper($trx?->status_awal ?? $wo?->status) }}
                    </span>
                </div>
            </td>
        </tr>
    </table>

    <!-- SECTION 1: INFORMASI PERSONEL & ADMINISTRASI -->
    <div class="section-header">1. Informasi Personel & Administrasi Lapangan</div>
    <table class="info-table">
        <tr>
            <td class="label">PIC Lapangan (Pemohon)</td>
            <td class="value">{{ $trx?->nama_pekerja_lapangan ?: '—' }}</td>
            <td class="label">Admin Gudang Penerima</td>
            <td class="value">{{ $trx?->dibuatOleh?->name ?: 'Admin Gudang Besmindo' }}</td>
        </tr>
        <tr>
            <td class="label">Nomor Identitas / NIK</td>
            <td class="value">{{ $trx?->nomor_identitas_pekerja ?: '—' }}</td>
            <td class="label">Waktu Fisik Diterima</td>
            <td class="value">{{ $trx?->diterima_at ? $trx->diterima_at->timezone('Asia/Jakarta')->format('d/m/Y H:i') . ' WIB' : '—' }}</td>
        </tr>
        <tr>
            <td class="label">Departemen / Wilayah</td>
            <td class="value">{{ $trx?->departemen ?: ($trx?->picLapangan?->departemen ?: 'Operasional Lapangan') }}</td>
            <td class="label">Nomor Dokumen PB / SPK</td>
            <td class="value">{{ $trx?->nomor_dokumen_pb ?: '—' }}</td>
        </tr>
        <tr>
            <td class="label">Rig Charge / Lokasi Unit</td>
            <td class="value">{{ $trx?->rig_charge ?: ($trx?->picLapangan?->lokasi ?: 'Base Duri') }}</td>
            <td class="label">Sistem Pelaporan</td>
            <td class="value">Besmindo Inventory System v2.0</td>
        </tr>
    </table>

    <!-- SECTION 2: MUTASI FISIK BARANG -->
    <div class="section-header">2. Rincian Serah Terima & Pertukaran Peralatan</div>
    <table class="item-table">
        <thead>
            <tr>
                <th style="width: 17%;">Jenis Aliran</th>
                <th style="width: 18%;">Kode Barang</th>
                <th style="width: 35%;">Nama & Deskripsi Peralatan</th>
                <th style="width: 10%; text-align: center;">Jumlah</th>
                <th style="width: 8%; text-align: center;">Satuan</th>
                <th style="width: 12%; text-align: center;">Kondisi Fisik</th>
            </tr>
        </thead>
        <tbody>
            <!-- Barang Rusak / Masuk -->
            <tr>
                <td>
                    <strong style="color: #b91c1c;">MASUK (IN)</strong> · Rusak
                </td>
                <td>
                    <strong>{{ $trx?->masterBarang?->kode_barang ?: '—' }}</strong>
                </td>
                <td>
                    <strong>{{ $trx?->masterBarang?->nama_barang ?: '—' }}</strong>
                    <span style="font-size: 6.5pt; color: #64748b;">({{ $trx?->masterBarang?->kategori ?: 'General Equipment' }} · Rak: {{ $trx?->masterBarang?->lokasi_rak ?: 'Gudang Utama' }})</span>
                </td>
                <td style="text-align: center; font-weight: 700;">
                    {{ $trx?->jumlah ?? 1 }}
                </td>
                <td style="text-align: center;">
                    {{ $trx?->masterBarang?->satuan ?: ($trx?->satuan ?: 'Ea') }}
                </td>
                <td style="text-align: center;">
                    <span class="tag-broken">{{ strtoupper($trx?->status_awal ?? 'REPAIR') }}</span>
                </td>
            </tr>

            <!-- Barang Pengganti / Keluar -->
            @if ($trx?->barangPengganti)
                <tr>
                    <td>
                        <strong style="color: #15803d;">KELUAR (OUT)</strong> · Siap
                    </td>
                    <td>
                        <strong>{{ $trx?->barangPengganti?->kode_barang }}</strong>
                    </td>
                    <td>
                        <strong>{{ $trx?->barangPengganti?->nama_barang }}</strong>
                        <span style="font-size: 6.5pt; color: #64748b;">(Sertifikasi Layak Pakai)</span>
                    </td>
                    <td style="text-align: center; font-weight: 700;">
                        {{ $trx?->jumlah ?? 1 }}
                    </td>
                    <td style="text-align: center;">
                        {{ $trx?->barangPengganti?->satuan ?: 'Ea' }}
                    </td>
                    <td style="text-align: center;">
                        <span class="tag-ready">READY (SIAP)</span>
                    </td>
                </tr>
            @endif
        </tbody>
    </table>

    <!-- SECTION 3: URAIAN KERUSAKAN & STATUS WORK ORDER -->
    <div class="section-header">3. Catatan Kerusakan & Pemeliharaan (Maintenance)</div>
    <div class="desc-box">
        <strong>Uraian Gejala / Kerusakan Fisik dari Lapangan:</strong>
        {{ $trx?->uraian_kerusakan ? $trx->uraian_kerusakan : 'Tidak ada keterangan rincian kerusakan khusus.' }}
    </div>

    @if ($wo)
        <table class="info-table" style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 2px; padding: 3px; margin-bottom: 5px;">
            <tr>
                <td class="label" style="width: 25%;">Nomor Work Order (SPK)</td>
                <td class="value" style="width: 25%; font-weight: bold;">{{ $wo->nomor_wo }}</td>
                <td class="label" style="width: 25%;">Teknisi Penanggung Jawab</td>
                <td class="value" style="width: 25%;">{{ $wo->nama_teknisi ?: ($wo->teknisi?->nama ?: 'Belum Ditugaskan') }}</td>
            </tr>
            <tr>
                <td class="label">Prioritas Penanganan</td>
                <td class="value">{{ strtoupper($wo->prioritas ?? 'Medium') }}</td>
                <td class="label">Status Perbaikan WO</td>
                <td class="value">
                    <span style="font-weight: 800; color: {{ match ($wo->status) { 'completed' => '#15803d', 'failed' => '#b91c1c', 'cancelled' => '#475569', default => '#0369a1' } }};">
                        {{ $wo->status === 'cancelled' ? 'DIBATALKAN' : strtoupper($wo->status) }}
                    </span>
                </td>
            </tr>
            @if ($kind === 'repair_result' || in_array($wo->status, ['completed', 'failed', 'cancelled'], true))
                <tr>
                    <td class="label">Rincian Hasil Pekerjaan</td>
                    <td class="value" colspan="3">{{ $wo->rincian_perbaikan ?: 'Pekerjaan perbaikan telah selesai dilaksanakan.' }}</td>
                </tr>
                <tr>
                    <td class="label">Tanggal Selesai WO</td>
                    <td class="value" colspan="3">{{ $wo->ditutup_at ? $wo->ditutup_at->timezone('Asia/Jakarta')->format('d/m/Y H:i') . ' WIB' : '—' }}</td>
                </tr>
            @endif
        </table>
    @endif

    <!-- SECTION 4: DOKUMENTASI FISIK BARANG (FOTO BUKTI) -->
    @if ($before || $after)
        <div class="section-header">4. Dokumentasi Fisik Bukti Peralatan</div>
        <table class="photo-table">
            <tr>
                @if ($before)
                    <td style="{{ $after ? 'width: 50%;' : 'width: 100%;' }}">
                        <div class="photo-card">
                            <div class="photo-title">Foto Kondisi Diterima (Before)</div>
                            <img class="photo-img" src="{{ $before }}" alt="Foto Barang Rusak">
                        </div>
                    </td>
                @endif
                @if ($after)
                    <td style="{{ $before ? 'width: 50%;' : 'width: 100%;' }}">
                        <div class="photo-card">
                            <div class="photo-title">Foto Hasil Perbaikan (After)</div>
                            <img class="photo-img" src="{{ $after }}" alt="Foto Hasil Perbaikan">
                        </div>
                    </td>
                @endif
            </tr>
        </table>
    @endif

    <!-- SECTION 5: PENGESAHAN DOKUMEN (3 PIHAK FORMAL) -->
    <div class="section-header">5. Lembar Pengesahan & Serah Terima Resmi</div>
    <table class="signatures-table">
        <tr>
            <td>
                <div class="sig-header">Diserahkan Oleh (PIC Lapangan)</div>
                <div class="sig-name">{{ $trx?->nama_pekerja_lapangan ?: 'Putra' }}</div>
                <div class="sig-title">NIK: {{ $trx?->nomor_identitas_pekerja ?: '—' }}</div>
                <div class="sig-date">Tanggal: ____/____/2026</div>
            </td>
            <td>
                <div class="sig-header">Diterima & Diperiksa (Gudang)</div>
                <div class="sig-name">{{ $trx?->dibuatOleh?->name ?: 'Admin Gudang Besmindo' }}</div>
                <div class="sig-title">Logistik & Material Controller</div>
                <div class="sig-date">Tanggal: {{ $trx?->diterima_at ? $trx->diterima_at->timezone('Asia/Jakarta')->format('d/m/Y') : date('d/m/Y') }}</div>
            </td>
            <td>
                <div class="sig-header">Mengetahui (Pimpinan)</div>
                <div class="sig-name">Budiman</div>
                <div class="sig-title">Warehouse & Maintenance Supervisor</div>
                <div class="sig-date">Tanggal: ____/____/2026</div>
            </td>
        </tr>
    </table>

    <!-- FOOTER RESMI -->
    <div class="doc-footer">
        <div class="doc-footer-left">
            PT BESMINDO MATERI SEWATAMA · Sistem Informasi Inventaris & Pemeliharaan Peralatan Lapangan
        </div>
        <div class="doc-footer-right">
            Dicetak: {{ now()->timezone('Asia/Jakarta')->format('d/m/Y H:i:s') }} WIB · Halaman 1 dari 1
        </div>
    </div>

</body>
</html>
