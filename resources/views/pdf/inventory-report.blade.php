@php
    use Illuminate\Support\Str;

    $sumTotal = 0;
    $sumUnaccessioned = 0;
    $sumAccessioned = 0;
    $sumAvailable = 0;
    $sumStored = 0;
    $sumOnLoan = 0;
    $sumDamaged = 0;
    $sumLost = 0;
    $sumMaintenance = 0;
    $sumDumped = 0;
    $sumBatches = 0;
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>BPS Library Management System - Inventory Summary Report</title>
    <style>
        @page {
            margin: 18px 20px;
        }
        body {
            font-family: DejaVu Sans, Arial, Helvetica, sans-serif;
            font-size: 7.5px;
            color: #1e293b;
            margin: 0;
            padding: 0;
        }
        .header {
            margin-bottom: 10px;
            border-bottom: 1px solid #cbd5e1;
            padding-bottom: 6px;
        }
        .title {
            font-size: 13px;
            font-weight: 700;
            color: #0f172a;
            margin: 0 0 3px 0;
        }
        .meta {
            font-size: 7.5px;
            color: #64748b;
            margin: 0;
        }
        .stats-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 8px;
        }
        .stats-table td {
            border: 1px solid #cbd5e1;
            background-color: #f8fafc;
            padding: 4px 6px;
            text-align: center;
            vertical-align: middle;
        }
        .stat-label {
            display: block;
            font-size: 6px;
            font-weight: 700;
            color: #64748b;
            text-transform: uppercase;
        }
        .stat-value {
            display: block;
            font-size: 9px;
            font-weight: 700;
            color: #0f172a;
            margin-top: 1px;
        }
        .data-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }
        .data-table thead th {
            background-color: #e2e8f0;
            color: #1e293b;
            font-size: 6.5px;
            font-weight: 700;
            text-transform: uppercase;
            border: 1px solid #94a3b8;
            padding: 5px 4px;
            text-align: left;
            word-wrap: break-word;
        }
        .data-table thead th.num,
        .data-table tbody td.num,
        .data-table tfoot td.num {
            text-align: center;
        }
        .data-table tbody td {
            border: 1px solid #cbd5e1;
            padding: 4.5px 4px;
            vertical-align: top;
            word-wrap: break-word;
            color: #334155;
        }
        .data-table tbody tr:nth-child(even) td {
            background-color: #f8fafc;
        }
        .item-title {
            font-weight: 700;
            color: #0f172a;
            display: block;
        }
        .item-sub {
            font-size: 6.2px;
            color: #64748b;
            display: block;
            margin-top: 1px;
        }
        .badge {
            display: inline-block;
            padding: 1.5px 4px;
            border-radius: 3px;
            font-size: 6px;
            font-weight: 700;
            text-transform: uppercase;
            background-color: #f1f5f9;
            color: #334155;
            border: 1px solid #cbd5e1;
        }
        .badge-warn {
            background-color: #fee2e2;
            color: #991b1b;
            border-color: #fca5a5;
        }
        .badge-info {
            background-color: #dbeafe;
            color: #1d4ed8;
            border-color: #93c5fd;
        }
        .data-table tfoot td {
            background-color: #f1f5f9;
            border: 1px solid #94a3b8;
            font-weight: 700;
            color: #0f172a;
            padding: 5px 4px;
        }
        .footer {
            margin-top: 8px;
            font-size: 6.8px;
            color: #64748b;
        }
    </style>
