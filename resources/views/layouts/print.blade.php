<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'Cetak Dokumen')</title>
    <style>
        @page {
            size: A4 @yield('page_orientation', 'landscape');
            margin: 10mm 12mm;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 0;
            font-family: 'Segoe UI', Arial, Helvetica, sans-serif;
            color: #0f172a;
            background: #e2e8f0;
            font-size: 12px;
            line-height: 1.45;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        .print-toolbar {
            position: sticky;
            top: 0;
            z-index: 50;
            background: #052659;
            color: #ffffff;
            padding: 10px 20px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            box-shadow: 0 2px 10px rgba(15, 23, 42, 0.25);
        }

        .print-toolbar-title {
            font-weight: 700;
            font-size: 13px;
            letter-spacing: 0.02em;
        }

        .print-toolbar-actions {
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 7px 14px;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 600;
            border: none;
            cursor: pointer;
            text-decoration: none;
        }

        .btn-primary {
            background: #10b981;
            color: #ffffff;
        }

        .btn-primary:hover {
            background: #059669;
        }

        .btn-secondary {
            background: rgba(255, 255, 255, 0.14);
            color: #ffffff;
        }

        .btn-secondary:hover {
            background: rgba(255, 255, 255, 0.24);
        }

        .sheet {
            width: @yield('sheet_width', '297mm');
            min-height: @yield('sheet_min_height', '210mm');
            margin: 18px auto;
            background: #ffffff;
            padding: 10mm 12mm;
            box-shadow: 0 8px 28px rgba(15, 23, 42, 0.14);
        }

        .letterhead {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 16px;
            border-bottom: 2px solid #052659;
            padding-bottom: 10px;
            margin-bottom: 14px;
        }

        .brand-name {
            font-size: 15px;
            font-weight: 800;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: #052659;
        }

        .brand-sub {
            font-size: 10px;
            color: #64748b;
            margin-top: 2px;
        }

        .doc-meta {
            text-align: right;
        }

        .doc-title {
            font-size: 14px;
            font-weight: 800;
            text-transform: uppercase;
            color: #052659;
            letter-spacing: 0.04em;
        }

        .doc-number {
            font-size: 12px;
            font-weight: 700;
            color: #334155;
            font-family: monospace;
            margin-top: 2px;
        }

        .doc-printed {
            font-size: 10px;
            color: #64748b;
            margin-top: 2px;
        }

        .info-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 8px 14px;
            background: #f8fafc;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            padding: 10px 12px;
            margin-bottom: 14px;
        }

        .info-item-label {
            font-size: 9px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            color: #64748b;
        }

        .info-item-value {
            font-size: 11.5px;
            font-weight: 600;
            color: #0f172a;
            margin-top: 1px;
        }

        .section-heading {
            font-size: 11px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            color: #052659;
            margin: 12px 0 6px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 12px;
        }

        th, td {
            border: 1px solid #cbd5e1;
            padding: 6px 8px;
            vertical-align: middle;
            text-align: center !important;
            font-size: 11px;
        }

        th {
            background: #f1f5f9;
            color: #1e293b;
            font-weight: 700;
            text-transform: uppercase;
            font-size: 10px;
            letter-spacing: 0.04em;
        }

        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .nowrap { white-space: nowrap; }
        .muted { color: #64748b; font-size: 10px; }

        .badge {
            display: inline-block;
            padding: 2px 7px;
            border-radius: 999px;
            font-size: 10px;
            font-weight: 700;
            border: 1px solid #cbd5e1;
            background: #f8fafc;
            color: #1e293b;
        }

        .badge-ok { background: #ecfdf5; border-color: #a7f3d0; color: #065f46; }
        .badge-warn { background: #fffbeb; border-color: #fde68a; color: #92400e; }
        .badge-bad { background: #fef2f2; border-color: #fecaca; color: #991b1b; }

        .summary-box {
            margin-top: 8px;
            margin-bottom: 16px;
            padding: 8px 12px;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            background: #f8fafc;
            font-size: 11px;
        }

        .signatures {
            display: grid;
            gap: 12px;
            margin-top: 22px;
            break-inside: avoid;
            page-break-inside: avoid;
        }

        .signatures-2 { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .signatures-3 { grid-template-columns: repeat(3, minmax(0, 1fr)); }
        .signatures-4 { grid-template-columns: repeat(4, minmax(0, 1fr)); }

        .sig-box {
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            padding: 10px 8px;
            text-align: center;
            break-inside: avoid;
            page-break-inside: avoid;
        }

        .sig-role {
            font-size: 10px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            color: #475569;
        }

        .sig-space {
            height: 68px;
            padding: 4px 6px;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
        }

        .sig-img {
            max-height: 60px;
            max-width: 100%;
            width: auto;
            height: auto;
            object-fit: contain;
            display: block;
            margin: 0 auto;
            mix-blend-mode: multiply;
        }

        .sig-line {
            border-top: 1px solid #94a3b8;
            padding-top: 5px;
            font-weight: 700;
            font-size: 11px;
            color: #0f172a;
        }

        .sig-sub {
            font-size: 9.5px;
            color: #64748b;
            margin-top: 2px;
        }

        @media print {
            body {
                background: #ffffff;
            }

            .no-print {
                display: none !important;
            }

            .sheet {
                width: 100%;
                min-height: auto;
                margin: 0;
                padding: 0;
                box-shadow: none;
            }
        }
    </style>
    @stack('print_styles')
</head>
<body>
    <div class="print-toolbar no-print">
        <div class="print-toolbar-title">
            @yield('doc_title', 'Dokumen') · @yield('doc_number', '')
        </div>
        <div class="print-toolbar-actions">
            <button type="button" onclick="window.print()" class="btn btn-primary">
                Cetak / Simpan PDF
            </button>
            <button type="button" onclick="window.close(); if (!window.closed) { window.location.href = '@yield('back_url', '/order')'; }" class="btn btn-secondary">
                Tutup
            </button>
        </div>
    </div>

    <main class="sheet">
        <header class="letterhead">
            <div>
                <div class="brand-name">{{ config('app.name', 'Purchasing') }}</div>
                <div class="brand-sub">Sistem Pengadaan &amp; Purchasing Barang</div>
            </div>
            <div class="doc-meta">
                <div class="doc-title">@yield('doc_title', 'Dokumen')</div>
                <div class="doc-number">@yield('doc_number', '-')</div>
                <div class="doc-printed">Dicetak: {{ now()->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB</div>
            </div>
        </header>

        @yield('content')
    </main>
</body>
</html>