</head>
<body>
    <div class="header">
        <p class="title">BPS Library Management System &mdash; Inventory Summary Report</p>
        <p class="meta">
            Generated: {{ $generatedAt ?? now()->format('Y-m-d H:i') }}
            | Total Titles: {{ $catalogs->count() }}
            | Asset Type: {{ Str::title((string) ($assetTypeFilter ?? 'All')) }}
            | Search: {{ $search ?? 'All' }}
            | Prepared By: {{ Str::title((string) ($generatedBy ?? 'System User')) }}
        </p>
    </div>

    <table class="stats-table">
        <tr>
            <td><span class="stat-label">Accessioned</span><span class="stat-value">{{ number_format((int) ($stats['total_accessioned'] ?? 0)) }}</span></td>
            <td><span class="stat-label">Unaccessioned</span><span class="stat-value">{{ number_format((int) ($stats['total_unaccessioned'] ?? 0)) }}</span></td>
            <td><span class="stat-label">Available</span><span class="stat-value">{{ number_format((int) ($stats['total_available'] ?? 0)) }}</span></td>
            <td><span class="stat-label">On Loan</span><span class="stat-value">{{ number_format((int) ($stats['total_on_loan'] ?? 0)) }}</span></td>
            <td><span class="stat-label">Stored</span><span class="stat-value">{{ number_format((int) ($stats['total_stored'] ?? 0)) }}</span></td>
            <td><span class="stat-label">Maintenance</span><span class="stat-value">{{ number_format((int) ($stats['total_maintenance'] ?? 0)) }}</span></td>
            <td><span class="stat-label">Damaged</span><span class="stat-value">{{ number_format((int) ($stats['total_damaged'] ?? 0)) }}</span></td>
            <td><span class="stat-label">Lost</span><span class="stat-value">{{ number_format((int) ($stats['total_lost'] ?? 0)) }}</span></td>
            <td><span class="stat-label">Dumped</span><span class="stat-value">{{ number_format((int) ($stats['total_dumped'] ?? 0)) }}</span></td>
        </tr>
    </table>

    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 24%;">Title / ISBN</th>
                <th style="width: 14%;">Author</th>
                <th style="width: 10%;">Asset Type</th>
                <th class="num" style="width: 5%;">Total</th>
                <th class="num" style="width: 6%;">Unacc.</th>
                <th class="num" style="width: 6%;">Acc.</th>
                <th class="num" style="width: 5%;">Avail.</th>
                <th class="num" style="width: 5%;">Stored</th>
                <th class="num" style="width: 5%;">Loan</th>
                <th class="num" style="width: 5%;">Dmg.</th>
                <th class="num" style="width: 5%;">Lost</th>
                <th class="num" style="width: 5%;">Maint.</th>
                <th class="num" style="width: 5%;">Dump</th>
                <th class="num" style="width: 5%;">Batch</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($catalogs as $catalog)
                @php
                    $accessionedCopies = (int) ($catalog->accessioned_copies ?? 0);
                    $receivedQty = (int) ($catalog->total_received_quantity ?? 0);
                    $totalStock = max($receivedQty, $accessionedCopies);
                    $unaccessionedCopies = max(0, $totalStock - $accessionedCopies);
                    $availableCopies = (int) ($catalog->available_copies ?? 0);
                    $storedCopies = (int) ($catalog->stored_copies ?? 0);
                    $onLoanCopies = (int) ($catalog->on_loan_copies ?? 0);
                    $damagedCopies = (int) ($catalog->damaged_copies ?? 0);
                    $lostCopies = (int) ($catalog->lost_copies ?? 0);
                    $maintenanceCopies = (int) ($catalog->maintenance_copies ?? 0);
                    $dumpedCopies = (int) ($catalog->dumped_copies ?? 0);
                    $batches = (int) ($catalog->acquisition_batches ?? 0);

                    $sumTotal += $totalStock;
                    $sumUnaccessioned += $unaccessionedCopies;
                    $sumAccessioned += $accessionedCopies;
                    $sumAvailable += $availableCopies;
                    $sumStored += $storedCopies;
                    $sumOnLoan += $onLoanCopies;
                    $sumDamaged += $damagedCopies;
                    $sumLost += $lostCopies;
                    $sumMaintenance += $maintenanceCopies;
                    $sumDumped += $dumpedCopies;
                    $sumBatches += $batches;
                @endphp
                <tr>
                    <td>
                        <span class="item-title">{{ Str::title((string) $catalog->title) }}</span>
                        @if ($catalog->isbn_issn)
                            <span class="item-sub">ISBN: {{ Str::upper((string) $catalog->isbn_issn) }}</span>
                        @endif
                    </td>
                    <td>{{ $catalog->author?->name ? Str::title((string) $catalog->author->name) : 'Unknown' }}</td>
                    <td>
                        <span class="badge">{{ $catalog->assetType?->name ? Str::upper((string) $catalog->assetType->name) : 'STANDARD' }}</span>
                    </td>
                    <td class="num">{{ $totalStock }}</td>
                    <td class="num">
                        <span class="badge {{ $unaccessionedCopies > 0 ? 'badge-warn' : '' }}">{{ $unaccessionedCopies }}</span>
                    </td>
                    <td class="num">{{ $accessionedCopies }}</td>
                    <td class="num">
                        <span class="badge {{ $availableCopies > 0 ? 'badge-info' : '' }}">{{ $availableCopies }}</span>
                    </td>
                    <td class="num">{{ $storedCopies }}</td>
                    <td class="num">{{ $onLoanCopies }}</td>
                    <td class="num">{{ $damagedCopies }}</td>
                    <td class="num">{{ $lostCopies }}</td>
                    <td class="num">{{ $maintenanceCopies }}</td>
                    <td class="num">{{ $dumpedCopies }}</td>
                    <td class="num">{{ $batches }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="14" style="text-align: center; padding: 14px; color: #64748b;">
                        No inventory entries match the active filters.
                    </td>
                </tr>
            @endforelse
        </tbody>
        @if ($catalogs->isNotEmpty())
            <tfoot>
                <tr>
                    <td colspan="3">TOTAL (FILTERED RECORDS)</td>
                    <td class="num">{{ $sumTotal }}</td>
                    <td class="num">{{ $sumUnaccessioned }}</td>
                    <td class="num">{{ $sumAccessioned }}</td>
                    <td class="num">{{ $sumAvailable }}</td>
                    <td class="num">{{ $sumStored }}</td>
                    <td class="num">{{ $sumOnLoan }}</td>
                    <td class="num">{{ $sumDamaged }}</td>
                    <td class="num">{{ $sumLost }}</td>
                    <td class="num">{{ $sumMaintenance }}</td>
                    <td class="num">{{ $sumDumped }}</td>
                    <td class="num">{{ $sumBatches }}</td>
                </tr>
            </tfoot>
        @endif
    </table>

    <p class="footer">
        Acc. = Accessioned | Unacc. = Unaccessioned | Avail. = Available | Dmg. = Damaged | Maint. = Maintenance | Dump = Dumped | Batch = Acquisition Batches
    </p>
</body>
</html>
